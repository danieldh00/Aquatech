<?php

namespace Tests\Unit\Domains\Webshop;

use App\Domains\Webshop\Storefront\Catalogue\ShopSeoFiles;
use App\Domains\Webshop\Storefront\Models\ShopPolicyPage;
use PHPUnit\Framework\TestCase;

/**
 * The page about shipping and returns (Melding: TAK-0372): links follow what is really written on it.
 */
final class ShopPolicyPageTest extends TestCase
{
    private const string FORM = '<h3>Modelformulier voor herroeping</h3><p>Ik/Wij deel/delen u hierbij mede dat ik/wij onze overeenkomst betreffende de verkoop herroep/herroepen.</p>';

    private const string TODAY = '2026-12-22';

    /**
     * @param  array<string, mixed>  $fields
     * @return list<array<string, mixed>>
     */
    private static function pages(string $html, array $fields = []): array
    {
        return [['slug' => 'over-ons', 'title' => 'Over ons', 'body' => '<p>Wij</p>'], ['slug' => ShopPolicyPage::SLUG, 'title' => 'Verzenden en retouren', 'body' => $html, ...$fields]];
    }

    public function test_an_empty_missing_or_future_page_changes_nothing(): void
    {
        $filled = '<h2>Verzending</h2><p>Tekst</p><h2>Retourneren</h2><p>Tekst</p><h2>Herroepingsrecht</h2>'.self::FORM;
        foreach ([[], self::pages(''), self::pages('<h2>Verzending</h2><p> </p><h2>Retourneren</h2><h2>Herroepingsrecht</h2>'), self::pages($filled, ['publishedOn' => '2027-01-01'])] as $pages) {
            $this->assertTrue(ShopPolicyPage::isDefault(ShopPolicyPage::of($pages, self::TODAY)));
        }
        $this->assertFalse(ShopPolicyPage::isDefault(ShopPolicyPage::of([], self::TODAY, 30)));
    }

    public function test_a_hidden_block_does_not_count_as_text_of_the_page(): void
    {
        $block = ['type' => 'text', 'html' => '<h2>Verzending</h2><p>Met DPD.</p>'];
        $this->assertFalse(ShopPolicyPage::isDefault(ShopPolicyPage::of(self::pages('', ['blocks' => [$block]]), self::TODAY)));
        $this->assertTrue(ShopPolicyPage::isDefault(ShopPolicyPage::of(self::pages('', ['blocks' => [[...$block, 'look' => ['pc' => false, 'phone' => false]]]]), self::TODAY)));
    }

    public function test_the_title_of_another_block_opens_no_part(): void
    {
        $blocks = [['type' => 'split', 'title' => 'Retourneren', 'text' => 'Binnen 14 dagen.'], ['type' => 'hero', 'title' => 'Verzending', 'text' => 'Met DPD.']];
        $this->assertTrue(ShopPolicyPage::isDefault(ShopPolicyPage::of(self::pages('', ['blocks' => $blocks]), self::TODAY)));
    }

    public function test_every_link_follows_its_own_part(): void
    {
        $page = '<h2>Verzending</h2><p>Met DPD.</p><h2>2. Retourneren</h2><h3>Zo werkt het</h3>';
        $policy = ShopPolicyPage::of(self::pages($page), self::TODAY);
        $this->assertSame('pagina/verzenden-en-retouren/#verzending', $policy['shipping']);
        $this->assertSame('pagina/herroepingsrecht/', $policy['withdrawal']);
        $this->assertFalse(ShopPolicyPage::replacesWithdrawal($policy));

        // Without the model form the old page stays in use.
        $without = ShopPolicyPage::of(self::pages($page.'<p>Stuur het terug.</p><h2>Herroepingsrecht</h2><p>Het modelformulier volgt nog.</p>'), self::TODAY);
        $this->assertSame('pagina/verzenden-en-retouren/#retourneren', $without['returns']);
        $this->assertSame('pagina/herroepingsrecht/', $without['withdrawal']);

        // A form under its own H2 still belongs to the part.
        $complete = self::pages($page.'<p>Stuur het terug.</p><h2>Herroepingsrecht</h2><p>14 dagen.</p>'.str_replace('h3>', 'h2>', self::FORM));
        $this->assertSame('pagina/verzenden-en-retouren/#herroepingsrecht', ShopPolicyPage::of($complete, self::TODAY)['withdrawal']);
        $this->assertNotContains('herroepingsrecht', array_column(ShopSeoFiles::infoPages($complete, self::TODAY), 'slug'));
        $this->assertContains('herroepingsrecht', array_column(ShopSeoFiles::infoPages(self::pages($page), self::TODAY), 'slug'));
    }

    public function test_the_headings_get_one_anchor_each(): void
    {
        $blocks = ShopPolicyPage::withAnchors([['type' => 'text', 'html' => '<h2>Verzending</h2><p>a</p><h2>Verzendkosten</h2><h2>Overig</h2>'], ['type' => 'image'], ['type' => 'text', 'html' => '<h2><strong>Retourneren</strong></h2><h2>Herroepingsrecht</h2>']]);
        $this->assertSame('<h2 id="verzending">Verzending</h2><p>a</p><h2>Verzendkosten</h2><h2>Overig</h2>', $blocks[0]['html']);
        $this->assertSame('<h2 id="retourneren"><strong>Retourneren</strong></h2><h2 id="herroepingsrecht">Herroepingsrecht</h2>', $blocks[2]['html']);
    }
}
