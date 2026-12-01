<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OidcKey;
use App\Models\SamlCertificate;
use App\Oidc\OidcKeyService;
use App\Saml\SamlCertificateService;
use App\Support\KeyRotation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Schlüssel und Zertifikate, mit denen das System Anmeldungen unterschreibt:
 * OpenID Connect nutzt Schlüssel, SAML nutzt Zertifikate. Eine Seite für beides.
 */
class SigningController extends Controller
{
    public function __construct(
        private readonly OidcKeyService $keys,
        private readonly SamlCertificateService $certificates,
    ) {}

    public function index(): View
    {
        return view('admin.signing.index', [
            'panels' => [
                'oidc' => $this->oidc(),
                'saml' => $this->saml(),
            ],
        ]);
    }

    /** @return array<string, mixed> */
    private function oidc(): array
    {
        $entries = $this->keys->publishableKeys()->map(function (OidcKey $key) {
            $details = openssl_pkey_get_details(openssl_pkey_get_public($key->public_key));
            $bits = $details['bits'] ?? null;

            return [
                'active' => (bool) $key->is_active,
                'name' => $key->kid,
                'algorithm' => $key->algorithm.($bits ? ', '.$bits.' Bit' : ''),
                'created' => $key->created_at,
                'expires' => $key->created_at->copy()->addYear(),
                'fingerprint' => $this->keys->fingerprint($key),
                'model' => $key,
            ];
        });

        $active = $entries->firstWhere('active', true);

        return $this->panel([
            'id' => 'oidc',
            'title' => 'OpenID Connect',
            'noun' => 'Schlüssel',
            'subject' => 'Schlüssel',
            'empty' => 'Beim ersten OpenID-Connect-Login wird automatisch ein Schlüssel erzeugt.',
            'address' => url('/.well-known/jwks.json'),
            'address_label' => 'Öffentliche Adresse (JWKS)',
            'address_hint' => 'Hier holen sich Anwendungen den öffentlichen Teil, um die Unterschrift zu prüfen.',
            'rotate' => route('admin.oidc-keys.rotate'),
            'rotate_title' => 'Neuen Schlüssel erzeugen',
            'rotate_message' => 'Ein neuer Schlüssel wird erzeugt und sofort zum Unterschreiben benutzt. Der bisherige bleibt, damit schon ausgestellte Tokens bis zu ihrem Ablauf prüfbar sind. Anwendungen holen sich den neuen Schlüssel selbst.',
            'auto' => [
                'enabled' => KeyRotation::enabled('oidc'),
                'next' => KeyRotation::oidcRenewalDate($active['model'] ?? null),
                'last' => KeyRotation::lastRun('oidc'),
                'error' => KeyRotation::lastError('oidc'),
                'route' => route('admin.oidc-keys.auto'),
                'text' => 'Das System erzeugt 30 Tage vor Ablauf des empfohlenen Jahres von selbst einen neuen Schlüssel. Der bisherige bleibt veröffentlicht, deshalb bleiben Tokens gültig und Anwendungen laden den neuen Schlüssel selbst.',
            ],
            'older_note' => 'Unterschreiben nichts mehr, bleiben aber veröffentlicht, damit ältere Tokens gültig bleiben.',
            'expired_text' => 'Der Schlüssel ist älter als ein Jahr.',
            'soon_headline' => 'Zeit für einen neuen Schlüssel',
            'since_label' => 'Erzeugt am',
        ], $entries);
    }

