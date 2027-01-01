<?php

namespace App\Domains\Website\Settings;

use App\Domains\Website\Admin\Field;
use App\Domains\Website\Pages\CompanyDetails;
use App\Domains\Website\SearchConsole\WorkArea;
use App\Domains\Website\Seo\Links;
use App\Domains\Website\Statistics\OwnAddresses;
use Closure;

/** The parts of the tab Instellingen: the fields of each, and what they accept. */
final readonly class SettingsForms
{
    public const string CONTACT = 'contact';

    /** @var list<string> The names in the address. */
    public const array PARTS = [self::CONTACT, 'company', 'measuring', 'area'];

    private const int MAX_LINKS = 12;

    /** The sites where an account can be. */
    private const array ACCOUNTS = [
        WebsiteSettings::INSTAGRAM => 'instagram.com',
        WebsiteSettings::FACEBOOK => 'facebook.com',
        WebsiteSettings::LINKEDIN => 'linkedin.com',
    ];

    public function __construct(private Links $links) {}

    /** @return list<Field> */
    public function fields(string $part): array
    {
        return match ($part) {
            self::CONTACT => self::contact(),
            'company' => self::company(),
            'area' => self::area(),
            default => self::measuring(),
        };
    }

    /** @return array<string, list<mixed>> What a field accepts besides its type, by its name. */
    public function rules(): array
    {
        return [
            WebsiteSettings::RECIPIENTS => [self::recipients(...)],
            WebsiteSettings::PHONE => [self::phone(...)],
            WebsiteSettings::EMAIL => ['email:filter'],
            WebsiteSettings::STREET => ['max:100'],
            WebsiteSettings::POSTCODE => ['regex:/^[1-9]\d{3} ?[A-Z]{2}$/'],
            WebsiteSettings::CITY => ['max:100'],
            WebsiteSettings::KVK => ['regex:/^\d{8}$/'],
            WebsiteSettings::INSTAGRAM => [self::account(...)],
            WebsiteSettings::FACEBOOK => [self::account(...)],
            WebsiteSettings::LINKEDIN => [self::account(...)],
            WebsiteSettings::WHATSAPP => [self::phone(...)],
            WebsiteSettings::FOOTER_PAGES => [$this->linkList(...)],
            WebsiteSettings::FOOTER_DOCUMENTS => [$this->linkList(...), self::privacy(...)],
            WebsiteSettings::OWN_ADDRESSES => [self::ownAddresses(...)],
            WebsiteSettings::ANALYTICS_ID => ['regex:/^G-[A-Z0-9]+$/'],
            WebsiteSettings::CLARITY_ID => ['regex:/^[a-z0-9]{6,20}$/'],
            WebsiteSettings::WORK_FROM => [self::places(...)],
            WebsiteSettings::WORK_KM => ['integer', 'between:1,'.WorkArea::FURTHEST],
            WebsiteSettings::WORK_ALSO => ['max:2000', self::places(...)],
            WebsiteSettings::WORK_NOT => ['max:2000'],
        ];
    }

    /** @return list<Field> */
    private static function contact(): array
    {
        return [
            Field::area(WebsiteSettings::RECIPIENTS, 'Aanvragen mailen naar', required: true, section: 'Aanvraag', hint: 'Een of meer e-mailadressen, elk op een eigen regel.'),
            Field::text(WebsiteSettings::SUBJECT, 'Onderwerp', section: 'Aanvraag', hint: 'De naam van de bezoeker komt erachter.'),
            Field::check(WebsiteSettings::SEND_COPY, 'De bezoeker krijgt een bevestiging', section: 'Bevestiging voor de bezoeker'),
            Field::text(WebsiteSettings::COPY_SUBJECT, 'Onderwerp van de bevestiging', section: 'Bevestiging voor de bezoeker'),
            Field::area(WebsiteSettings::COPY_TEXT, 'Tekst van de bevestiging', section: 'Bevestiging voor de bezoeker', hint: 'Alleen deze tekst gaat mee, niet wat de bezoeker heeft ingevuld. Leeg is geen bevestiging.'),
        ];
    }

    /** @return list<Field> */
    private static function company(): array
    {
        return [
            Field::text(WebsiteSettings::PHONE, 'Telefoon', required: true, section: 'Contact', hint: 'Ook bovenaan elke pagina en bij het contactformulier.'),
            Field::text(WebsiteSettings::EMAIL, 'E-mailadres', required: true, section: 'Contact', hint: 'Alleen wat bezoekers zien. Wie de aanvragen krijgt, staat bij Contactformulier.'),
            Field::text(WebsiteSettings::STREET, 'Straat en huisnummer', required: true, section: 'Bedrijf'),
            Field::text(WebsiteSettings::POSTCODE, 'Postcode', required: true, section: 'Bedrijf'),
            Field::text(WebsiteSettings::CITY, 'Plaats', required: true, section: 'Bedrijf'),
            Field::text(WebsiteSettings::KVK, 'KvK-nummer', required: true, section: 'Bedrijf'),
            Field::text(WebsiteSettings::INSTAGRAM, 'Instagram', section: 'Social media', hint: 'Het hele adres, zoals https://www.instagram.com/naam/. Leeg: het icoon staat niet in de footer.'),
            Field::text(WebsiteSettings::FACEBOOK, 'Facebook', section: 'Social media', hint: 'Het hele adres, zoals https://www.facebook.com/naam.'),
            Field::text(WebsiteSettings::LINKEDIN, 'LinkedIn', section: 'Social media', hint: 'Het hele adres, zoals https://www.linkedin.com/company/naam.'),
            Field::text(WebsiteSettings::WHATSAPP, 'WhatsApp', section: 'Social media', hint: 'Het telefoonnummer. Wie op het icoon klikt, begint een gesprek.'),
            Field::links(WebsiteSettings::FOOTER_PAGES, "Onder Pagina's", section: 'Links in de footer', hint: 'Een adres op deze website begint met /, zoals /contact.'),
            Field::links(WebsiteSettings::FOOTER_DOCUMENTS, 'Onder Bedrijf', section: 'Links in de footer', hint: 'De cookiemelding gebruikt de link met privacy in de tekst.'),
        ];
    }

    /** @return list<Field> */
    private static function measuring(): array
    {
        return [
            Field::area(WebsiteSettings::OWN_ADDRESSES, 'Niet meetellen vanaf', section: 'Eigen internetadressen', hint: 'Elk IP-adres of bereik (zoals 203.0.113.0/29) op een eigen regel. Van een IPv6-adres telt het hele netwerk (/64). Je zit nu op '.request()->ip().'. Dit geldt voor de bezoekcijfers, niet voor Google Analytics en Clarity.'),
            Field::text(WebsiteSettings::ANALYTICS_ID, 'Meet-ID', section: 'Google Analytics', hint: 'Begint met G-. Leeg is uit.'),
            Field::text(WebsiteSettings::CLARITY_ID, 'Project-ID', section: 'Microsoft Clarity', hint: 'De code in het adres van je project, na clarity.microsoft.com/projects/view/. Leeg is uit. Clarity neemt het bezoek op, pas na akkoord op de cookiemelding. Het contactformulier is daarin onleesbaar.'),
        ];
    }

    /** @return list<Field> */
    private static function area(): array
    {
        return [
            Field::text(WebsiteSettings::WORK_FROM, 'Vanaf', required: true, section: 'Afstand', hint: 'De plaats in het midden van je werkgebied.'),
            Field::text(WebsiteSettings::WORK_KM, 'Aantal kilometers', section: 'Afstand', hint: 'Hemelsbreed, zonder "km" erachter. Leeg: alle plaatsen tellen mee.'),
            Field::area(WebsiteSettings::WORK_ALSO, 'Telt ook mee', section: 'Uitzonderingen', hint: 'Plaatsen die verder weg liggen, maar waar je wel werkt. Elk op een eigen regel.'),
            Field::area(WebsiteSettings::WORK_NOT, 'Telt niet mee', section: 'Uitzonderingen', hint: 'Plaatsen dichterbij waar je niet werkt, of een woord zoals een provincie. Elk op een eigen regel.'),
        ];
    }

    private static function places(string $name, mixed $value, Closure $fail): void
    {
        foreach (WorkArea::split(is_string($value) ? $value : '') as $place) {
            if (! WorkArea::knows($place)) {
                $fail("{$place} staat niet in de lijst met Nederlandse woonplaatsen. Controleer de spelling.");
            }
        }
    }

    private static function recipients(string $name, mixed $value, Closure $fail): void
    {
        $addresses = WebsiteSettings::addresses(is_string($value) ? $value : '');
        if ($addresses === []) {
            $fail('Vul minstens een e-mailadres in.');
        }
        foreach ($addresses as $address) {
            if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
                $fail("{$address} is geen geldig e-mailadres.");
            }
        }
    }

    private static function ownAddresses(string $name, mixed $value, Closure $fail): void
    {
        foreach (WebsiteSettings::addresses(is_string($value) ? $value : '') as $line) {
            $problem = OwnAddresses::problem($line);
            if ($problem !== null) {
                $fail($problem);
            }
        }
    }

    private static function phone(string $name, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('/^\+?[\d ()-]+$/', $value) !== 1 || preg_match('/^(0\d{9}|\+\d{8,15})$/', CompanyDetails::digits($value)) !== 1) {
            $fail('Vul een telefoonnummer van tien cijfers in, zoals 06-12345678.');
        }
    }

    private static function account(string $name, mixed $value, Closure $fail): void
    {
        $host = self::ACCOUNTS[$name] ?? '';
        if (! is_string($value) || preg_match('~^https://([a-z]+\.)?'.preg_quote($host, '~').'/[^\s/"<>\\\\][^\s"<>\\\\]*$~D', $value) !== 1) {
            $fail("Vul het hele adres in, zoals https://www.{$host}/naam.");
        }
    }

    private function linkList(string $name, mixed $value, Closure $fail): void
    {
        $links = CompanyDetails::links(is_string($value) ? $value : '');
        if (count($links) > self::MAX_LINKS) {
            $fail('Er passen hoogstens '.self::MAX_LINKS.' links in.');

            return;
        }
        $seen = [];
        foreach ($links as ['label' => $label, 'path' => $path]) {
            $problem = match (true) {
                $label === '' || $path === '' => 'Vul bij elke link een tekst en een adres in.',
                mb_strlen($label) > 60 => "De tekst \"{$label}\" is te lang (hoogstens 60 tekens).",
                // No other site with "//", no script, and nothing that a browser reads in another way.
                preg_match('~^(/(?![/\\\\])|https://[a-z0-9])[^\s"<>\\\\]*$~iD', $path) !== 1 => "Het adres van \"{$label}\" klopt niet. Begin met / voor deze website of met https:// voor een andere.",
                isset($seen[$path]) => "Het adres {$path} staat er twee keer in.",
                ($this->links->target($path, '/')['state'] ?? 'ok') === 'broken' => "Op deze website is niets te vinden op {$path}.",
                default => null,
            };
            if ($problem !== null) {
                $fail($problem);

                return;
            }
            $seen[$path] = true;
        }
    }

    /** The notice about cookies links to it (frontend/src/website/components/CookieNotice.vue). */
    private static function privacy(string $name, mixed $value, Closure $fail): void
    {
        if (! array_any(CompanyDetails::links(is_string($value) ? $value : ''), static fn (array $link): bool => mb_stripos($link['label'], 'privacy') !== false)) {
            $fail('Laat de link naar de privacyverklaring staan: de cookiemelding gebruikt hem.');
        }
    }
}
