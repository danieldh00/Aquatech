<?php

namespace App\Domains\Adres;

/**
 * Checks an address text against the BAG. The server never trusts a street or city from the browser: an address is
 * only accepted when it is exactly what PDOK gives for its postcode and house number.
 */
final class AddressVerifier
{
    public function __construct(private readonly AddressLookup $lookup) {}

    /**
     * The address of a free text as the BAG writes it, or null when no reading of the text is an existing address.
     *
     * @throws AddressUnavailable
     */
    public function canonical(string $text): ?Address
    {
        $wanted = AddressText::comparable($text);
        if ($wanted === '') {
            return null;
        }
        $candidates = AddressText::candidates($text);
        $found = $this->lookup->findMany($candidates);
        foreach ($found as $address) {
            if ($address !== null && AddressText::comparable($address->text()) === $wanted) {
                return $address;
            }
        }

        return null;
    }

    /**
     * The same for many texts at once (a file import): all questions to PDOK are asked together. Keys of the answer
     * are the keys of the input.
     *
     * @param  array<int|string, string>  $texts
     * @return array<int|string, Address|null>
     *
     * @throws AddressUnavailable
     */
    public function canonicalMany(array $texts): array
    {
        $questions = [];
        $owners = [];
        foreach ($texts as $key => $text) {
            foreach (AddressText::candidates($text) as $candidate) {
                $questions[] = $candidate;
                $owners[] = $key;
            }
        }
        $found = $this->lookup->findMany($questions);

        $result = array_fill_keys(array_keys($texts), null);
        foreach ($found as $index => $address) {
            $key = $owners[$index];
            if ($result[$key] === null && $address !== null && AddressText::comparable($address->text()) === AddressText::comparable($texts[$key])) {
                $result[$key] = $address;
            }
        }

        return $result;
    }

    /**
     * Whether the text is exactly the BAG's own text of an existing address. An address that does not exist, or that
     * is not written as the BAG writes it, is not accepted.
     *
     * @throws AddressUnavailable
     */
    public function isExact(string $text): bool
    {
        $address = $this->canonical($text);

        return $address !== null && $address->text() === str_replace("\r", '', $text);
    }
}