    /** @return array<string, mixed> */
    private function saml(): array
    {
        $entries = $this->certificates->publishable()->map(fn (SamlCertificate $cert) => [
            'active' => (bool) $cert->is_active,
            'name' => $cert->name,
            'algorithm' => $cert->algorithm,
            'created' => $cert->issued_at,
            'expires' => $cert->expires_at,
            'fingerprint' => $cert->fingerprint,
            'model' => $cert,
        ]);

        $active = $entries->firstWhere('active', true);

        return $this->panel([
            'id' => 'saml',
            'title' => 'SAML',
            'noun' => 'Zertifikat',
            'subject' => 'Zertifikat',
            'empty' => 'Beim ersten SAML-Login wird automatisch ein Zertifikat erzeugt.',
            'address' => url('/saml/metadata'),
            'address_label' => 'Metadaten-Adresse',
            'address_hint' => 'Diese Adresse gibst du der Anwendung. Sie enthält Zertifikat sowie Anmelde- und Abmelde-Adresse.',
            'rotate' => route('admin.saml-certificates.rotate'),
            'rotate_title' => 'Neues Zertifikat erzeugen',
            'rotate_message' => 'Ein neues Zertifikat wird erzeugt und sofort zum Unterschreiben benutzt. Das bisherige bleibt in den Metadaten, damit ältere Signaturen prüfbar sind. Anwendungen, die das Zertifikat fest eingetragen haben, müssen es danach austauschen.',
            'auto' => [
                'enabled' => KeyRotation::enabled('saml'),
                'next' => KeyRotation::samlRenewalDate($active['model'] ?? null),
                'last' => KeyRotation::lastRun('saml'),
                'error' => KeyRotation::lastError('saml'),
                'route' => route('admin.saml-certificates.auto'),
                'text' => 'Das System erzeugt 30 Tage vor Ablauf von selbst ein neues Zertifikat. Das bisherige bleibt in den Metadaten. Anwendungen, die die Metadaten-Adresse regelmäßig abrufen, übernehmen das neue selbst. Wo das Zertifikat von Hand eingetragen wurde, muss es danach ausgetauscht werden.',
            ],
            'older_note' => 'Unterschreiben nichts mehr, bleiben aber veröffentlicht, damit ältere Signaturen prüfbar sind.',
            'expired_text' => 'Das Zertifikat ist abgelaufen.',
            'soon_headline' => 'Zeit für ein neues Zertifikat',
            'since_label' => 'Ausgestellt am',
        ], $entries);
    }

    /**
     * Gemeinsame Aufbereitung: Zustand, Restlaufzeit und die Aufteilung in aktuell und früher.
     *
     * @param  array<string, mixed>  $base
     * @param  Collection<int, array<string, mixed>>  $entries
     * @return array<string, mixed>
     */
    private function panel(array $base, $entries): array
    {
        $active = $entries->firstWhere('active', true);
        $left = null;
        $tone = 'gray';
        $headline = 'Noch kein '.$base['noun'];
        $sub = $base['empty'];

        if ($active) {
            /** @var Carbon|null $expires */
            $expires = $active['expires'];
            $left = $expires ? (int) now()->startOfDay()->diffInDays($expires->copy()->startOfDay(), false) : null;

            if ($left !== null && $left < 0) {
                $tone = 'red';
                $headline = $base['id'] === 'saml' ? 'Das Zertifikat ist abgelaufen' : 'Der Schlüssel ist älter als ein Jahr';
                $sub = $base['id'] === 'saml'
                    ? 'Seit '.abs($left).' '.(abs($left) === 1 ? 'Tag' : 'Tagen').' abgelaufen. Erzeuge ein neues.'
                    : 'Empfohlen wird ein Wechsel nach einem Jahr. Erzeuge einen neuen Schlüssel.';
            } elseif ($left !== null && $left < 30) {
                $tone = 'amber';
                $headline = $base['soon_headline'];
                $sub = 'Fällig in '.$left.' '.($left === 1 ? 'Tag' : 'Tagen').' ('.$expires->format('d.m.Y').').';
            } else {
                $tone = 'green';
                $headline = 'Alles in Ordnung';
                $sub = $left === null
                    ? 'Es ist kein Ablaufdatum hinterlegt.'
                    : ($base['id'] === 'saml' ? 'Gültig bis ' : 'Wechsel empfohlen bis ').$expires->format('d.m.Y').' (noch '.$left.' Tage).';
            }
        }

        return $base + [
            'tone' => $tone,
            'headline' => $headline,
            'sub' => $sub,
            'active' => $active,
            'older' => $entries->reject(fn ($e) => $e['active'])->values(),
        ];
    }
}
