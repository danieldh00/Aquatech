<?php

namespace App\Domains\Settings;

/**
 * The company details printed on documents (setting `quoteProfile`, as in the old app): name, address, contact,
 * KvK and VAT number. Without a stored profile the documents carry the default name and website of the old application.
 */
final class CompanyProfile
{
    public const string DEFAULT_NAME = 'AquaTech Service';

    /** The website of a profile that never saved one, as the old application printed it. */
    public const string DEFAULT_WEBSITE = 'aquatechservice.nl';

    public function __construct(private readonly Settings $settings) {}

    /**
     * @return array{name: string, address: string, phone: string, email: string, website: string, kvk: string, vat_number: string}
     */
    public function get(): array
    {
        $stored = $this->settings->array('quoteProfile');
        $field = static fn (string $key): string => is_string($stored[$key] ?? null) ? trim($stored[$key]) : '';

        return [
            'name' => $field('companyName') !== '' ? $field('companyName') : self::DEFAULT_NAME,
            'address' => $field('address'),
            'phone' => $field('phone'),
            'email' => $field('email'),
            'website' => $field('website') !== '' ? $field('website') : self::DEFAULT_WEBSITE,
            'kvk' => $field('kvk'),
            'vat_number' => $field('vatNumber'),
        ];
    }
}
