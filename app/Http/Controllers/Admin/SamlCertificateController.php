<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Saml\SamlCertificateService;
use App\Support\KeyRotation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Aktionen für SAML-Zertifikate. Angezeigt werden sie auf der Seite „Schlüssel & Zertifikate“. */
class SamlCertificateController extends Controller
{
    public function __construct(private readonly SamlCertificateService $certificates) {}

    public function updateAuto(Request $request): RedirectResponse
    {
        $on = $request->boolean('auto_rotate');
        KeyRotation::setEnabled('saml', $on);

        AuditLog::record('admin.settings_updated', $request->user(), ['auto_rotate_saml' => $on ? '1' : '0', 'changed' => ['auto_rotate_saml']]);

        return back()->with('status', $on ? 'Das Zertifikat wird künftig automatisch erneuert.' : 'Die automatische Erneuerung ist aus. Das Zertifikat wird nur noch von Hand gewechselt.');
    }

    public function rotate(Request $request): RedirectResponse
    {
        try {
            $cert = $this->certificates->rotate();
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'Das Signaturzertifikat konnte nicht erzeugt werden. '
                .'Auf diesem Server fehlt vermutlich eine gültige OpenSSL-Konfiguration ('.$e->getMessage().').');
        }

        AuditLog::record('saml.certificate_rotated', $request->user(), ['fingerprint' => $cert->fingerprint]);

        return back()->with('status', 'Neues SAML-Signaturzertifikat wurde erzeugt und aktiviert.');
    }
}
