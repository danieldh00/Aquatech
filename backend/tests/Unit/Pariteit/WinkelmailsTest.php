<?php

namespace Tests\Unit\Pariteit;

use App\Domains\Webshop\Accounts\AccountMailText;
use App\Domains\Webshop\Orders\LatePaymentText;
use App\Domains\Webshop\Orders\OrderPaymentReminderText;
use App\Domains\Webshop\StockAlerts\StockAlertText;
use PHPUnit\Framework\TestCase;

/**
 * @phpstan-import-type RemindedOrder from OrderPaymentReminderText
 * @phpstan-import-type LatePaymentInput from LatePaymentText
 *
 * @phpstan-type Mail array{subject: string, paragraphs: list<string>}
 *
 * Parity of four webshop mails with the old app: the stock alert (`weer_op_voorraad`), the payment reminder of an
 * unpaid online order (open and failed, with the stock held, released or no hold date), the late or double payment refund mail, and the account mails (confirm
 * address, new password, customer invitation). The golden file holds generated cases with the mail the old app sent
 * (scripts/omzetting/pariteit/winkelmails.mjs); the new texts must be the same, character for character.
 */
final class WinkelmailsTest extends TestCase
{
    /** @var array{stock_alert: list<array{input: array{name: string, code: string, link: ?string}, mail: Mail}>, payment_reminder: list<array{input: RemindedOrder, mail: Mail}>, late_payment: list<array{input: LatePaymentInput, mail: Mail}>, account: list<array{input: array{kind: 'verify'|'reset'|'invite', name: string, company: string, link: string}, mail: Mail}>} */
    private array $golden;

    protected function setUp(): void
    {
        parent::setUp();
        /** @var array{stock_alert: list<array{input: array{name: string, code: string, link: ?string}, mail: Mail}>, payment_reminder: list<array{input: RemindedOrder, mail: Mail}>, late_payment: list<array{input: LatePaymentInput, mail: Mail}>, account: list<array{input: array{kind: 'verify'|'reset'|'invite', name: string, company: string, link: string}, mail: Mail}>} $decoded */
        $decoded = json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/Pariteit/winkelmails.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->golden = $decoded;
    }

    public function test_the_stock_alert_matches_the_old_shop(): void
    {
        $this->assertNotEmpty($this->golden['stock_alert']);
        foreach ($this->golden['stock_alert'] as $index => $case) {
            $input = $case['input'];
            $this->assertSame($case['mail'], StockAlertText::mail($input['name'], $input['code'], $input['link']), "case {$index}");
        }
    }

    public function test_the_payment_reminder_matches_the_old_shop(): void
    {
        $this->assertNotEmpty($this->golden['payment_reminder']);
        foreach ($this->golden['payment_reminder'] as $index => $case) {
            $this->assertSame($case['mail'], OrderPaymentReminderText::mail($case['input']), "case {$index}");
        }
    }

    public function test_the_late_payment_mail_matches_the_old_shop(): void
    {
        $this->assertNotEmpty($this->golden['late_payment']);
        foreach ($this->golden['late_payment'] as $index => $case) {
            $this->assertSame($case['mail'], LatePaymentText::mail($case['input']), "case {$index}");
        }
    }

    public function test_the_account_mails_match_the_old_app(): void
    {
        $this->assertNotEmpty($this->golden['account']);
        foreach ($this->golden['account'] as $index => $case) {
            $input = $case['input'];
            $this->assertSame($case['mail'], AccountMailText::mail($input['kind'], $input['name'], $input['company'], $input['link']), "case {$index}");
        }
    }
}
