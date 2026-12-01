<?php

namespace App\Support;

use App\Models\User;
use App\Services\UpdateChecker;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Entscheidet, ob einem Administrator beim Anmelden ein Hinweis auf eine
 * neue Version gezeigt wird, und liefert dessen Inhalt.
 *
 * Zwei Fälle, jeder wird pro Administrator nur einmal gezeigt:
 *  - installed: Das System wurde aktualisiert. Zeigt, was in der jetzt installierten Version neu ist.
 *  - available: Es gibt eine neuere Version. Zeigt, was sie bringt, und verweist auf die Anleitung.
 */
class WhatsNew
{
    /**
     * @return array{kind: string, version: string}|null
     */
    public static function noticeFor(?User $user): ?array
    {
        if (! $user || ! $user->is_admin || ! $user->is_active || ! Version::isRelease()) {
            return null;
        }

        $current = Version::current();
        $seen = $user->whatsnew_version;

        // Erster Aufruf: nichts anzeigen, nur den Stand merken (sonst bekäme jeder neue Administrator sofort ein Fenster).
        if ($seen === null) {
            $user->forceFill(['whatsnew_version' => $current])->saveQuietly();
            $seen = $current;
        }

        if ($seen !== $current) {
            if (Version::isNewer($current, $seen)) {
                return ['kind' => 'installed', 'version' => $current];
            }

            // Eine ältere Version (zum Beispiel nach einer Wiederherstellung): kein Grund für ein Fenster.
            $user->forceFill(['whatsnew_version' => $current])->saveQuietly();
        }

        $status = UpdateChecker::status();

        if ($status['update_available'] && $status['latest'] !== $user->update_notice_version) {
            return ['kind' => 'available', 'version' => (string) $status['latest']];
        }

        return null;
    }

    /**
     * Titel, Datum, Link und Changelog (als bereinigtes HTML) zu einem Hinweis.
     *
     * @param  array{kind: string, version: string}  $notice
     * @return array<string, mixed>
     */
    public static function content(array $notice): array
    {
        $installed = $notice['kind'] === 'installed';
        $release = $installed
            ? UpdateChecker::releaseFor($notice['version'])
            : (UpdateChecker::status()['release'] ?? null);

        $html = ! empty($release['body'])
            ? Str::markdown($release['body'], ['html_input' => 'strip', 'allow_unsafe_links' => false])
            : null;

        return [
            'kind' => $notice['kind'],
            'version' => $notice['version'],
            'title' => $installed ? 'Neu in '.$notice['version'] : 'Version '.$notice['version'].' ist verfügbar',
            'lead' => $installed
                ? 'Das System wurde aktualisiert. Das hat sich geändert:'
                : 'Es gibt eine neuere Version als die installierte ('.Version::current().'). Das bringt sie:',
            'published_at' => ! empty($release['published_at']) ? Carbon::parse($release['published_at'])->format('d.m.Y') : null,
            'url' => $release['url'] ?? UpdateChecker::releaseUrl($notice['version']),
            'html' => $html,
        ];
    }

    /** Merkt, dass der Administrator den Hinweis gesehen hat. */
    public static function dismiss(User $user, string $kind): void
    {
        if ($kind === 'available') {
            $latest = UpdateChecker::status()['latest'];
            if ($latest) {
                $user->forceFill(['update_notice_version' => $latest])->saveQuietly();
            }

            return;
        }

        $user->forceFill(['whatsnew_version' => Version::current()])->saveQuietly();
    }
}
