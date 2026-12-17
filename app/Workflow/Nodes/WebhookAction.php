<?php

namespace App\Workflow\Nodes;

use App\Models\AuditLog;
use App\Workflow\WorkflowContext;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Schickt das Ereignis als JSON an eine URL. Rein ausgehend: die Antwort hat
 * keinen Einfluss auf den Ablauf. Mit Geheimnis wird der Body per HMAC-SHA256
 * signiert (Header X-Signature: sha256=…).
 */
class WebhookAction extends ActionNode
{
    public function key(): string
    {
        return 'action.webhook';
    }

    public function label(): string
    {
        return 'Webhook senden';
    }

    public function description(): string
    {
        return 'Sendet das Ereignis als JSON per POST an eine URL, z. B. an ein Ticketsystem oder einen Chat.';
    }

    public function fields(): array
    {
        return [
            ['key' => 'url', 'label' => 'URL', 'type' => 'text', 'default' => '', 'required' => true],
            ['key' => 'secret', 'label' => 'Geheimnis für die Signatur', 'type' => 'text', 'default' => '', 'help' => 'Optional. Der Empfänger kann den Header X-Signature damit prüfen.'],
        ];
    }

    public function validate(array $config): array
    {
        $errors = parent::validate($config);
        $url = (string) ($config['url'] ?? '');

        if ($url !== '' && (! filter_var($url, FILTER_VALIDATE_URL) || ! in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true))) {
            $errors[] = 'Die URL muss mit http:// oder https:// beginnen.';
        }

        return $errors;
    }

    protected function perform(array $config, WorkflowContext $context): void
    {
        $user = $context->user();
        $application = $context->application();

        $body = json_encode([
            'event' => $context->data['event'] ?? null,
            'occurred_at' => $context->data['occurred_at'] ?? now()->toIso8601String(),
            'user' => $user ? ['id' => $user->id, 'username' => $user->username, 'name' => $user->name, 'email' => $user->email] : null,
            'application' => $application ? ['id' => $application->id, 'name' => $application->name] : null,
            'ip' => $context->data['ip'] ?? null,
            'metadata' => $context->data['metadata'] ?? [],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $headers = ['Content-Type' => 'application/json'];

        if (filled($config['secret'])) {
            $headers['X-Signature'] = 'sha256='.hash_hmac('sha256', $body, (string) $config['secret']);
        }

        try {
            if ($this->targetsForbiddenAddress((string) $config['url'])) {
                throw new \RuntimeException('Zieladresse nicht erlaubt (Link-Local/Metadatendienst).');
            }

            // Keine Weiterleitungen: sonst ließe sich die Prüfung über einen Redirect umgehen.
            $response = Http::withHeaders($headers)->withoutRedirecting()->timeout(5)->withBody($body, 'application/json')->post($config['url']);

            if ($response->failed()) {
                throw new \RuntimeException('HTTP '.$response->status());
            }

            $this->audit($context, ['url' => $config['url']]);
        } catch (Throwable $e) {
            AuditLog::record('workflow.webhook_failed', $user, ['url' => $config['url'], 'error' => $e->getMessage()], $application);
        }
    }

    /**
     * Schützt vor Zugriffen auf Cloud-Metadatendienste (z. B. 169.254.169.254)
     * und Link-Local-Adressen. Interne Ziele im LAN bleiben bewusst erlaubt.
     */
    private function targetsForbiddenAddress(string $url): bool
    {
        $host = trim((string) parse_url($url, PHP_URL_HOST), '[]');

        if ($host === '') {
            return true;
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $ips = [$host];
        } else {
            $ips = array_merge(
                array_column(@dns_get_record($host, DNS_A) ?: [], 'ip'),
                array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6'),
            );
        }

        foreach ($ips as $ip) {
            $ip = strtolower((string) $ip);

            if (str_starts_with($ip, '::ffff:')) {
                $ip = substr($ip, 7); // IPv4-mapped IPv6
            }

            if (str_starts_with($ip, '169.254.') || $ip === '0.0.0.0'
                || $ip === '::' || preg_match('/^fe[89ab][0-9a-f]:/', $ip)) {
                return true;
            }
        }

        return false;
    }
}
