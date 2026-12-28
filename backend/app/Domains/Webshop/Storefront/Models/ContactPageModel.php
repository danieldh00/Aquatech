<?php

namespace App\Domains\Webshop\Storefront\Models;

use App\Domains\Webshop\Contact\ContactSubjects;

/**
 * The view model of the contact page /contact/ (Melding: TAK-0183): a port of contactPageModel in
 * hub/backend/src/webshop/storefront-vue-contact-model.js. The contact tiles from Beheer, whether the form works, the
 * outcome of a send and the moment the form was opened (the start of the fill time the form handler checks).
 *
 * @phpstan-import-type Flags from ShopPageState
 * @phpstan-import-type Content from ShopPublicContent
 */
final class ContactPageModel
{
    /** The slug of the FAQ page the third tile points at. */
    private const string FAQ_SLUG = 'veelgestelde-vragen';

    /**
     * The model.
     *
     * @param  Content  $content  The published content.
     * @param  Flags  $shop  The shop flags of this visitor.
     * @param  list<array<string, mixed>>  $groups  The main categories of the catalogue.
     * @param  array{plannerOn: bool, version: string, today: string, formOn: bool, sent: bool, openedAt: int, values?: array<string, string>}  $input  The page inputs.
     * @return array<string, mixed>
     */
    public static function of(array $content, array $shop, array $groups, array $input): array
    {
        $contact = is_array($content['site']['contact'] ?? null) ? $content['site']['contact'] : [];
        $phone = is_string($contact['phone'] ?? null) ? $contact['phone'] : '';
        $email = is_string($contact['email'] ?? null) ? $contact['email'] : '';

        return [
            'layout' => ShopLayout::layout($content, $shop, $groups, $input['plannerOn'], $input['version'], $input['today']),
            'head' => [...ShopLayout::head($shop, ['title' => 'Contact – '.ShopLayout::SHOP_NAME, 'description' => 'Neem contact op met '.ShopLayout::SHOP_NAME.': bel, mail of stuur een bericht.', 'canonicalPath' => 'contact/', 'ogImage' => '', 'ogType' => 'website', 'jsonLd' => []], $input['version']), 'events' => ''],
            'canonical' => true,
            'root' => '../',
            'scripts' => ['subItems' => false, 'productCards' => false],
            'page' => [
                'kind' => 'contact',
                'phone' => $phone !== '' ? ['text' => $phone, 'link' => self::phoneLink($phone)] : null,
                'email' => $email,
                'faqSlug' => self::FAQ_SLUG,
                'formOn' => $input['formOn'],
                'sent' => $input['sent'],
                'error' => '',
                'values' => (object) ($input['values'] ?? []),
                'openedAt' => $input['openedAt'],
                'subjects' => array_map(static fn (string $key, string $label): array => ['key' => $key, 'label' => $label], array_keys(ContactSubjects::ALL), array_values(ContactSubjects::ALL)),
            ],
        ];
    }

    /** A tel: link of a phone number in international form (phoneLink in storefront-pages.js). */
    public static function phoneLink(string $phone): string
    {
        $digits = (string) preg_replace('/[^\d+]/', '', $phone);
        if (preg_match('/\d/', $digits) !== 1) {
            return '';
        }
        if (str_starts_with($digits, '00')) {
            return 'tel:+'.substr($digits, 2);
        }

        return 'tel:'.(str_starts_with($digits, '0') ? '+31'.substr($digits, 1) : $digits);
    }
}
