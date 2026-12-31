<?php

namespace App\Domains\Webshop\Storefront\Models;

use DateTimeImmutable;
use DateTimeZone;

/**
 * The view models of the shop's account pages (Melding: TAK-0183): a port of storefront-vue-account-model.js in
 * hub/backend/src/webshop. Log in, register, forgotten password, new password, confirm e-mail address, Mijn account,
 * Mijn bestellingen, the project lists, the quotes and the quote request form. These pages never have a canonical
 * address (noindex) and are personal. The inputs have the shapes the old storefront gave these functions (the viewer of
 * api-shop-accounts.js, order summaries of api-web-orders.js, the API's project lists and quotes).
 *
 * @phpstan-import-type Input from CmsPageModel
 */
final class AccountPageModel
{
    /** The notices of the project list pages by code (NOTICES in storefront-project-list-pages.js). */
    public const array LIST_NOTICES = [
        'opgeslagen' => ['form-info', 'Je projectlijst is opgeslagen.'],
        'verwijderd' => ['form-info', 'De projectlijst is verwijderd.'],
        'limiet' => ['form-error', 'Je hebt het maximum aantal projectlijsten bereikt. Verwijder eerst een lijst.'],
        'ongeldig' => ['form-error', 'Geef de lijst een naam (maximaal 120 tekens).'],
        'leeg' => ['form-error', 'Je winkelwagen is leeg.'],
        'fout' => ['form-error', 'Dat is niet gelukt. Probeer het later opnieuw.'],
        'toegevoegd' => ['form-info', 'De artikelen staan in je winkelwagen. Controleer de aantallen en prijzen.'],
    ];

    /** The notices of the quote pages by code (NOTICES in storefront-shop-quote-pages.js). */
    public const array QUOTE_NOTICES = [
        'akkoord' => ['form-info', 'Bedankt, je akkoord is vastgelegd. We maken je bestelling klaar tegen de prijzen van de offerte; je krijgt een bevestiging per e-mail.'],
        'changed' => ['form-error', 'De offerte is gewijzigd terwijl je hem bekeek. Controleer hem opnieuw en geef daarna je akkoord.'],
        'expired' => ['form-error', 'Deze offerte is niet meer geldig. Neem contact met ons op voor een nieuwe offerte.'],
        'answered' => ['form-error', 'Deze offerte is al beantwoord.'],
        'invalid' => ['form-error', 'Vink aan dat je akkoord gaat en controleer het afleveradres en de notitie.'],
        'fout' => ['form-error', 'Dat is niet gelukt. Probeer het later opnieuw.'],
    ];

    /** The quote status as the customer reads it (STATUS_LABELS in storefront-shop-quote-pages.js). */
    public const array QUOTE_STATUS_LABELS = ['aangevraagd' => 'Aangevraagd', 'ontvangen' => 'Ontvangen', 'geaccepteerd' => 'Geaccepteerd', 'verlopen' => 'Verlopen', 'afgewezen' => 'Afgewezen'];

    /** The errors of the quote request form by code (QUOTE_FORM_ERRORS in storefront-project-list-pages.js). */
    public const array QUOTE_FORM_ERRORS = [
        'ongeldig' => 'Controleer de ingevulde gegevens. De gewenste leverdatum mag niet in het verleden liggen.',
        'lijst' => 'Die projectlijst bestaat niet (meer). Kies een andere lijst of kies Geen.',
        'niet' => 'Een offerte aanvragen kan niet bij deze winkelwagen. Controleer of alles te bestellen is en of het bedrag hoog genoeg is.',
        'limiet' => 'Je hebt vandaag al veel offertes aangevraagd. Probeer het morgen opnieuw of neem contact met ons op.',
        'fout' => 'Je offerteaanvraag is niet gelukt. Probeer het later opnieuw of neem contact met ons op.',
    ];

    /** The order status as the customer reads it (STATUSES in web-orders.js). */
    public const array ORDER_STATUS_LABELS = ['nieuw' => 'Nieuw', 'werkorder' => 'In uitvoering', 'verzonden' => 'Verzonden', 'afgerond' => 'Afgerond', 'geannuleerd' => 'Geannuleerd'];

