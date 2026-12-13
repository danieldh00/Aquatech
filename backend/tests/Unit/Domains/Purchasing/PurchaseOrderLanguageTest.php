<?php

namespace Tests\Unit\Domains\Purchasing;

use App\Domains\Purchasing\Mail\PurchaseOrderLanguage;
use PHPUnit\Framework\TestCase;

/**
 * The texts of the purchase order in Dutch, English and German (Melding: TAK-0022, ADR 0128).
 */
final class PurchaseOrderLanguageTest extends TestCase
{
    public function test_language_follows_the_supplier_and_the_country(): void
    {
        $this->assertSame('de', PurchaseOrderLanguage::of('de', 'Nederland'));
        $this->assertSame('en', PurchaseOrderLanguage::of('en', null));
        $this->assertSame('nl', PurchaseOrderLanguage::of('nl', 'Nederland'));
        $this->assertSame('nl', PurchaseOrderLanguage::of(null, ''));
        // Empty = automatic: English outside the Netherlands; Dutch chosen on purpose stays Dutch.
        $this->assertSame('en', PurchaseOrderLanguage::of(null, 'Belgium'));
        $this->assertSame('nl', PurchaseOrderLanguage::of('nl', 'Belgium'));
    }

    public function test_every_language_has_the_same_texts(): void
    {
        $dutch = PurchaseOrderLanguage::keys('nl');
        foreach (PurchaseOrderLanguage::LANGUAGES as $language) {
            $this->assertSame($dutch, PurchaseOrderLanguage::keys($language), $language);
        }
    }

    public function test_placeholders_units_money_and_dates(): void
    {
        $this->assertSame('Bestellung IO-1 von AquaTech (Ihre Referenz R-9)', PurchaseOrderLanguage::text('de', 'subject', [
            'number' => 'IO-1', 'company' => 'AquaTech', 'reference' => PurchaseOrderLanguage::text('de', 'reference', ['reference' => 'R-9']),
        ]));
        $this->assertSame('Stk.', PurchaseOrderLanguage::unit('st.', 'de'));
        $this->assertSame('box', PurchaseOrderLanguage::unit('Doos', 'en'));
        $this->assertSame('st.', PurchaseOrderLanguage::unit('st.', 'nl'));
        $this->assertSame('€ 1,234.50', PurchaseOrderLanguage::money(123450, 'en'));
        $this->assertSame('€ 1.234,50', PurchaseOrderLanguage::money(123450, 'de'));
        $this->assertSame('05/03/2026', PurchaseOrderLanguage::day('2026-03-05', 'en'));
        $this->assertSame('5.3.2026', PurchaseOrderLanguage::day('2026-03-05', 'de'));
        $this->assertSame('5-3-2026', PurchaseOrderLanguage::day('2026-03-05', 'nl'));
        $this->assertSame('2.5', PurchaseOrderLanguage::quantity(2.5, 'en'));
        $this->assertSame('2,5', PurchaseOrderLanguage::quantity(2.5, 'de'));
    }
}
