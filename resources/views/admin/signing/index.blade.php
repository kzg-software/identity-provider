@extends('layouts.admin')

@section('admin-content')
<x-page-header
    title="Schlüssel &amp; Zertifikate"
    description="Damit unterschreibt das System die Anmeldungen bei Anwendungen, und Anwendungen prüfen daran, dass sie echt sind. OpenID Connect nutzt Schlüssel, SAML nutzt Zertifikate. Beides erneuert sich von selbst." />

<div class="grid gap-6 xl:grid-cols-2">
    @include('admin.signing._panel', ['panel' => $panels['oidc']])
    @include('admin.signing._panel', ['panel' => $panels['saml']])
</div>

<details class="mt-6 rounded-lg border border-gray-200 bg-white px-5 py-3 text-sm text-gray-600">
    <summary class="cursor-pointer select-none font-medium text-gray-700">Wann wechseln, und was passiert dabei?</summary>
    <ul class="mt-3 list-disc space-y-1 pl-5">
        <li>Regelmäßig, etwa einmal im Jahr. Mit eingeschalteter Automatik macht das System das selbst, 30 Tage vor dem Ende.</li>
        <li>Sofort, wenn der Verdacht besteht, dass ein privater Schlüssel in falsche Hände geraten ist.</li>
        <li>Bei OpenID Connect ist ein Wechsel unkritisch: Angemeldete Benutzer bleiben angemeldet, und Anwendungen laden den neuen Schlüssel selbst.</li>
        <li>Bei SAML übernehmen Anwendungen das neue Zertifikat selbst, wenn sie die Metadaten-Adresse abrufen. Wo es von Hand eingetragen wurde, muss es danach ausgetauscht werden. Dort am besten die Automatik ausschalten und vor dem Ablauf selbst wechseln.</li>
    </ul>
</details>
@endsection