    /**
     * The common part of every account page model: layout, head (always noindex), root and the page's own script (baseOf).
     *
     * @param  Input  $input  The page inputs.
     * @return array<string, mixed>
     */
    public static function base(array $input, string $root, string $title, string $description, string $script = ''): array
    {
        $shop = $input['shop'];

        return [
            'layout' => ShopLayout::layout($input['content'], $shop, $input['groups'], $input['plannerOn'], $input['version'], $input['today']),
            'head' => [...ShopLayout::head($shop, ['title' => $title, 'description' => $description, 'canonicalPath' => null, 'ogImage' => '', 'ogType' => 'website', 'jsonLd' => []], $input['version']), 'events' => ''],
            'canonical' => false,
            'root' => $root,
            'scripts' => ['page' => $script],
        ];
    }

    /**
     * A page with one form in the account frame (formPageModel).
     *
     * @param  Input  $input  The page inputs.
     * @param  array<string, mixed>  $page  The page part.
     * @return array<string, mixed>
     */
    public static function form(array $input, string $title, string $heading, array $page, string $script = ''): array
    {
        $shop = ShopLayout::SHOP_NAME;

        return self::finished([...self::base($input, '../', "{$title} \u{2013} {$shop}", "{$heading} bij {$shop}.", $script), 'page' => ['heading' => $heading, ...$page]]);
    }

    /**
     * The login page (loginModel).
     *
     * @param  Input  $input  The page inputs.
     * @return array<string, mixed>
     */
    public static function login(array $input, string $next): array
    {
        return self::form($input, 'Inloggen', 'Inloggen', ['kind' => 'login', 'error' => '', 'login' => '', 'next' => $next]);
    }

    /**
     * The register page (registerModel).
     *
     * @param  Input  $input  The page inputs.
     * @param  string  $opened  Date.now() as text: the start of the fill time.
     * @return array<string, mixed>
     */
    public static function register(array $input, string $next, string $opened): array
    {
        return self::form($input, 'Registreren', 'Account maken', ['kind' => 'register', 'error' => '', 'displayName' => '', 'email' => '', 'next' => $next, 'business' => false, 'values' => ['companyName' => '', 'kvkNumber' => '', 'vatNumber' => ''], 'opened' => $opened]);
    }

    /**
     * The planner sign-up page (plannerModel, Melding: TAK-0179): a free account and straight on to the planner.
     *
     * @param  Input  $input  The page inputs.
     * @param  string  $opened  Date.now() as text: the start of the fill time.
     * @return array<string, mixed>
     */
    public static function planner(array $input, string $opened): array
    {
        return self::form($input, 'Planner', 'Naar de planner', ['kind' => 'planner', 'error' => '', 'displayName' => '', 'email' => '', 'opened' => $opened]);
    }

    /**
     * The forgotten password page (forgotModel).
     *
     * @param  Input  $input  The page inputs.
     * @return array<string, mixed>
     */
    public static function forgot(array $input, string $opened): array
    {
        return self::form($input, 'Wachtwoord vergeten', 'Wachtwoord vergeten', ['kind' => 'forgot', 'error' => '', 'email' => '', 'sent' => false, 'opened' => $opened]);
    }

    /**
     * The new password page (resetModel): without link fields the page loads account-link.js (token from #t=).
     *
     * @param  Input  $input  The page inputs.
     * @param  array<string, string>|null  $link  The fields of the link from the mail, or null.
     * @param  bool  $expired  The link no longer works: the page says so and offers a new one instead of the form.
     * @return array<string, mixed>
     */
    public static function reset(array $input, ?array $link, bool $expired = false): array
    {
        if ($expired) {
            return self::form($input, 'Nieuw wachtwoord', 'Nieuw wachtwoord kiezen', ['kind' => 'reset', 'error' => JsValue::string(__('webshop.reset_invalid')), 'done' => false, 'expired' => true, 'link' => null]);
        }

        return self::form($input, 'Nieuw wachtwoord', 'Nieuw wachtwoord kiezen', ['kind' => 'reset', 'error' => '', 'done' => false, 'expired' => false, 'link' => self::linkFields($link)], $link !== null ? '' : 'account-link.js');
    }

    /**
     * The confirm e-mail address page (verifyModel).
     *
     * @param  Input  $input  The page inputs.
     * @param  array<string, string>|null  $link  The fields of the link from the mail, or null.
     * @return array<string, mixed>
     */
    public static function verify(array $input, ?array $link): array
    {
        return self::form($input, 'E-mailadres bevestigen', 'E-mailadres bevestigen', ['kind' => 'verify', 'error' => '', 'done' => false, 'link' => self::linkFields($link)], $link !== null ? '' : 'account-link.js');
    }

