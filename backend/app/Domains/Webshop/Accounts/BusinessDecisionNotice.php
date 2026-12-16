<?php

namespace App\Domains\Webshop\Accounts;

use App\Domains\Mail\MailAccount;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Tells a customer that an administrator approved or rejected the business account request. Without mail settings or a
 * valid address nothing is sent; a failure here never blocks the decision itself.
 */
final class BusinessDecisionNotice
{
    public function __construct(private readonly MailAccount $mail) {}

    public function send(?string $email, string $customerName, bool $approved): void
    {
        if ($this->mail->source() === 'none' || $email === null || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return;
        }
        try {
            Mail::to($email)->queue(new BusinessDecisionMail($customerName, $approved));
        } catch (Throwable $exception) {
            Log::warning('Webshop business decision mail not queued', ['error' => $exception::class]);
        }
    }
}
