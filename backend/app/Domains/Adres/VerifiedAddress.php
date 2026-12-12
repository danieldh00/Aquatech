<?php

namespace App\Domains\Adres;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validation rule: an address must be exactly the address the BAG gives for its postcode and house number. Skipped
 * when the address is empty, unchanged since it was stored (an older address stays valid), or when the caller says a
 * foreign address is fine (a business customer with a valid foreign VAT number); an address with a Dutch postcode is
 * always checked.
 */
final class VerifiedAddress implements ValidationRule
{
    /**
     * @param  string|null  $stored  the address as it is stored now
     * @param  Closure():bool|null  $foreignAllowed  asked only when the address has no Dutch postcode
     */
    public function __construct(
        private readonly AddressVerifier $verifier,
        private readonly ?string $stored = null,
        private readonly ?Closure $foreignAllowed = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || trim($value) === '') {
            return;
        }
        $text = str_replace("\r", '', $value);
        if ($this->stored !== null && AddressText::comparable($this->stored) === AddressText::comparable($text)) {
            return;
        }
        if (AddressText::candidates($text) === [] && $this->foreignAllowed !== null && ($this->foreignAllowed)()) {
            return;
        }

        try {
            if ($this->verifier->isExact($text)) {
                return;
            }
        } catch (AddressUnavailable) {
            $fail(__('adres.unavailable'));

            return;
        }
        $fail(__('adres.not_found'));
    }
}
