<?php

namespace App\Domains\Adres;

/**
 * A Dutch address as the BAG (via PDOK) knows it. The text form has two lines, the same everywhere in the app:
 * street and number on the first line, postcode and city on the second.
 */
final readonly class Address
{
    public function __construct(
        public string $street,
        public string $houseNumber,
        public string $suffix,
        public string $postcode,
        public string $city,
    ) {}

    /** "Kerkstraat 12A\n1234 AB Plaats". */
    public function text(): string
    {
        return $this->street.' '.$this->houseNumber.$this->suffix."\n".$this->postcode.' '.$this->city;
    }

    /**
     * @return array{street: string, house_number: string, suffix: string, postcode: string, city: string, text: string}
     */
    public function toArray(): array
    {
        return [
            'street' => $this->street,
            'house_number' => $this->houseNumber,
            'suffix' => $this->suffix,
            'postcode' => $this->postcode,
            'city' => $this->city,
            'text' => $this->text(),
        ];
    }
}
