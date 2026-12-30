<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Adres\AddressText;
use App\Domains\Adres\AddressVerifier;
use App\Domains\Adres\VerifiedAddress;
use App\Domains\Invoices\Http\InvoiceRequest;
use App\Domains\Klanten\Customer;
use App\Domains\Klanten\VatChecker;
use App\Domains\Klanten\VatCheckResult;
use App\Domains\Klanten\VatNumber;
use App\Domains\Planner\PlanStore;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteText;
use App\Domains\Stock\PhaseOutLimit;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Saving a quote (new or changed): the content rules of QuoteRequest plus the address check. The server never trusts
 * an address from the browser: customer and delivery address must be exactly what the BAG gives for the postcode and
 * house number. Not checked: an address that did not change since it was stored, or the address of the chosen customer
 * as it is on the customer card. A foreign address is accepted when the customer's foreign VAT number is valid at VIES
 * (the same rule as on the customer card), with at most 20 VIES questions a minute per user. The preview and margin calls do not save and skip this check.
 */
final class SaveQuoteRequest extends QuoteRequest
{
    private const int VIES_PER_MINUTE = 20;

    /** The VIES answer of this request, so customer and delivery address cost one question together. */
    private ?bool $foreignVatAnswer = null;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        $quote = $this->route('quote');
        $quote = $quote instanceof Quote ? $quote : null;
        $customerAddress = null;
        $customerId = $this->input('customer_id');
        if (is_string($customerId) && preg_match('/^[0-9a-f-]{36}$/i', $customerId) === 1) {
            $customerAddress = Customer::query()->whereKey($customerId)->value('address');
        }
        $stored = [
            'customer.address' => [$quote?->customer['address'] ?? null, is_string($customerAddress) ? $customerAddress : null],
            'delivery_address' => [$quote?->delivery_address, null],
        ];
        foreach ($stored as $field => [$own, $fromCustomer]) {
            $rules[$field][] = $this->verified($own, $fromCustomer);
        }
        $rules['plan_id'][] = $this->visiblePlan($quote?->plan_id);
        // The version of the quote the screen loaded (QuoteBook::draftVersion).
        $rules['draft_version'] = ['nullable', 'string', 'max:64'];

        return $rules;
    }

    /**
     * Of an article that is phased out nobody can quote more than there is (Melding: TAK-0589).
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }
                $short = array_first(app(PhaseOutLimit::class)->shortOnLines($this->articleLines()));
                if ($short !== null) {
                    $validator->errors()->add('lines', PhaseOutLimit::message($short));
                }
            },
        ];
    }

    /**
     * Every article on the quote with its quantity: the lines that count and the parts behind a post.
     *
     * @return list<array{article_id: string|null, code: string|null, quantity_hundredths: int}>
     */
    private function articleLines(): array
    {
        $rows = [];
        foreach ($this->array('lines') as $line) {
            if (! is_array($line) || (($line['optional'] ?? false) && ! ($line['selected'] ?? false))) {
                continue;
            }
            $post = is_array($line['post'] ?? null) ? $line['post'] : [];
            foreach ([$line, ...self::parts($post['parts'] ?? null)] as $row) {
                $rows[] = [
                    'article_id' => self::text($row['article_id'] ?? null), 'code' => self::text($row['code'] ?? null),
                    'quantity_hundredths' => InvoiceRequest::hundredths((string) self::text($row['quantity'] ?? '0')),
                ];
            }
        }

        return $rows;
    }

    public function version(): ?string
    {
        return self::text($this->validated('draft_version'));
    }

    /**
     * A newly chosen plan must be one the user may see: the customer gets its drawing after acceptance (ADR 0172).
     */
    private function visiblePlan(?string $stored): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($stored): void {
            $user = $this->user();
            if (! is_string($value) || $value === $stored) {
                return;
            }
            if (! $user instanceof User || ! $user->hasRight('plannen.inzien') || app(PlanStore::class)->find($user, $value) === null) {
                $fail(QuoteText::get('plan_not_visible'));
            }
        };
    }

    /**
     * The BAG rule, with the addresses that stay valid as they are.
     *
     * @param  string|null  $own  the address as the quote has it now
     * @param  string|null  $fromCustomer  the address of the chosen customer card
     */
    private function verified(?string $own, ?string $fromCustomer): Closure
    {
        $bag = new VerifiedAddress(app(AddressVerifier::class), $own, fn (): bool => $this->foreignVatAllowsAddress());

        return static function (string $attribute, mixed $value, Closure $fail) use ($bag, $fromCustomer): void {
            if (is_string($value) && $fromCustomer !== null && AddressText::comparable($fromCustomer) === AddressText::comparable(str_replace("\r", '', $value))) {
                return;
            }
            $bag->validate($attribute, $value, $fail);
        };
    }

    /**
     * Whether the customer has a valid foreign VAT number at VIES, so a foreign address is fine.
     */
    private function foreignVatAllowsAddress(): bool
    {
        return $this->foreignVatAnswer ??= $this->askVies();
    }

    /**
     * The VIES question itself, limited per user.
     */
    private function askVies(): bool
    {
        $customer = $this->input('customer');
        $number = is_array($customer) && is_string($customer['vat_number'] ?? null) ? VatNumber::normalize($customer['vat_number']) : '';
        if ($number === '' || str_starts_with($number, 'NL') || ! VatNumber::isValid($number)) {
            return false;
        }

        // A VIES question costs a call to an outside service: at most 20 a minute per user; over that the address stays under the BAG rule.
        $user = $this->user();
        $key = 'quote-vies:'.($user instanceof User ? $user->id : (string) $this->ip());
        if (RateLimiter::tooManyAttempts($key, self::VIES_PER_MINUTE)) {
            return false;
        }
        RateLimiter::hit($key, 60);

        return app(VatChecker::class)->check($number)->status === VatCheckResult::VALID;
    }
}
