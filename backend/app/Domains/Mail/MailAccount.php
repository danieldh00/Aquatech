<?php

namespace App\Domains\Mail;

use App\Domains\Settings\Settings;

/**
 * Which Microsoft Graph app registration and sender mailbox the mail goes out with (ADR 0047): the settings of the
 * organisation when all four are filled in (Beheer > Instellingen, or `mail:import-oud`), else the server environment
 * (GRAPH_*, MAIL_FROM_ADDRESS). Read on every send, so a change in the settings applies without restarting the worker.
 */
final class MailAccount
{
    public function credentials(): MailCredentials
    {
        $fromSettings = self::fromSettings();
        if ($fromSettings->complete()) {
            return $fromSettings;
        }

        return new MailCredentials(
            config()->string('services.microsoft_graph.tenant_id'),
            config()->string('services.microsoft_graph.client_id'),
            config()->string('services.microsoft_graph.client_secret'),
            config()->string('mail.from.address'),
        );
    }

    /** Whether all four mail settings are filled in here (then the old app's are never taken over automatically). */
    public function hasOwnSettings(): bool
    {
        return self::fromSettings()->complete();
    }

    /** Where the active values come from, for the settings screen: `settings`, `environment` or `none`. */
    public function source(): string
    {
        if (self::fromSettings()->complete()) {
            return 'settings';
        }

        return $this->credentials()->complete() ? 'environment' : 'none';
    }

    private static function fromSettings(): MailCredentials
    {
        $settings = new Settings;

        return new MailCredentials(
            $settings->string('mailGraphTenantId'),
            $settings->string('mailGraphClientId'),
            $settings->string('mailGraphSecret'),
            $settings->string('mailSender'),
        );
    }
}