    /**
     * Mijn account (accountModel).
     *
     * @param  Input  $input  The page inputs.
     * @param  array{displayName: string, username: string, email: string, emailVerified: bool, isCustomer: bool}  $viewer  The signed-in account.
     * @param  array{ordering: bool, projectLists: bool, shopQuotes: bool, profile: array<string, string>, requested: bool, verification: array{available: bool, sent: string}}  $options  What accountPage() shows.
     * @param  string  $opened  Date.now() as text, for the business request form.
     * @return array<string, mixed>
     */
    public static function account(array $input, array $viewer, array $options, string $opened): array
    {
        $shop = ShopLayout::SHOP_NAME;

        return self::finished([
            ...self::base($input, '../', "Mijn account \u{2013} {$shop}", "Je account bij {$shop}."),
            'page' => [
                'kind' => 'account',
                'displayName' => $viewer['displayName'], 'username' => $viewer['username'], 'email' => $viewer['email'],
                'verification' => self::verification($viewer, $options['verification']),
                'business' => self::business($viewer, $options['profile'], $options['requested'], $opened),
                'orders' => $options['ordering'], 'projectLists' => $options['projectLists'], 'shopQuotes' => $options['shopQuotes'], 'appLinks' => ! $viewer['isCustomer'],
            ],
        ]);
    }

    /**
     * Mijn bestellingen (ordersModel): one page of the order history and, on the first page, the open backorders.
     *
     * @param  Input  $input  The page inputs.
     * @param  array{items: list<array{id: string, number: string, createdAt: string|null, status: string, total: int|float}>, total: int}  $list  The orders of this page (summaries of the API).
     * @param  list<array{orderId: mixed, orderNumber: mixed, name: mixed, code: mixed, unit: string, backorder: int|float, expectedOn: string|null, leadText?: string}>  $backorders  The open backorder lines.
     * @return array<string, mixed>
     */
    public static function orders(array $input, array $list, int $page, int $pageSize, array $backorders): array
    {
        $shop = ShopLayout::SHOP_NAME;

        return self::finished([
            ...self::base($input, '../', "Mijn bestellingen \u{2013} {$shop}", "Je bestellingen bij {$shop}."),
            'page' => [
                'kind' => 'orders',
                'backorders' => $page === 1 ? array_map(static fn (array $row): array => [
                    'orderId' => JsValue::string($row['orderId']), 'orderNumber' => JsValue::string($row['orderNumber']), 'name' => JsValue::string($row['name']), 'code' => JsValue::string($row['code']),
                    'qty' => JsValue::string($row['backorder']).($row['unit'] !== '' ? ' '.$row['unit'] : ''),
                    'expected' => $row['expectedOn'] !== null && $row['expectedOn'] !== '' ? 'Verwacht '.self::date($row['expectedOn']) : (($row['leadText'] ?? '') ?: 'Levertijd volgt'),
                ], $backorders) : [],
                'rows' => array_map(static fn (array $order): array => [
                    'id' => $order['id'], 'number' => $order['number'], 'date' => self::date($order['createdAt']),
                    'status' => self::ORDER_STATUS_LABELS[$order['status']] ?? $order['status'], 'total' => ShopPrices::format($order['total']),
                ], $list['items']),
                'hasAny' => $list['total'] > 0,
                'page' => $page,
                'pages' => max(1, (int) ceil($list['total'] / $pageSize)),
            ],
        ]);
    }

    /**
     * Mijn account > Projectlijsten (projectListsModel).
     *
     * @param  Input  $input  The page inputs.
     * @param  array<mixed>  $result  The API outcome.
     * @param  string  $notice  The notice code from ?melding=.
     * @return array<string, mixed>
     */
    public static function projectLists(array $input, array $result, string $notice): array
    {
        $status = self::status($result, 'lists');
        $shop = ShopLayout::SHOP_NAME;

        return self::finished([
            ...self::base($input, '../../', "Projectlijsten \u{2013} {$shop}", "Je projectlijsten bij {$shop}."),
            'page' => [
                'kind' => 'project-lists', 'notice' => self::notice(self::LIST_NOTICES, $notice), 'status' => $status,
                'lists' => $status === 'list' ? array_map(static fn (array $list): array => [
                    'id' => JsValue::string($list['id'] ?? null), 'name' => JsValue::string($list['name'] ?? null), 'note' => self::orEmpty($list['note'] ?? null),
                    'lineCount' => JsValue::string($list['line_count'] ?? null), 'value' => ShopPrices::format(self::cents($list['value_excl_cents'] ?? null) / 100),
                ], self::items($result['lists'] ?? null)) : [],
            ],
        ]);
    }

