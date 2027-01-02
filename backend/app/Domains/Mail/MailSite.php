<?php

namespace App\Domains\Mail;

use App\Domains\Inquiries\Inquiry;
use App\Domains\Settings\DocumentLayout;
use App\Domains\Website\WebsiteAddress;

/**
 * The website a mail to a customer comes from (Melding: TAK-0696, TAK-0697): such a mail shows the logo, name and address of
 * that website, never those of the other one. The colours and the rest of the look follow Handel or Installatie (MailLayout).
 */
final readonly class MailSite
{
    /** Tells the transport from which website a mail is; it is never sent on (GraphTransport). */
    public const string HEADER = 'X-Aquatech-Site';

    /** The logo of the shop is dark and 432 x 87 pixels, in frontend/shop-assets; the web server has it on the app too. */
    private const string SHOP_LOGO = '/assets/aquatechshop-logo.png';

    private const float SHOP_LOGO_RATIO = 432 / 87;

    /**
     * @param  string  $kind  handel or installatie
     * @param  string|null  $name  name of the website; null: that of the company block of the kind
     * @param  string  $website  as it stands in the footer
     * @param  string|null  $origin  where this Hub shows the website, which then has the logo; null: the app has it
     * @param  array{url: string, ratio: float}|null  $logo  an own dark logo, for a white header; null: the logo of the kind
     */
    private function __construct(public string $kind, public ?string $name, public string $website, public ?string $origin, public ?array $logo) {}

    /** Null for anything that is not a website of ours. */
    public static function of(?string $site): ?self
    {
        return match ($site) {
            Inquiry::SERVICE => new self(DocumentLayout::INSTALLATION, null, 'aquatechservice.nl', WebsiteAddress::site(), null),
            Inquiry::SHOP => new self(DocumentLayout::TRADE, Inquiry::SITES[Inquiry::SHOP]['label'], 'aquatechshop.nl', null, [
                'url' => rtrim(config()->string('app.url'), '/').self::SHOP_LOGO, 'ratio' => self::SHOP_LOGO_RATIO,
            ]),
            default => null,
        };
    }
}
