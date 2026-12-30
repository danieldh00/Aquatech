<?php

namespace App\Domains\Mail\Http;

use App\Domains\Mail\MailAccount;
use App\Domains\Mail\MailerSwitch;
use App\Domains\Settings\Settings;
use App\Support\TestStand;
use Illuminate\Http\JsonResponse;

/**
 * Where the mail settings in use come from: `settings` (Beheer > Instellingen), `environment` (server) or `none`.
 * Never the values themselves; plus the outcome of the automatic take-over from the old app.
 */
final class ShowMailStatusController
{
    public function __invoke(MailAccount $account): JsonResponse
    {
        $import = (new Settings)->array('mailImport');

        return new JsonResponse([
            'source' => $account->source(),
            // The day the client secret ends (yyyy-mm-dd), null when unknown (Melding: TAK-0527).
            'secret_until' => $account->secretUntil()?->toDateString(),
            // Where mail really goes: `graph`, `test` (only what a person sends), `log` (nothing is sent) or `other` (another mailer, such as smtp).
            'delivery' => $this->delivery($account),
            // The automatic take-over from the old app at the first start, if it ran: when, and what it found.
            'import' => $import === [] ? null : [
                'at' => is_string($import['at'] ?? null) ? $import['at'] : null,
                'complete' => ($import['tenant'] ?? false) === true && ($import['client'] ?? false) === true && ($import['sender'] ?? false) === true,
                'secret' => is_string($import['secret'] ?? null) ? $import['secret'] : 'missing',
            ],
        ]);
    }

    /** `graph` when a send goes through Microsoft Graph, `test` when only mail sent with a button goes (TestStand), `log` when nothing goes, else `other`. */
    private function delivery(MailAccount $account): string
    {
        $mailer = config()->string('mail.default');
        if ($mailer === 'log') {
            if (MailerSwitch::usesGraph($account)) {
                return 'graph';
            }

            return TestStand::on() && $account->hasOwnSettings() ? 'test' : 'log';
        }

        return match ($mailer) {
            'graph' => 'graph',
            'array', 'null' => 'log',
            default => 'other',
        };
    }
}