    /**
     * One project list (projectListModel).
     *
     * @param  Input  $input  The page inputs.
     * @param  array<mixed>  $list  The list from the API.
     * @param  string  $notice  The notice code from ?melding=.
     * @return array<string, mixed>
     */
    public static function projectList(array $input, array $list, string $notice): array
    {
        $shop = ShopLayout::SHOP_NAME;
        $lines = self::items($list['lines'] ?? null);

        return self::finished([
            ...self::base($input, '../../../', JsValue::string($list['name'] ?? null)." \u{2013} {$shop}", "Je projectlijst bij {$shop}."),
            'page' => [
                'kind' => 'project-list', 'notice' => self::notice(self::LIST_NOTICES, $notice), 'name' => JsValue::string($list['name'] ?? null), 'note' => self::orEmpty($list['note'] ?? null),
                'lines' => array_map(static function (array $line): array {
                    $available = JsValue::truthy($line['available'] ?? null);

                    return [
                        'name' => JsValue::string($line['name'] ?? null), 'code' => JsValue::string($line['code'] ?? null), 'available' => $available, 'qty' => JsValue::string($line['qty'] ?? null),
                        'unit' => $available ? ShopPrices::format((array_key_exists('unit_excl_cents', $line) ? self::number($line['unit_excl_cents']) : NAN) / 100) : '',
                        'total' => $available ? ShopPrices::format((array_key_exists('line_excl_cents', $line) ? self::number($line['line_excl_cents']) : NAN) / 100) : '',
                    ];
                }, $lines),
                'total' => ShopPrices::format(self::cents($list['total_excl_cents'] ?? null) / 100),
            ],
        ]);
    }

    /**
     * Mijn account > Offertes (shopQuotesModel).
     *
     * @param  Input  $input  The page inputs.
     * @param  array<mixed>  $result  The API outcome.
     * @param  string  $notice  The notice code from ?melding=.
     * @return array<string, mixed>
     */
    public static function quotes(array $input, array $result, string $notice): array
    {
        $status = self::status($result, 'quotes');
        $shop = ShopLayout::SHOP_NAME;

        return self::finished([
            ...self::base($input, '../../', "Offertes \u{2013} {$shop}", "Je offertes bij {$shop}."),
            'page' => [
                'kind' => 'quotes', 'notice' => self::notice(self::QUOTE_NOTICES, $notice), 'status' => $status,
                'quotes' => $status === 'list' ? array_map(static fn (array $quote): array => [
                    'id' => JsValue::string($quote['id'] ?? null), 'number' => JsValue::string($quote['number'] ?? null), 'link' => ($quote['status'] ?? null) !== 'aangevraagd',
                    'title' => self::orEmpty($quote['title'] ?? null), 'status' => self::label($quote['status'] ?? null),
                    'validUntil' => self::dayOf($quote['valid_until'] ?? null), 'amount' => ShopPrices::format(self::cents($quote['excl_cents'] ?? null) / 100),
                ], self::items($result['quotes'] ?? null)) : [],
            ],
        ]);
    }

