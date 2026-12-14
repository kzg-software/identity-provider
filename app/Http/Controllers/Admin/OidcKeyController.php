<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Oidc\OidcKeyService;
use App\Support\KeyRotation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Aktionen für OIDC-Schlüssel. Angezeigt werden sie auf der Seite „Schlüssel & Zertifikate“. */
class OidcKeyController extends Controller
{
    public function __construct(private readonly OidcKeyService $keys) {}

    public function updateAuto(Request $request): RedirectResponse
    {
        $on = $request->boolean('auto_rotate');
        KeyRotation::setEnabled('oidc', $on);

        AuditLog::record('admin.settings_updated', $request->user(), ['auto_rotate_oidc' => $on ? '1' : '0', 'changed' => ['auto_rotate_oidc']]);

        return back()->with('status', $on ? 'Der Schlüssel wird künftig automatisch erneuert.' : 'Die automatische Erneuerung ist aus. Der Schlüssel wird nur noch von Hand gewechselt.');
    }

    public function rotate(Request $request): RedirectResponse
    {
        try {
            $key = $this->keys->rotate();
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'Der Signaturschlüssel konnte nicht erzeugt werden. '
                .'Auf diesem Server fehlt vermutlich eine gültige OpenSSL-Konfiguration ('.$e->getMessage().').');
        }

        AuditLog::record('oidc.key_rotated', $request->user(), ['kid' => $key->kid]);

        return back()->with('status', 'Neuer Signaturschlüssel wurde erzeugt und aktiviert.');
    }
}
