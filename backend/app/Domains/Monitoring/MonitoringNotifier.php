<?php

namespace App\Domains\Monitoring;

use App\Domains\Mail\MailAccount;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends the notices of the monitoring (ADR 0116), as in hub/backend/src/platform/monitoring-notify.js: a mail to the
 * recipients, a JSON POST to the webhook and the heartbeat (a GET, `/fail` appended for a failure). Webhook and
 * heartbeat only go to a host on the allowlist (MonitoringHosts), never follow a redirect and stop after 10 seconds.
 * Nothing here throws: every call returns `ok`, `message` and `skipped` (nothing to send).
 *
 * @phpstan-type Outcome array{ok: bool, message: string, skipped: bool}
 * @phpstan-type Notice array{subject: string, text: string, payload: array<string, string|bool>}
 */
final class MonitoringNotifier
{
    private const int TIMEOUT_SECONDS = 10;

    private const array LABELS = [
        'open' => 'Storing',
        'herinnering' => 'Herinnering: nog steeds een storing',
        'opgelost' => 'Opgelost',
        'test' => 'Testmelding',
    ];

    public function __construct(private readonly MailAccount $mail) {}

    /**
     * Subject and text of the mail and the JSON for the webhook. Title and message are redacted.
     *
     * @return Notice
     */
    public static function compose(string $kind, string $title, string $message, string $severity, string $checkKey, string $link, string $at): array
    {
        $cleanTitle = MonitoringText::line($title !== '' ? $title : ($checkKey !== '' ? $checkKey : 'Bewaking'), 200);
        $cleanMessage = MonitoringText::redact($message, 500);
        $label = self::LABELS[$kind] ?? self::LABELS['open'];
        $severityText = match ($severity) {
            'fout' => 'Fout',
            'waarschuwing' => 'Waarschuwing',
            default => '',
        };
        $lines = [$kind === 'test' ? 'Dit is een testmelding van de bewaking. Er is niets aan de hand.' : "{$label}: {$cleanTitle}", ''];
        if ($cleanMessage !== '') {
            array_push($lines, $cleanMessage, '');
        }
        if ($severityText !== '') {
            $lines[] = "Ernst: {$severityText}";
        }
        $lines[] = "Tijdstip: {$at}";
        if ($link !== '') {
            array_push($lines, '', "Bekijk de bewaking: {$link}");
        }
        if ($kind !== 'test') {
            array_push($lines, '', 'Deze melding komt van Beheer > Systeem > Bewaking. Daar stel je de ontvangers en herinneringen in.');
        }
        $payload = [
            'titel' => $cleanTitle, 'bericht' => $cleanMessage, 'ernst' => $severity, 'status' => $kind, 'controle' => $checkKey,
            'tijdstip' => $at, 'link' => $link,
            // For chat services that only read a text field (Slack, Mattermost).
            'text' => "{$label}: {$cleanTitle}".($cleanMessage !== '' ? " - {$cleanMessage}" : ''),
        ];
        if ($kind === 'test') {
            $payload['test'] = true;
        }

        return ['subject' => "[AquaTech Hub] {$label}: {$cleanTitle}", 'text' => implode("\n", $lines), 'payload' => $payload];
    }

    /**
     * Mails the notice to the recipients, directly (not via the queue).
     *
     * @param  list<string>  $recipients
     * @param  Notice  $notice
     * @return Outcome
     */
    public function mail(array $recipients, array $notice): array
    {
        if ($recipients === []) {
            return ['ok' => false, 'message' => 'Geen ontvangers ingesteld.', 'skipped' => true];
        }
        if (! $this->mail->credentials()->complete()) {
            return ['ok' => false, 'message' => 'Er is geen mail ingesteld.', 'skipped' => true];
        }
        try {
            Mail::to($recipients)->send(new MonitoringMail($notice['subject'], $notice['text']));
        } catch (Throwable $error) {
            return ['ok' => false, 'message' => MonitoringText::redact('De mail is niet verstuurd: '.$error->getMessage(), 300), 'skipped' => false];
        }
        $count = count($recipients);

        return ['ok' => true, 'message' => "Verstuurd naar {$count} ".($count === 1 ? 'ontvanger' : 'ontvangers').'.', 'skipped' => false];
    }

    /**
     * @param  array<string, string|bool>  $payload
     * @return Outcome
     */
    public function webhook(string $url, array $payload): array
    {
        $clean = MonitoringHosts::clean($url, MonitoringHosts::WEBHOOK);
        if ($clean === '') {
            return ['ok' => false, 'message' => 'Geen webhook ingesteld.', 'skipped' => true];
        }

        return $this->request('POST', $clean, $payload);
    }

    /**
     * @return Outcome
     */
    public function ping(string $url, bool $fail = false): array
    {
        $clean = MonitoringHosts::clean($url, MonitoringHosts::HEARTBEAT);
        if ($clean === '') {
            return ['ok' => false, 'message' => 'Geen heartbeat-adres ingesteld.', 'skipped' => true];
        }
        if ($fail) {
            $parts = (array) parse_url($clean);
            $path = rtrim(is_string($parts['path'] ?? null) ? $parts['path'] : '', '/').'/fail';
            $host = is_string($parts['host'] ?? null) ? $parts['host'] : '';
            $clean = 'https://'.$host.$path.(isset($parts['query']) ? '?'.$parts['query'] : '');
        }

        return $this->request('GET', $clean, null);
    }

    /**
     * @param  array<string, string|bool>|null  $payload
     * @return Outcome
     */
    private function request(string $method, string $url, ?array $payload): array
    {
        try {
            $client = Http::timeout(self::TIMEOUT_SECONDS)->withoutRedirecting()->withUserAgent('AquaTech-Hub-Bewaking');
            $response = $method === 'POST' ? $client->asJson()->post($url, $payload ?? []) : $client->get($url);
        } catch (ConnectionException) {
            return ['ok' => false, 'message' => 'Niet bereikbaar of geen antwoord binnen de tijd.', 'skipped' => false];
        } catch (Throwable) {
            return ['ok' => false, 'message' => 'Versturen mislukt.', 'skipped' => false];
        }
        if (! $response->successful()) {
            return ['ok' => false, 'message' => 'Het adres gaf status '.$response->status().'.', 'skipped' => false];
        }

        return ['ok' => true, 'message' => 'Verstuurd.', 'skipped' => false];
    }
}
