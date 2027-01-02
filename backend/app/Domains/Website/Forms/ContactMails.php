<?php

namespace App\Domains\Website\Forms;

use App\Domains\Inquiries\Inquiry;
use App\Domains\Mail\MailAccount;
use App\Domains\Website\Settings\WebsiteSettings;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The mails about a form of the website: all of it to the company, and a confirmation to the visitor. Without mail or recipients
 * the aanvraag still is in the Hub.
 */
final readonly class ContactMails
{
    /** Confirmations in an hour: they go to an address that anyone can fill in. */
    private const int MAX_CONFIRMATIONS = 60;

    public function __construct(private WebsiteSettings $settings, private MailAccount $account) {}

    public function queue(Inquiry $inquiry): void
    {
        if ($this->account->source() === 'none') {
            return;
        }
        $recipients = array_values(array_filter($this->settings->recipients(), static fn (string $address): bool => filter_var($address, FILTER_VALIDATE_EMAIL) !== false));
        if ($recipients !== []) {
            Mail::to($recipients)->queue(new ContactMail($inquiry->id, $this->settings->get(WebsiteSettings::SUBJECT)));
        }
        $text = $this->settings->get(WebsiteSettings::COPY_TEXT);
        if ($this->settings->get(WebsiteSettings::SEND_COPY) === '1' && $text !== ''
            && RateLimiter::attempt('website-contact-confirmation', self::MAX_CONFIRMATIONS, static fn (): bool => true, 3600)) {
            Mail::to($inquiry->email)->queue(new ConfirmationMail($this->settings->get(WebsiteSettings::COPY_SUBJECT), $text, $recipients[0] ?? null));
        }
    }
}
