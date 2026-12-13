<?php

namespace App\Domains\Webshop\Accounts;

use App\Domains\Mail\MailAccount;
use App\Domains\Settings\CompanyProfile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Tells the company that a customer asked for a business account (as the old shop mailed it), so the request is seen
 * without opening the customer list. Without mail settings or a company address nothing is sent; a failure here never
 * blocks the registration or the request.
 */
final class BusinessRequestNotice
{
    public function __construct(private readonly CompanyProfile $company, private readonly MailAccount $mail) {}

    public function send(string $companyName, string $customerName, string $customerEmail, ?string $kvkNumber, ?string $vatNumber): void
    {
        $to = $this->company->get()['email'];
        if ($this->mail->source() === 'none' || filter_var($to, FILTER_VALIDATE_EMAIL) === false || filter_var($customerEmail, FILTER_VALIDATE_EMAIL) === false) {
            return;
        }
        try {
            Mail::to($to)->queue(new BusinessRequestMail($companyName, $customerName, $customerEmail, $kvkNumber, $vatNumber));
        } catch (Throwable $exception) {
            Log::warning('Webshop business request mail not queued', ['error' => $exception::class]);
        }
    }
}