    /**
     * One quote (shopQuoteModel) with the lines and, while it is open, the form "Akkoord, bestellen".
     *
     * @param  Input  $input  The page inputs.
     * @param  array<mixed>  $quote  The quote from the API.
     * @param  string  $notice  The notice code from ?melding=.
     * @return array<string, mixed>
     */
    public static function quote(array $input, array $quote, string $notice): array
    {
        $shop = ShopLayout::SHOP_NAME;
        $lines = self::items($quote['lines'] ?? null);

        return self::finished([
            ...self::base($input, '../../../', 'Offerte '.JsValue::string($quote['number'] ?? null)." \u{2013} {$shop}", "Je offerte bij {$shop}."),
            'page' => [
                'kind' => 'quote', 'notice' => self::notice(self::QUOTE_NOTICES, $notice), 'number' => JsValue::string($quote['number'] ?? null), 'status' => self::label($quote['shop_status'] ?? null),
                'validUntil' => JsValue::truthy($quote['valid_until'] ?? null) ? self::dayOf($quote['valid_until']) : '', 'reference' => self::orEmpty($quote['reference'] ?? null), 'title' => self::orEmpty($quote['title'] ?? null),
                'deliveryAddress' => self::orEmpty($quote['delivery_address'] ?? null), 'workAddress' => ($quote['kind'] ?? null) === 'installatie', 'intro' => self::orEmpty($quote['intro'] ?? null),
                ...(is_array($quote['terms_file'] ?? null) ? ['termsFile' => true] : []),
                'lines' => array_map(static fn (array $line): array => [
                    'description' => JsValue::string($line['description'] ?? null), 'code' => self::orEmpty($line['code'] ?? null),
                    'quantity' => JsValue::string($line['quantity'] ?? null).' '.self::orEmpty($line['unit'] ?? null),
                    'unit' => self::centsText($line['unit_price_cents'] ?? null), 'amount' => self::centsText($line['amount_cents'] ?? null),
                    'contents' => array_map(static fn (array $row): string => implode(' ', array_filter([str_replace('.', ',', JsValue::string($row['quantity'] ?? null)), self::orEmpty($row['unit'] ?? null), self::orEmpty($row['name'] ?? null)], static fn (string $part): bool => $part !== '')), self::items($line['contents'] ?? null)),
                ], $lines),
                'excl' => ShopPrices::format(self::cents($quote['excl_cents'] ?? null) / 100), 'vat' => ShopPrices::format(self::cents($quote['vat_cents'] ?? null) / 100), 'total' => ShopPrices::format(self::cents($quote['total_cents'] ?? null) / 100),
                'canRespond' => JsValue::truthy($quote['can_respond'] ?? null), 'version' => self::orEmpty($quote['version'] ?? null),
            ],
        ]);
    }

    /**
     * The quote request form below the cart (quoteFormModel, /winkelwagen/offerte/).
     *
     * @param  Input  $input  The page inputs.
     * @param  array<mixed>  $lists  The customer's project lists.
     * @param  array<string, string>  $values  The filled-in values (project_list_id from ?lijst=).
     * @param  string  $error  The error code.
     * @return array<string, mixed>
     */
    public static function quoteForm(array $input, array $lists, array $values, string $error): array
    {
        $shop = ShopLayout::SHOP_NAME;
        $value = static fn (string $name): string => self::orEmpty($values[$name] ?? null);

        return self::finished([
            ...self::base($input, '../../', "Offerte aanvragen \u{2013} {$shop}", "Vraag een offerte aan bij {$shop}."),
            'page' => [
                'kind' => 'quote-form',
                'error' => self::QUOTE_FORM_ERRORS[$error] ?? '',
                'values' => ['name' => $value('name'), 'wishDate' => $value('wish_date'), 'address' => $value('address'), 'contactName' => $value('contact_name'), 'contactPhone' => $value('contact_phone'), 'ofaNumber' => $value('ofa_number'), 'remark' => $value('remark')],
                'lists' => array_map(static fn (array $list): array => ['id' => JsValue::string($list['id'] ?? null), 'name' => JsValue::string($list['name'] ?? null), 'selected' => array_key_exists('project_list_id', $values) && $values['project_list_id'] === ($list['id'] ?? null)], self::items($lists)),
            ],
        ]);
    }

    /**
     * The e-mail block of Mijn account (verificationOf).
     *
     * @param  array{email: string, emailVerified: bool}  $viewer
     * @param  array{available: bool, sent: string}  $verification
     * @return array<string, mixed>
     */
    private static function verification(array $viewer, array $verification): array
    {
        if ($viewer['email'] === '') {
            return ['kind' => 'none'];
        }
        if ($viewer['emailVerified']) {
            return ['kind' => 'verified', 'verified' => false];
        }
        if (! $verification['available']) {
            return ['kind' => 'none'];
        }

        return ['kind' => 'resend', 'sent' => in_array($verification['sent'], ['ja', 'nee', 'limiet'], true) ? $verification['sent'] : ''];
    }

