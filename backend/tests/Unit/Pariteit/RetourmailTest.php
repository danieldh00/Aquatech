<?php

namespace Tests\Unit\Pariteit;

use App\Domains\Webshop\Returns\ReturnText;
use PHPUnit\Framework\TestCase;

/**
 * @phpstan-import-type MailedReturn from ReturnText
 *
 * @phpstan-type Mail array{subject: string, paragraphs: list<string>}
 * @phpstan-type ReturnCase array{input: MailedReturn, customer: Mail, company: Mail|null}
 *
 * Parity of the return mails with the old shop (hub/backend/src/webshop/web-returns-mail.js): request (with the
 * notice to the company), approved, partly approved, refused and completed with or without a credit note
 * (scripts/omzetting/pariteit/retourmail.mjs). The new texts must be the same, character for character.
 */
final class RetourmailTest extends TestCase
{
    public function test_the_return_mails_match_the_old_shop(): void
    {
        $decoded = json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/Pariteit/retourmail.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($decoded);
        /** @var list<ReturnCase> $cases */
        $cases = $decoded['cases'] ?? [];
        $this->assertNotEmpty($cases);
        foreach ($cases as $index => $case) {
            $this->assertSame($case['customer'], ReturnText::customer($case['input']), "case {$index}: customer");
            if ($case['company'] !== null) {
                $this->assertSame($case['company'], ReturnText::company($case['input']), "case {$index}: company");
            }
        }
    }
}
