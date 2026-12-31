<?php

namespace App\Domains\Inquiries;

use App\Domains\Klanten\PersonData\GuestDataSource;

/** Aanvragen of a guest without a customer card, found by e-mail address; the rules are those of InquiryPersonData. */
final class GuestInquiryData implements GuestDataSource
{
    public function __construct(private readonly InquiryPersonData $data) {}

    public function sheets(string $email): array
    {
        return $this->data->sheets($email);
    }

    public function blockers(string $email): array
    {
        return $this->data->blockers($email);
    }

    public function anonymize(string $email): array
    {
        return $this->data->anonymize($email);
    }
}