    /**
     * The business block of Mijn account (businessOf).
     *
     * @param  array{isCustomer: bool}  $viewer
     * @param  array<string, string>  $profile  Customer group, company data and whether a request is pending.
     * @return array<string, mixed>
     */
    private static function business(array $viewer, array $profile, bool $requested, string $opened): array
    {
        if (! $viewer['isCustomer']) {
            return ['kind' => 'none'];
        }
        if (($profile['customerGroup'] ?? '') === 'zakelijk') {
            $kvk = $profile['kvkNumber'] ?? '';
            $vat = $profile['vatNumber'] ?? '';
            $details = array_values(array_filter([$profile['companyName'] ?? '', $kvk !== '' ? 'KvK '.$kvk : '', $vat !== '' ? 'btw '.$vat : ''], static fn (string $part): bool => $part !== ''));

            return ['kind' => 'business', 'details' => implode(" \u{00b7} ", $details)];
        }
        if (($profile['businessRequest'] ?? '') === 'aangevraagd') {
            return ['kind' => 'pending', 'requested' => $requested];
        }

        return ['kind' => 'form', 'error' => '', 'viesName' => '', 'values' => ['companyName' => '', 'kvkNumber' => '', 'vatNumber' => ''], 'opened' => $opened];
    }

    /**
     * The fields of a link from the mail as name/value pairs, or null (linkFieldsOf).
     *
     * @param  array<string, string>|null  $link
     * @return list<array{name: string, value: string}>|null
     */
    private static function linkFields(?array $link): ?array
    {
        if ($link === null) {
            return null;
        }
        $fields = [];
        foreach ($link as $name => $value) {
            $fields[] = ['name' => (string) $name, 'value' => $value];
        }

        return $fields;
    }

    /**
     * The status of a list page from the API outcome: business_only, error, empty or list.
     *
     * @param  array<mixed>  $result
     */
    private static function status(array $result, string $key): string
    {
        $error = $result['error'] ?? null;
        if ($error === 'business_only') {
            return 'business_only';
        }
        if (JsValue::truthy($error)) {
            return 'error';
        }

        return ! is_array($result[$key] ?? null) || $result[$key] === [] ? 'empty' : 'list';
    }

    /**
     * A notice by its fixed code, or null (noticeOf).
     *
     * @param  array<string, array{0: string, 1: string}>  $notices
     * @return array{className: string, text: string}|null
     */
    private static function notice(array $notices, string $code): ?array
    {
        $notice = $notices[$code] ?? null;

        return $notice === null ? null : ['className' => $notice[0], 'text' => $notice[1]];
    }

    /**
     * The objects of a list from the API (anything else is left out).
     *
     * @return list<array<mixed>>
     */
    private static function items(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_array(...))) : [];
    }

    /** The label of a quote status, empty for an unknown one. */
    private static function label(mixed $status): string
    {
        return is_string($status) ? (self::QUOTE_STATUS_LABELS[$status] ?? '') : '';
    }

    /** String(value || ''). */
    private static function orEmpty(mixed $value): string
    {
        return JsValue::truthy($value) ? JsValue::string($value) : '';
    }

    /** (value || 0) for an amount in cents. */
    private static function cents(mixed $value): float
    {
        return JsValue::truthy($value) ? self::number($value) : 0.0;
    }

    /** Number(value) for an amount (NaN for anything else). */
    private static function number(mixed $value): float
    {
        return match (true) {
            is_int($value), is_float($value) => (float) $value,
            is_bool($value) => $value ? 1.0 : 0.0,
            $value === null => 0.0,
            is_string($value) && is_numeric(trim($value)) => (float) trim($value),
            is_string($value) && trim($value) === '' => 0.0,
            default => NAN,
        };
    }

    /** An amount in cents as price text, empty when there is none (centsText). */
    private static function centsText(mixed $cents): string
    {
        return $cents === null ? '' : ShopPrices::format(self::number($cents) / 100);
    }

    /** A date (yyyy-mm-dd…) as dd-mm-yyyy, empty when it is no date (dateOf in storefront-shop-quote-pages.js). */
    private static function dayOf(mixed $value): string
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})/', JsValue::truthy($value) ? JsValue::string($value) : '', $match) === 1 ? "{$match[3]}-{$match[2]}-{$match[1]}" : '';
    }

    /** A moment as dd-mm-yyyy in Dutch time, empty when it is no date (formatDate in storefront-order-pages.js). */
    public static function date(?string $iso): string
    {
        try {
            $moment = new DateTimeImmutable($iso ?? '@0', new DateTimeZone('UTC'));
        } catch (\Exception) {
            return '';
        }

        return $moment->setTimezone(new DateTimeZone('Europe/Amsterdam'))->format('d-m-Y');
    }

    /**
     * Whole floats as ints in the finished model.
     *
     * @param  array<string, mixed>  $model
     * @return array<string, mixed>
     */
    private static function finished(array $model): array
    {
        /** @var array<string, mixed> */
        return JsValue::whole($model);
    }
}
