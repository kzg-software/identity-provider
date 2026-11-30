# Kerberos-Anmeldung (Windows Single Sign-On)

Mit Kerberos melden sich Benutzer im Firmennetz ohne Passwort an: Der Browser
schickt das Kerberos-Ticket des angemeldeten Windows-Kontos, das System prüft es
selbst und meldet den Benutzer an. Ein Webserver-Modul (IIS, Apache
`mod_auth_gssapi`) ist nicht nötig, und ein Reverse Proxy davor ist
unproblematisch.

Diese Anleitung führt von null bis zur funktionierenden Anmeldung. Wer es eilig
hat, findet die Kurzfassung unter [Alle Werte auf einen Blick](#alle-werte-auf-einen-blick).

Dieselben Schritte führt auch die Verwaltung unter **Administration,
Windows-Anmeldung** vor, mit den Befehlen bereits auf diesen Server abgestimmt
und zum Kopieren. Erledigte Schritte hakt sie selbst ab, und die Anleitung lässt
sich ausblenden und mit **Einrichtungsanleitung anzeigen** wieder einblenden.
Dort stehen auch alle Verfahren der Windows-Anmeldung nebeneinander.

## Inhalt

- [Zwei Wege, ein Schalter](#zwei-wege-ein-schalter)
- [So funktioniert es](#so-funktioniert-es)
- [Voraussetzungen](#voraussetzungen)
- [Alle Werte auf einen Blick](#alle-werte-auf-einen-blick)
- [Schritt 1: Dienstkonto anlegen](#schritt-1-dienstkonto-anlegen)
- [Schritt 2: SPN registrieren](#schritt-2-spn-registrieren)
- [Schritt 3: Keytab erzeugen](#schritt-3-keytab-erzeugen)
- [Schritt 4: Keytab im System hinterlegen](#schritt-4-keytab-im-system-hinterlegen)
- [Schritt 5: Kerberos Realm am Verzeichnis eintragen](#schritt-5-kerberos-realm-am-verzeichnis-eintragen)
- [Schritt 6: Browser vorbereiten](#schritt-6-browser-vorbereiten)
- [Schritt 7: Testen](#schritt-7-testen)
- [Button „Mit Windows anmelden“](#button-mit-windows-anmelden)
- [Windows-Anmeldung nur aus bestimmten Netzen](#windows-anmeldung-nur-aus-bestimmten-netzen)
- [Reverse Proxy und nginx](#reverse-proxy-und-nginx)
- [Wie Benutzer zugeordnet werden](#wie-benutzer-zugeordnet-werden)
- [Keytab erneuern (Kennwortwechsel)](#keytab-erneuern-kennwortwechsel)
- [Fehlersuche](#fehlersuche)
- [Sicherheit](#sicherheit)
- [Alternative: Webserver (IIS, Apache)](#alternative-webserver-iis-apache)
- [Umstieg vom alten NTLM-Endpunkt](#umstieg-vom-alten-ntlm-endpunkt)
- [Einstellungen im Überblick](#einstellungen-im-überblick)
- [Was unterstützt wird](#was-unterstützt-wird)

## Zwei Wege, ein Schalter

Es gibt zwei Wege, Windows-Benutzer anzumelden. Sie lassen sich gleichzeitig
betreiben, die Seite **Administration, Anmeldung, Windows-Anmeldung** zeigt beide
nebeneinander:

| Weg | Wer prüft das Ticket? | Wann sinnvoll |
|---|---|---|
| **1. Kerberos** (empfohlen) | Das System selbst, mit dem Keytab | Standard. Braucht nur Dienstkonto, SPN und Keytab. Diese Anleitung |
| **2. Webserver** (IIS, Apache) | Der Webserver, er meldet den Benutzer als `REMOTE_USER` | Wenn schon ein Webserver mit Windows-Authentifizierung davor steht. Siehe [Alternative: Webserver](#alternative-webserver-iis-apache) |

Dazu kommt der alte NTLM-Endpunkt, der **veraltet** ist (siehe
[Umstieg](#umstieg-vom-alten-ntlm-endpunkt)). Alle Wege hängen am selben
Gesamtschalter **Automatische Windows-Anmeldung aktiv**: Ist er aus, erscheint
für alle die normale Anmeldeseite.

## So funktioniert es

1. Der Benutzer öffnet die Anmeldeseite. Im Hintergrund ruft die Seite
   `/auth/kerberos` auf.
2. Der Browser holt beim Domain Controller ein Dienstticket für
   `HTTP/<Servername>` und schickt es im Header `Authorization: Negotiate …`.
3. Das System entschlüsselt das Ticket mit dem Schlüssel aus dem **Keytab**. Nur
   der Domain Controller und dieses System kennen diesen Schlüssel. Damit ist
   bewiesen, dass das Ticket echt ist und wem es gehört.
4. Der Benutzer wird im Verzeichnis gesucht, mit dem Login-Workflow geprüft und
   angemeldet. Klappt etwas nicht, erscheint ganz normal die Anmeldeseite mit
   Passwort.

Kerberos funktioniert nur, wenn der Rechner den Domain Controller erreicht
(Firmennetz oder VPN) und der Benutzer an der Domäne angemeldet ist.

## Voraussetzungen

- **HTTPS** mit gültigem Zertifikat. Das System terminiert kein TLS, davor
  gehört ein Reverse Proxy (siehe [DEPLOYMENT.md](DEPLOYMENT.md)).
- **Ein DNS-Name** für das System, z. B. `auth.firma.local` oder
  `login.firma.de`, als **A-Eintrag** (kein CNAME, siehe
  [Fehlersuche](#fehlersuche)). Der Browser muss genau diesen Namen verwenden,
  keine IP-Adresse.
- **Ein Active Directory** und ein Konto mit Rechten, ein Dienstkonto
  anzulegen und SPNs zu setzen.
- **Gleiche Uhrzeit**: Server, Domain Controller und Clients dürfen höchstens
  5 Minuten abweichen. Am besten überall NTP bzw. die Domänenzeit nutzen.
- Das System braucht **keinen** Zugriff auf Kerberos-Ports (88) und muss
  **nicht** in die Domäne aufgenommen werden. Es genügt der LDAP-Zugriff, den
  das Verzeichnis ohnehin hat.

## Alle Werte auf einen Blick

Im Beispiel heißt die Domäne `firma.local`, das System `auth.firma.local`.

| Was | Wert im Beispiel | Wo eintragen |
|---|---|---|
| Dienstkonto | `svc-auth` | Active Directory, Schritt 1 |
| Kerberos Realm | `FIRMA.LOCAL` (Domäne in **Großbuchstaben**) | `ktpass` und am Verzeichnis, Feld **Kerberos Realm** |
| SPN | `HTTP/auth.firma.local` | Am Dienstkonto, `setspn`, Schritt 2 |
| Principal im Keytab | `svc-auth@FIRMA.LOCAL` (Konto, nicht der SPN) | `ktpass /princ`, Schritt 3 |
| Verschlüsselung | `AES256` (`/crypto AES256-SHA1`) | `ktpass` und am Dienstkonto |
| Keytab | `auth.keytab` | Administration, Anmeldung, Windows-Anmeldung, Hochladen |
| Adresse im Browser | `https://auth.firma.local` | Intranetzone bzw. `AuthServerAllowlist` |
| Zeitabweichung | höchstens 5 Minuten | NTP |

Regeln, an denen die meisten Einrichtungen scheitern:

- Der SPN muss **exakt** dem Namen entsprechen, den der Browser aufruft
  (`HTTP/` + Hostname aus der Adresszeile, ohne Port, ohne `https://`).
- Der SPN darf nur an **einem** Konto hängen.
- Der **Realm** schreibt sich immer in Großbuchstaben.
- Das Dienstkonto muss **AES256** erlauben, und das Keytab muss AES256 enthalten.

## Schritt 1: Dienstkonto anlegen

Lege in Active Directory ein eigenes Konto für das System an, auf dem der SPN
liegt. Das Konto braucht **keine** besonderen Rechte, ausdrücklich keine
Domänenadministration. Es darf sich auch nirgends interaktiv anmelden.

Per PowerShell auf einem Domain Controller oder einem Rechner mit RSAT:

```powershell
New-ADUser -Name "svc-auth" `
    -SamAccountName "svc-auth" `
    -UserPrincipalName "svc-auth@firma.local" `
    -AccountPassword (Read-Host -AsSecureString "Kennwort für svc-auth") `
    -Enabled $true `
    -PasswordNeverExpires $true `
    -CannotChangePassword $true `
    -KerberosEncryptionType AES128,AES256
```

- Wähle ein **langes, zufälliges Kennwort** (mindestens 25 Zeichen). Es muss
  niemand eintippen.
- **`PasswordNeverExpires`**: Läuft das Kennwort ab oder wird es geändert, ist
  das Keytab ungültig und die Anmeldung fällt auf das Passwort zurück. Siehe
  [Keytab erneuern](#keytab-erneuern-kennwortwechsel).
- **`KerberosEncryptionType AES128,AES256`** entspricht in der Oberfläche den
  Kontooptionen „Dieses Konto unterstützt Kerberos-AES-128-Bit-Verschlüsselung“
  und „…256-Bit-Verschlüsselung“ (Active Directory-Benutzer und -Computer,
  Eigenschaften, Konto). Ohne diese Option stellt der Domain Controller Tickets
  mit dem veralteten RC4 aus.

Ein vorhandenes Konto lässt sich entsprechend anpassen:

```powershell
Set-ADUser svc-auth -KerberosEncryptionType AES128,AES256
```

## Schritt 2: SPN registrieren

Der **Service Principal Name** sagt dem Domain Controller, welches Konto den
Dienst `HTTP/auth.firma.local` betreibt. Aus einer Eingabeaufforderung mit
Domänenrechten:

```bat
setspn -S HTTP/auth.firma.local FIRMA\svc-auth
```

`-S` prüft vorher, ob der SPN schon vergeben ist, und bricht dann ab. Das ist
gewollt: Ein doppelter SPN macht Kerberos unbrauchbar (der Domain Controller
stellt dann gar keine Tickets mehr aus).

Prüfen:

```bat
setspn -L svc-auth
setspn -Q HTTP/auth.firma.local
setspn -X
```

- `-L` zeigt die SPNs des Kontos.
- `-Q` zeigt, wer den SPN hat. Es darf genau ein Konto sein.
- `-X` listet alle doppelten SPNs der Domäne. Es sollte nichts erscheinen, das
  mit `HTTP/auth.firma.local` zu tun hat.

Ist das System unter mehreren Namen erreichbar (z. B. `auth` und
`auth.firma.local`), registriere jeden Namen, den Benutzer eintippen:

```bat
setspn -S HTTP/auth FIRMA\svc-auth
```

Alle diese Namen funktionieren mit demselben Keytab.

## Schritt 3: Keytab erzeugen

Das Keytab ist die Datei mit dem Schlüssel des Dienstkontos. Erzeuge es auf
einem Domain Controller oder einem Rechner mit `ktpass`. In **PowerShell** alles
in **einer** Zeile (das `^` zum Umbrechen gibt es nur in der Eingabeaufforderung
`cmd`):

```powershell
mkdir C:\temp -ErrorAction SilentlyContinue
ktpass /princ svc-auth@FIRMA.LOCAL /mapuser FIRMA\svc-auth /crypto AES256-SHA1 /ptype KRB5_NT_PRINCIPAL /pass * /out C:\temp\auth.keytab
```

Die Bestandteile:

| Parameter | Bedeutung |
|---|---|
| `/princ svc-auth@FIRMA.LOCAL` | Der **Kontoname** des Dienstkontos, ein `@` und der **Realm in Großbuchstaben**. Nicht den SPN (`HTTP/…`) eintragen, siehe unten |
| `/mapuser FIRMA\svc-auth` | Das Dienstkonto aus Schritt 1 (`NETBIOS-DOMÄNE\Konto`) |
| `/crypto AES256-SHA1` | Schlüsseltyp AES256. Das ist der Typ, den das System und Windows heute verwenden |
| `/ptype KRB5_NT_PRINCIPAL` | Namenstyp, wie ihn Active Directory erwartet |
| `/pass *` | Fragt das Kennwort ab. Gib das Kennwort des Dienstkontos ein |
| `/out` | Zieldatei |

Warum der Kontoname und nicht der SPN? Ein AES-Schlüssel entsteht aus dem
Kennwort **und einem „Salt“**. Active Directory nimmt für ein Benutzerkonto den
Realm plus Kontonamen (`FIRMA.LOCALsvc-auth`), `ktpass` den Namen aus `/princ`.
Gibst du dort `HTTP/auth.firma.local@…` an, versucht `ktpass`, den UPN des Kontos
auf den SPN umzustellen, damit beides zusammenpasst. Das scheitert in vielen
Umgebungen (Meldung `Failed to set property 'userPrincipalName' … 0x13`), und
dann passt der Schlüssel im Keytab nicht zu dem, mit dem der Domain Controller
die Tickets verschlüsselt (Fehler „Kein Schlüssel im Keytab passt zum Ticket“).
Mit dem Kontonamen stimmt der Salt immer. Der SPN bleibt dabei über `setspn`
(Schritt 2) am Konto, und das System probiert ohnehin alle Schlüssel im Keytab
durch, der Name im Keytab ist ihm egal. Für Apache/`mod_auth_gssapi` gilt das
nicht, dort muss der Principal der SPN sein.

Wichtig:

- **`ktpass` setzt das Kennwort des Kontos** auf den eingegebenen Wert und
  erhöht die Schlüsselversion. Gib deshalb genau das Kennwort aus Schritt 1 ein
  oder merke dir das neue. Läuft das System bereits mit einem älteren Keytab,
  gilt der alte Schlüssel ab diesem Moment nicht mehr.
- **`ktpass` gibt den Schlüssel im Klartext in der Konsole aus** (die lange
  Hex-Zeile `keylength 32 (0x…)`). Teile diese Ausgabe nicht, kopiere sie nicht
  in Tickets oder Chats. Ist sie versehentlich offengelegt worden, erzeuge das
  Keytab mit einem neuen Kennwort neu.
- **Prüfe danach den UPN** des Dienstkontos. Er sollte unverändert
  `svc-auth@firma.local` sein:

  ```powershell
  Get-ADUser svc-auth -Properties UserPrincipalName, ServicePrincipalNames |
      Select-Object UserPrincipalName, ServicePrincipalNames
  ```
- **Die Datei ist so geheim wie das Kennwort.** Übertrage sie nur verschlüsselt
  (z. B. direkt in die Administration hochladen) und lösche sie danach vom
  Domain Controller.
Das System unterstützt Keytabs mit den Schlüsseltypen AES256, AES128 und
(veraltet) RC4. DES wird ignoriert.

## Schritt 4: Keytab im System hinterlegen

Es gibt zwei Wege. Nimm den ersten, wenn du nichts Besonderes brauchst.

### Weg A: Hochladen (empfohlen)

1. Als Administrator anmelden.
2. **Administration, Anmeldung, Windows-Anmeldung** öffnen.
3. Bei **Keytab** die Datei `auth.keytab` auswählen und auf **Hochladen** klicken.

Das System prüft die Datei, zeigt die enthaltenen Principals mit
Verschlüsselungstyp und Schlüsselversion an und legt sie **verschlüsselt** (mit
dem `APP_KEY`) in der Datenbank ab. Der Schlüssel selbst wird nie wieder
angezeigt. Bei mehreren Instanzen mit gemeinsamer Datenbank gilt das Keytab für
alle, und es ist in der [Datensicherung](BACKUP.md) enthalten.

### Weg B: Datei im Dateisystem (Docker, Konfigurationsmanagement)

Lege das Keytab als Datei ab und trage den Pfad in der `.env` ein:

```dotenv
KERBEROS_KEYTAB=/etc/auth/auth.keytab
```

Bei Docker binde die Datei schreibgeschützt ein, z. B. in einer
`docker-compose.override.yml` neben der `docker-compose.yml`:

```yaml
services:
  app:
    volumes:
      - ./auth.keytab:/etc/auth/auth.keytab:ro
```

Der Webserver im Container läuft als Benutzer `www-data` (Kennung 33). Die Datei
muss für ihn lesbar sein, aber für niemanden sonst:

```bash
sudo chown 33:33 auth.keytab && sudo chmod 400 auth.keytab
```

Danach `docker compose up -d`. Ist `KERBEROS_KEYTAB` gesetzt, hat die Datei
Vorrang vor einem hochgeladenen Keytab, und der Upload in der Administration ist
gesperrt. Zum Austauschen ersetzt du die Datei.

## Schritt 5: Kerberos Realm am Verzeichnis eintragen

Das System ordnet jeden angemeldeten Benutzer anhand des **Realms im Ticket**
einem Verzeichnis zu. Ohne Eintrag meldet sich niemand an, auch wenn Kerberos
selbst funktioniert.

1. **Administration, Anmeldung, Verzeichnisse** öffnen, das Active Directory bearbeiten.
2. Im Feld **Kerberos Realm** den Realm eintragen: `FIRMA.LOCAL`.
3. Speichern.

Der Realm wird ohne Beachtung der Groß- und Kleinschreibung verglichen, und zwar
mit den Feldern **Kerberos Realm**, **Realm** und **Domain** des Verzeichnisses
(in dieser Reihenfolge). Heißt die Domäne `firma.local` und ist unter **Domain**
auch `firma.local` eingetragen, passt es schon. Ein Ticket aus einem fremden
Realm wird **nie** einem anderen Verzeichnis zugeschlagen. Bei mehreren Domänen
oder Forests mit Vertrauensstellung legst du pro Realm ein Verzeichnis an.

Die Seite **Administration, Anmeldung, Windows-Anmeldung** zeigt zu jedem Realm im Keytab, welches
Verzeichnis dazu gehört. „keins zugeordnet“ heißt: hier fehlt etwas.

## Schritt 6: Browser vorbereiten

Browser schicken Kerberos-Tickets nur an Server, denen sie vertrauen. Das ist
Absicht, sonst könnte jede Webseite ein Ticket anfordern.

### Edge und Chrome unter Windows

Der Server muss zur **Zone „Lokales Intranet“** gehören. Namen **mit Punkt**
(`auth.firma.local`) hält Windows automatisch für Internet. Trage ihn deshalb
ausdrücklich ein:

- **Per Gruppenrichtlinie (empfohlen):** Computerkonfiguration oder
  Benutzerkonfiguration, Administrative Vorlagen, Windows-Komponenten,
  Internet Explorer, Internetsystemsteuerung, Sicherheitsseite,
  **Liste der Site-zu-Zonen-Zuweisungen**. Wert: `https://auth.firma.local`,
  Zone `1` (Intranet).
- **Von Hand zum Ausprobieren:** Windows-Suche „Internetoptionen“, Reiter
  Sicherheit, Lokales Intranet, Sites, Erweitert, Adresse hinzufügen.

Außerdem muss in dieser Zone die Option **Automatische Anmeldung nur in der
Intranetzone** gelten. Das ist der Standard.

Alternativ (und zusätzlich bei Chrome/Edge auf anderen Systemen) gibt es die
Browser-Richtlinie **`AuthServerAllowlist`** (Edge: „Configure list of allowed
authentication servers“). Wert: `auth.firma.local` oder `*.firma.local`.

### Firefox

In `about:config` den Eintrag `network.negotiate-auth.trusted-uris` auf
`auth.firma.local` setzen, oder per Richtlinie:

```json
{ "policies": { "Authentication": { "SPNEGO": ["auth.firma.local"] } } }
```

### macOS und Linux

Der Benutzer braucht ein gültiges Kerberos-Ticket (`kinit benutzer@FIRMA.LOCAL`
oder die Kerberos-Anmeldung des Systems für Domänenrechner). Chrome braucht
zusätzlich `--auth-server-allowlist="auth.firma.local"`.

## Schritt 7: Testen

1. **Administration, Anmeldung, Windows-Anmeldung** öffnen.
2. Bei **Anmeldung testen** auf **Jetzt testen** klicken. Dein Browser schickt
   sein Ticket, das System zeigt, wen es erkennt. Du wirst dabei nicht neu
   angemeldet und niemand wird angelegt.

Mögliche Ergebnisse:

- **„Das hat geklappt“**: Benutzer, Verzeichnis und Verschlüsselung stimmen.
- **„Ticket gültig, aber noch nicht alles passt“**: Kerberos läuft, nur die
  Zuordnung fehlt (z. B. das Feld **Kerberos Realm** am Verzeichnis). Die
  Meldung sagt, was fehlt.
- **„Das hat nicht geklappt“**: Die Meldung nennt den genauen Grund. Die
  Lösungen stehen unter [Fehlersuche](#fehlersuche).

Danach in einem **neuen Browserfenster** abmelden und die Anmeldeseite
aufrufen. Wer im Firmennetz an Windows angemeldet ist, kommt ohne Eingabe ins
Portal. Wer sich ausdrücklich abmeldet, bleibt abgemeldet (die Anmeldeseite
versucht dann nicht erneut automatisch, sich anzumelden), kann sich aber über
den Button **Mit Windows anmelden** gleich wieder per Kerberos anmelden.

## Button „Mit Windows anmelden“

Unter dem Anmeldeformular erscheint der Button **Mit Windows anmelden**, wenn

- die **Automatische Windows-Anmeldung** aktiv ist,
- mindestens ein Verfahren bereitsteht (Kerberos mit Keytab oder der alte
  NTLM-Endpunkt) und
- der Button nicht abgeschaltet ist (Administration, Anmeldung, Windows-Anmeldung,
  **Button „Mit Windows anmelden“ auf der Anmeldeseite**, Standard: an).

Er taucht auf, wenn die stille Anmeldung nicht klappt (z. B. weil der Browser
kein Ticket schickt), und immer, wenn man sich gerade manuell abgemeldet hat.
Ein Klick probiert die Windows-Anmeldung erneut. Die Sperre nach der Abmeldung
gilt dafür nicht: Sie soll nur verhindern, dass man ungefragt wieder angemeldet
wird, nicht, dass man es selbst anstößt. Klappt es nicht, steht unter dem Button
ein Hinweis, und die Anmeldung mit Benutzername und Passwort bleibt möglich.

Der **Systemstatus** zeigt Kerberos als eigene Zeile, und im **Audit-Log**
erscheinen die Anmeldungen als „Anmeldung über Windows“ mit Methode
`windows_sso_kerberos` und dem Principal.

## Windows-Anmeldung nur aus bestimmten Netzen

Kerberos klappt nur, wenn der Rechner den Domain Controller erreicht. Wer von
außerhalb kommt (Heimarbeit ohne VPN, Mobilgerät), bekommt sonst vergeblich den
stillen Anmeldeversuch und den Windows-Button zu sehen. Mit einer Netzliste
bietet das System die Windows-Anmeldung nur dort an, wo sie gedacht ist:

1. **Administration, Anmeldung, Windows-Anmeldung** öffnen.
2. Im Feld **Windows-Anmeldung nur aus diesen Netzen anbieten** die Netze eintragen,
   eins pro Zeile oder durch Komma getrennt:

   ```
   10.0.0.0/8
   192.168.1.0/24
   203.0.113.7
   fd00::/8
   ```

3. Speichern.

Was passiert:

- **Aus den Netzen:** Alles wie gewohnt, mit stillem Versuch und Button.
- **Von anderswo:** Kein stiller Versuch, kein Button, die Anmeldeseite zeigt
  gleich Passwort und Passkey. Die Endpunkte `/auth/kerberos` und
  `/auth/negotiate` antworten mit `403`, und ein Benutzer, den der Webserver per
  `REMOTE_USER` meldet, wird nicht automatisch angemeldet. Die Einschränkung
  gilt also für **alle** Verfahren und nicht nur für die Anzeige.
- **Leer:** Keine Einschränkung, die Windows-Anmeldung wird überall angeboten
  (Standard).
- **Der Test** unter **Anmeldung testen** funktioniert auch von außerhalb, damit
  man Kerberos prüfen kann. Unter der Netzliste steht, ob die eigene Adresse in
  den Netzen liegt.

Wichtig: Entscheidend ist die Adresse, die das System für den Client sieht.
Hinter einem Reverse Proxy ist das nur dann die echte Adresse, wenn
`TRUSTED_PROXIES` gesetzt ist (siehe [DEPLOYMENT.md](DEPLOYMENT.md)). Sonst
sieht das System immer die Adresse des Proxys. Stimmt die unter der Netzliste
angezeigte Adresse nicht mit deiner überein, ist das die Ursache.

Die Liste ersetzt keine Sicherheit: Wer ein gültiges Kerberos-Ticket hat, wird
auch bei einer gefälschten Adresse nur als er selbst angemeldet. Sie ist vor
allem eine Bequemlichkeit und beim alten NTLM-Endpunkt eine zusätzliche Bremse.

## Reverse Proxy und nginx

Kerberos ist **nicht** an die Verbindung gebunden. Ein Reverse Proxy, der TLS
beendet und die Anfrage weiterreicht, funktioniert ohne Besonderheiten (anders
als beim alten NTLM-Verfahren). Wichtig sind drei Dinge:

- **Der Header `Authorization` muss durchgereicht werden.** Das tun nginx,
  Apache, Traefik, Caddy und HAProxy standardmäßig. Bei **IIS mit ARR** muss auf
  der ARR-Site die anonyme Authentifizierung aktiv und die
  Windows-Authentifizierung aus sein, sonst verbraucht IIS den Header selbst.
- **Große Header müssen erlaubt sein.** Ein Kerberos-Ticket enthält die
  Gruppenmitgliedschaften des Benutzers und wird bei vielen Gruppen groß. Header
  über 8 KB sind üblich, die Voreinstellung von nginx bricht dann mit
  `400 Request Header Or Cookie Too Large` ab. Das mitgelieferte Docker-Image und
  das Installationsskript setzen deshalb
  `large_client_header_buffers 8 32k;`. Bei einem eigenen vorgeschalteten nginx
  trägst du das im `http`- oder `server`-Block ein:

  ```nginx
  large_client_header_buffers 8 32k;
  ```

  Bei Apache heißt die Einstellung `LimitRequestFieldSize 32768`, bei Traefik
  `maxRequestHeaderBytes`, bei HAProxy `tune.bufsize`.
- **`TRUSTED_PROXIES`** muss wie bei jedem anderen Betrieb hinter einem Proxy
  gesetzt sein (siehe [DEPLOYMENT.md](DEPLOYMENT.md)), damit die Rate-Begrenzung
  die echte Client-Adresse sieht.

Die Kerberos-Prüfung braucht **keine** Einstellung am Webserver und kein
`REMOTE_USER`.

## Wie Benutzer zugeordnet werden

- Aus dem Ticket kommen **Benutzername** (z. B. `jdoe`) und **Realm**.
- Das Verzeichnis wird über den Realm bestimmt (Schritt 5).
- Der Benutzer wird im Verzeichnis zuerst über `sAMAccountName` gesucht, danach
  über den `userPrincipalName` (`jdoe@firma.local`).
- **Computerkonten** (Name endet auf `$`) werden abgewiesen.
- Der **Gruppenfilter** des Verzeichnisses („Anmeldung nur für Mitglieder
  bestimmter Gruppen“) gilt auch hier.
- Der **Login-Workflow** läuft wie bei jeder Anmeldung. Die Methode heißt
  `windows_sso_kerberos` und zählt in den Workflow-Bedingungen als
  „Windows-Anmeldung (SSO)“. Ein Workflow, der für Windows-Anmeldungen einen
  zweiten Faktor verlangt, greift also auch hier.
- Gruppen, Rollen und Attribute kommen wie immer aus dem Verzeichnis. Die
  Gruppen im Ticket (PAC) werden nicht ausgewertet.
- Ist **Automatische Windows-Anmeldung aktiv** unter Administration, Anmeldung, Windows-Anmeldung
  ausgeschaltet, benutzt das System Kerberos nicht.

## Keytab erneuern (Kennwortwechsel)

Das Keytab enthält den Schlüssel zum Kennwort des Dienstkontos. Wird das Kennwort
geändert (auch durch `ktpass`), hat das Konto eine neue **Schlüsselversion**, und
Tickets, die der Domain Controller danach ausstellt, passen nicht mehr zum alten
Keytab. Die Seite **Administration, Anmeldung, Windows-Anmeldung** zeigt die Schlüsselversion (die
Spalte **Version**).

So wechselst du ohne Ausfall:

1. Neues Keytab mit `ktpass` erzeugen (Schritt 3).
2. In **Administration, Anmeldung, Windows-Anmeldung** hochladen. Es ersetzt das bisherige.
3. Anmeldung testen.

Bereits ausgestellte Tickets bleiben bis zu 10 Stunden gültig und tragen noch
die alte Schlüsselversion. Das System probiert **alle** Schlüssel eines Typs aus
dem Keytab durch, bevorzugt die passende Version. Ein Keytab, das die alte
**und** die neue Version enthält, bedient deshalb beide Gruppen nahtlos. Führe
solche Keytabs mit `ktutil` (MIT Kerberos) zusammen:

```
ktutil
rkt auth-alt.keytab
rkt auth-neu.keytab
wkt auth.keytab
quit
```

Ohne das schlagen Anmeldungen mit alten Tickets fehl, bis sie ablaufen oder der
Benutzer sich an Windows neu anmeldet (`klist purge` löscht die Tickets).
Meldungen dazu stehen im Log (`Kein Schlüssel im Keytab passt zum Ticket …`),
und die Anmeldeseite fällt auf das Passwort zurück. Wechsle das Kennwort daher
möglichst außerhalb der Arbeitszeit.

## Fehlersuche

### Erst prüfen

- **Administration, Anmeldung, Windows-Anmeldung, Jetzt testen** nennt in der Regel den genauen
  Grund.
- **Systemstatus** zeigt, ob das Keytab geladen ist und ob zu jedem Realm ein
  Verzeichnis gehört.
- Das Log (`storage/logs/laravel.log`, bei Docker `docker compose logs app`)
  enthält für jede abgelehnte Anmeldung eine Zeile
  `Kerberos-Anmeldung abgelehnt: …` mit dem Grund. Der Browser bekommt aus
  Sicherheitsgründen nur eine allgemeine Antwort.
- Am Windows-Client: `klist get HTTP/auth.firma.local` muss ein Ticket liefern.
  Kommt stattdessen ein Fehler, liegt es am SPN (fehlt, doppelt) oder am
  DNS-Namen, nicht am System. `klist purge` löscht die zwischengespeicherten
  Tickets, danach neu versuchen.

### Meldungen und Lösungen

| Meldung oder Symptom | Ursache | Lösung |
|---|---|---|
| „Der Browser hat kein Kerberos-Ticket geschickt“ (Test) | Server nicht in Intranetzone, Name passt nicht zum SPN, Rechner nicht in der Domäne oder kein Zugriff auf den Domain Controller | Schritt 6; Adresse **mit dem Namen aus dem SPN** aufrufen, nicht per IP; `klist get HTTP/…` prüfen |
| „Der Browser hat nur NTLM geschickt“ / „bietet kein Kerberos an“ | Der Browser konnte kein Ticket für den SPN bekommen und fällt auf NTLM zurück | SPN fehlt oder ist doppelt (`setspn -Q`, `setspn -X`); DNS-Name stimmt nicht |
| „Kein Schlüssel im Keytab passt zum Ticket“ | Kennwort des Dienstkontos geändert, Keytab veraltet; SPN hängt an einem anderen Konto als dem im Keytab; **Salt passt nicht**, weil das Keytab mit `/princ HTTP/…` erzeugt wurde und `ktpass` den UPN nicht setzen durfte | Keytab mit `/princ svc-auth@REALM` neu erzeugen (Schritt 3) und hochladen; `klist purge` am Client; `setspn -Q` prüfen |
| „Das Ticket … ist mit RC4-HMAC verschlüsselt, aber das Keytab enthält keinen Schlüssel dieses Typs“ | Dienstkonto stellt noch RC4 aus, das Keytab hat nur AES | `KerberosEncryptionType AES256` am Konto setzen (Schritt 1), danach Kennwort einmal neu setzen bzw. Keytab neu erzeugen |
| „Das Ticket … ist mit AES256 verschlüsselt, aber das Keytab enthält keinen Schlüssel dieses Typs“ | Das Keytab wurde nur mit RC4 erzeugt | Mit `/crypto AES256-SHA1` neu erzeugen |
| „Die Uhrzeit des Clients weicht um … Sekunden ab“ | Zeit stimmt nicht | NTP bzw. Domänenzeit; erlaubt sind 300 Sekunden |
| „Das Ticket gilt für den Dienst …, erwartet wird HTTP/…“ | Das Ticket wurde für einen anderen Dienst ausgestellt | Prüfe, dass wirklich der HTTP-SPN verwendet wird |
| „Kerberos funktioniert, aber kein aktives Verzeichnis gehört zum Realm …“ | Feld **Kerberos Realm** fehlt | Schritt 5 |
| „…im Verzeichnis gibt es keinen Benutzer …“ | Konto liegt nicht im Suchbereich des Verzeichnisses (User-DN) oder ist von einem Gruppenfilter ausgeschlossen | Verzeichniseinstellungen prüfen |
| „Dasselbe Token wurde schon einmal verwendet (Replay)“ | Ein Proxy oder Client sendet dieselbe Anfrage doppelt, oder jemand spielt ein abgefangenes Token ein | Proxy prüfen. Nur zur Fehlersuche kurz `KERBEROS_REPLAY_PROTECTION=false` setzen und danach wieder entfernen |
| Fehler 400 „Request Header Or Cookie Too Large“ | Das Ticket passt nicht in die Header-Puffer des Proxys | `large_client_header_buffers 8 32k;` (siehe oben) |
| Browser fragt nach Benutzername und Passwort | Der Server steht nicht in der Intranetzone bzw. `AuthServerAllowlist`; das Fenster ist nicht der Test auf der Anmeldeseite | Schritt 6 |
| Funktioniert nur mit kurzem Namen, nicht mit vollem Namen (oder umgekehrt) | Es ist nur einer der Namen als SPN registriert | Beide Namen registrieren (Schritt 2) |
| Funktioniert nicht, obwohl alles stimmt: Chrome und Edge lösen den **CNAME** auf | Der Browser ruft nicht den Namen aus der Adresszeile ab, sondern den kanonischen Namen (`HTTP/server01.firma.local`) | Den Namen als **A-Eintrag** anlegen oder die Browser-Richtlinie `DisableAuthNegotiateCnameLookup` setzen |

### Browser-Netzwerkanalyse

In den Entwicklertools (Reiter Netzwerk) sieht man bei `/auth/kerberos` zwei
Anfragen: erst `401` mit `WWW-Authenticate: Negotiate`, dann eine mit
`Authorization: Negotiate …`. Kommt die zweite nicht, schickt der Browser kein
Ticket (Schritt 6). Beginnt der Token-Text mit `TlRMTVNT` (Base64 von
`NTLMSSP`), ist es ein reines NTLM-Token, der Browser hat also kein
Kerberos-Ticket bekommen (SPN und DNS-Name prüfen).

## Sicherheit

Was das System bei jeder Kerberos-Anmeldung prüft:

- Das Ticket muss sich mit dem Schlüssel aus dem Keytab entschlüsseln lassen und
  die Prüfsumme muss stimmen. Ein gefälschtes Ticket besteht das nicht.
- Der **Authenticator** (Beweis, dass der Client den Sitzungsschlüssel kennt) muss
  stimmen und denselben Benutzer nennen wie das Ticket.
- Das Ticket darf weder abgelaufen noch ungültig sein, die Uhrzeit des Clients
  darf höchstens 5 Minuten abweichen.
- Ein Token wird nur **einmal** akzeptiert (Replay-Schutz).
- Der Dienst im Ticket muss `HTTP/…` sein.
- Das Verzeichnis wird **streng** über den Realm bestimmt, es gibt keinen
  Rückfall auf ein anderes Verzeichnis. Computerkonten werden abgewiesen.
- Fehlversuche werden pro Client-Adresse begrenzt (20 pro Minute).
- Auf Wunsch des Browsers antwortet das System mit dem Beweis, dass es den
  Dienstschlüssel kennt (gegenseitige Prüfung).

Was du beachten musst:

- **Das Keytab ist wie ein Kennwort.** Wer es hat, kann Tickets für jeden
  Benutzer fälschen. Das System speichert es verschlüsselt, zeigt es nie wieder
  an und nimmt es in die verschlüsselte Datensicherung auf. Gib es sparsam
  weiter und lösche Kopien.
- Das Dienstkonto bekommt **keine weiteren Rechte** und ist kein Administrator.
- Erzwinge **AES256** am Dienstkonto. RC4 ist veraltet und wird nur zur
  Kompatibilität gelesen. Die Administration warnt, wenn das Keytab nur RC4
  enthält.
- Betreibe das System nur über **HTTPS**.
- Wer im Unternehmens-Netz an einem Rechner angemeldet ist, ist per Kerberos
  angemeldet. Gemeinsam genutzte Rechner und Terminalserver sollten mit
  Benutzerkonto je Person laufen oder die automatische Anmeldung am Browser
  nicht erlauben. Die Abmeldung im System setzt ein Cookie, das die automatische
  Anmeldung danach für 8 Stunden verhindert.

## Alternative: Webserver (IIS, Apache)

Statt Kerberos im System zu betreiben, kann ein Webserver die Prüfung
übernehmen. Er prüft das Ticket und reicht den Benutzer als Variable
`REMOTE_USER` an das System weiter. Das System sucht ihn im Verzeichnis, gleicht
ihn ab und meldet ihn an. Der Weg hat **Vorrang**, sobald der Webserver einen
Benutzer liefert, und hängt am selben Gesamtschalter. Ist `REMOTE_USER` nicht
gesetzt, erscheint die normale Anmeldeseite. Die Verwaltung zeigt unter
**Verfahren im Überblick**, ob der Webserver gerade einen Benutzer meldet.

Die Dienstkonto- und SPN-Schritte 1 und 2 gelten auch hier, dazu kommt die
Einrichtung am Webserver. Das Keytab im System und der Realm am Verzeichnis
werden dafür nicht gebraucht, der Realm im Benutzernamen (`FIRMA\jdoe`) genügt.

### IIS (Windows-Authentifizierung)

1. Rolle „Windows-Authentifizierung“ installieren.
2. In der Site: Anonyme Authentifizierung **aus**, Windows-Authentifizierung
   **an**, Anbieter `Negotiate` vor `NTLM`.
3. SPN am Konto des Anwendungspools: `setspn -S HTTP/auth.firma.local FIRMA\svc-auth`
4. PHP läuft per FastCGI. IIS reicht den Benutzer als `REMOTE_USER` oder
   `AUTH_USER` durch (Standardverhalten).

### Apache (`mod_auth_gssapi`)

Keytab mit dem **SPN als Principal** erzeugen (hier, anders als im System, muss
der Principal `HTTP/…` heißen, damit Apache den Schlüssel findet):

```bat
ktpass -princ HTTP/auth.firma.local@FIRMA.LOCAL -mapuser svc-auth -crypto AES256-SHA1 -ptype KRB5_NT_PRINCIPAL -out auth.keytab
```

```apache
<Location />
    AuthType GSSAPI
    AuthName "Windows SSO"
    GssapiCredStore keytab:/etc/apache2/auth.keytab
    GssapiLocalName On
    Require valid-user
</Location>
```

Apache setzt `REMOTE_USER`, das über PHP-FPM an das System weitergereicht wird.
nginx hat kein Kerberos-Modul in der Standardausführung. Dort bietet sich die
Variante 1 (Kerberos direkt im System) an.

## Umstieg vom alten NTLM-Endpunkt

Der frühere Endpunkt `/auth/negotiate` ist **veraltet** und wird in einer
späteren Version entfernt. Er liest den Windows-Benutzernamen aus einer
NTLM-Nachricht, prüft aber nicht, ob die Antwort zum Konto gehört. Wer im Netz
einen NTLM-Header selbst baut, kann sich als beliebiger Benutzer ausgeben. Er
war für den Fall gedacht, dass es keinen Webserver mit Kerberos gibt. Dafür ist
jetzt die Kerberos-Anmeldung da.

So steigst du um:

1. Kerberos einrichten (Schritte 1 bis 6) und testen (Schritt 7).
2. Unter **Administration, Anmeldung, Windows-Anmeldung** den Haken bei **Alten NTLM-Endpunkt weiter
   erlauben** entfernen und speichern.
3. Prüfen, dass sich Benutzer weiter anmelden. Im Audit-Log sollten
   Windows-Anmeldungen jetzt die Methode `windows_sso_kerberos` haben. Taucht
   `windows_sso_ntlm` auf, ist bei diesem Client noch etwas offen.

Bis zur Abschaltung bleibt der Endpunkt im Standard aktiv, damit bestehende
Installationen weiterlaufen. Er ist als veraltet gekennzeichnet:

- Antworten enthalten den Header `Deprecation: true`.
- Jede Anmeldung darüber schreibt eine Warnung ins Log und markiert den
  Audit-Eintrag mit `deprecated`.
- Der **Systemstatus** zeigt eine Warnung, solange er aktiv ist.
- Die Anmeldeseite versucht zuerst Kerberos und nur zusätzlich den alten
  Endpunkt.

Der Weg über den Webserver (IIS Windows-Authentifizierung oder Apache
`mod_auth_gssapi`, der `REMOTE_USER` setzt) wird weiterhin unterstützt, ist
aber nicht mehr nötig. Er hat Vorrang, wenn der Webserver einen Benutzer
meldet.

## Einstellungen im Überblick

| Wo | Einstellung | Wirkung |
|---|---|---|
| Administration, Anmeldung, Windows-Anmeldung | Automatische Windows-Anmeldung aktiv | Gesamtschalter: Schaltet **alle** Verfahren (Kerberos, NTLM, `REMOTE_USER`) und den Button ein oder aus. |
| Administration, Anmeldung, Windows-Anmeldung | Button „Mit Windows anmelden“ auf der Anmeldeseite | Button ein/aus (Standard: an) |
| Administration, Anmeldung, Windows-Anmeldung | Windows-Anmeldung nur aus diesen Netzen anbieten | Netze (IPv4/IPv6, CIDR), aus denen die Windows-Anmeldung angeboten wird. Leer: überall |
| Administration, Anmeldung, Windows-Anmeldung | Alten NTLM-Endpunkt weiter erlauben | Veraltetes Verfahren an/aus |
| Administration, Anmeldung, Windows-Anmeldung | Keytab hochladen/entfernen | Schlüssel des Dienstkontos |
| Administration, Anmeldung, Windows-Anmeldung | Einrichtungsanleitung ausblenden/anzeigen | Assistent mit den Schritten |
| Administration, Anmeldung, Verzeichnisse | Kerberos Realm | Ordnet Tickets einem Verzeichnis zu |
| `.env` | `KERBEROS_KEYTAB` | Pfad zu einer Keytab-Datei (hat Vorrang vor dem Upload) |
| `.env` | `KERBEROS_CLOCK_SKEW` | Erlaubte Zeitabweichung in Sekunden (Standard 300) |
| `.env` | `KERBEROS_SERVICE_CLASS` | Dienstklasse im SPN (Standard `HTTP`) |
| `.env` | `KERBEROS_REPLAY_PROTECTION` | Replay-Schutz (Standard `true`, nur zur Fehlersuche ausschalten) |

Technisch: Endpunkt `GET /auth/kerberos`, Konfiguration `config/kerberos.php`,
Audit-Ereignisse `login.windows_sso`, `kerberos.keytab_uploaded`,
`kerberos.keytab_removed`, `kerberos.settings_changed`.

## Was unterstützt wird

| | |
|---|---|
| Verschlüsselung | AES256-CTS-HMAC-SHA1-96, AES128-CTS-HMAC-SHA1-96, RC4-HMAC (veraltet) |
| Nicht unterstützt | DES, AES-SHA2 (RFC 8009), User-to-User-Authentifizierung, Delegation |
| Tokens | SPNEGO mit Kerberos (Windows, Chrome, Edge, Firefox) sowie rohes Kerberos; MS-KRB5 und KRB5 |
| Mehrere Domänen | Pro Realm ein Verzeichnis; Benutzer aus Domänen mit Vertrauensstellung funktionieren, wenn für ihren Realm ein Verzeichnis angelegt ist |
| Mehrere Hostnamen | Jeder am Dienstkonto registrierte SPN funktioniert mit demselben Keytab |
| Schlüsselwechsel | Mehrere Schlüsselversionen in einem Keytab werden alle verwendet |

Das System ist **keine** Kerberos-Bibliothek und braucht weder `php-krb5`, noch
`libkrb5`, noch `kinit`. Die Prüfung ist in PHP umgesetzt (OpenSSL für AES) und
gegen die Testvektoren aus RFC 3961 und RFC 3962 abgesichert.
