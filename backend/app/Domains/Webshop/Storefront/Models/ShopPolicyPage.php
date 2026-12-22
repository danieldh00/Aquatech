<?php

namespace App\Domains\Webshop\Storefront\Models;

/**
 * The one page about shipping and returns, /pagina/verzenden-en-retouren/ (ADR 0173, Melding: TAK-0372). The owner writes
 * it in Beheer > Webshop > Inhoud with three H2 headings: Verzending, Retourneren and Herroepingsrecht (with the model form).
 * Every link follows what is really there: a part that is not filled in is not linked, and the page Herroepingsrecht
 * stays in use until the withdrawal part with the model form is published. So no link ever leads to an empty text.
 *
 * @phpstan-type Policy array{shipping: string, returns: string, withdrawal: string, days: int}
 */
final class ShopPolicyPage
{
    public const string SLUG = 'verzenden-en-retouren';

    public const string PATH = 'pagina/'.self::SLUG.'/';

    /** The page with the right of withdrawal that is used until the new page has that part. */
    public const string OLD_WITHDRAWAL_PATH = 'pagina/herroepingsrecht/';

    /** The legal minimum, used when the settings are not known. */
    public const int DEFAULT_DAYS = 14;

    /** The anchor of each part and how its heading starts. */
    private const array PARTS = ['verzending' => '/^verzend/iu', 'retourneren' => '/^retour/iu', 'herroepingsrecht' => '/^herroep/iu'];

    /** The words of the statutory model form ("Ik/Wij deel/delen u hierbij mede dat ik/wij onze overeenkomst ... herroep/herroepen"). */
    private const array FORM_WORDS = ['modelformulier', 'hierbij', 'overeenkomst'];

    /**
     * Where the links about shipping, returns and withdrawal go now.
     *
     * @param  list<array<string, mixed>>  $pages  The published pages.
     * @param  string  $today  Today (YYYY-MM-DD), for a page with a later publication date.
     * @param  int  $days  The cooling-off days of the settings.
     * @return Policy Paths below the shop root; `shipping` is empty while there is no text about shipping.
     */
    public static function of(array $pages, string $today, int $days = self::DEFAULT_DAYS): array
    {
        $filled = self::filled($pages, $today);

        return [
            'shipping' => $filled['verzending'] ? self::PATH.'#verzending' : '',
            'returns' => $filled['retourneren'] ? self::PATH.'#retourneren' : ($filled['herroepingsrecht'] ? self::PATH.'#herroepingsrecht' : self::OLD_WITHDRAWAL_PATH),
            'withdrawal' => $filled['herroepingsrecht'] ? self::PATH.'#herroepingsrecht' : self::OLD_WITHDRAWAL_PATH,
            'days' => $days,
        ];
    }

    /**
     * Whether the withdrawal part with the model form is on the new page, so the old page only redirects.
     *
     * @param  Policy  $policy
     */
    public static function replacesWithdrawal(array $policy): bool
    {
        return $policy['withdrawal'] !== self::OLD_WITHDRAWAL_PATH;
    }

    /**
     * Whether everything is as it was before the new page: nothing to tell the browser.
     *
     * @param  Policy  $policy
     */
    public static function isDefault(array $policy): bool
    {
        return $policy === ['shipping' => '', 'returns' => self::OLD_WITHDRAWAL_PATH, 'withdrawal' => self::OLD_WITHDRAWAL_PATH, 'days' => self::DEFAULT_DAYS];
    }

    /**
     * Gives the headings of the parts their anchor. At drawing, because the content sanitizer removes every attribute.
     *
     * @param  list<array<string, mixed>>  $blocks  The blocks of the page.
     * @return list<array<string, mixed>>
     */
    public static function withAnchors(array $blocks): array
    {
        $used = [];
        foreach ($blocks as $index => $block) {
            if (($block['type'] ?? null) !== 'text') {
                continue;
            }
            $blocks[$index]['html'] = (string) preg_replace_callback('/<h2>([\s\S]*?)<\/h2>/', static function (array $match) use (&$used): string {
                $part = self::partOf($match[1]);
                if ($part === null || isset($used[$part])) {
                    return $match[0];
                }
                $used[$part] = true;

                return '<h2 id="'.$part.'">'.$match[1].'</h2>';
            }, JsValue::string($block['html'] ?? null));
        }

        return $blocks;
    }

    /**
     * Which parts have a text.
     *
     * @param  list<array<string, mixed>>  $pages
     * @return array{verzending: bool, retourneren: bool, herroepingsrecht: bool}
     */
    private static function filled(array $pages, string $today): array
    {
        $texts = ['verzending' => '', 'retourneren' => '', 'herroepingsrecht' => ''];
        foreach ($pages as $page) {
            if (($page['slug'] ?? null) === self::SLUG && ShopKnowledge::typeOf($page) === 'informatie' && ShopKnowledge::isShown($page, $today)) {
                $texts = self::texts($page);
                break;
            }
        }
        $withdrawal = mb_strtolower($texts['herroepingsrecht']);

        return [
            'verzending' => $texts['verzending'] !== '',
            'retourneren' => $texts['retourneren'] !== '',
            'herroepingsrecht' => array_filter(self::FORM_WORDS, static fn (string $word): bool => ! str_contains($withdrawal, $word)) === [],
        ];
    }

    /**
     * The plain text under the heading of each part, up to the heading of the next part.
     *
     * @param  array<string, mixed>  $page
     * @return array{verzending: string, retourneren: string, herroepingsrecht: string}
     */
    private static function texts(array $page): array
    {
        $texts = ['verzending' => '', 'retourneren' => '', 'herroepingsrecht' => ''];
        $pieces = preg_split('/<h2>([\s\S]*?)<\/h2>/', ShopKnowledge::htmlOf($page), -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        $part = null;
        for ($index = 1; $index < count($pieces); $index += 2) {
            $next = self::partOf($pieces[$index]);
            $new = $next !== null && $texts[$next] === '';
            $part = $new ? $next : $part;
            if ($part !== null) {
                // A heading inside a part (such as "Modelformulier") belongs to its text, the heading of the part does not.
                $texts[$part] = trim($texts[$part].' '.($new ? '' : self::plain($pieces[$index]).' ').self::plain($pieces[$index + 1] ?? ''));
            }
        }

        return $texts;
    }

    /**
     * The part a heading opens, or null.
     *
     * @return 'verzending'|'retourneren'|'herroepingsrecht'|null
     */
    private static function partOf(string $heading): ?string
    {
        $text = (string) preg_replace('/^[\d.\s]+/u', '', self::plain($heading));
        foreach (self::PARTS as $part => $pattern) {
            if (preg_match($pattern, $text) === 1) {
                return $part;
            }
        }

        return null;
    }

    /** The text of a piece of HTML, without tags and extra spaces. */
    private static function plain(string $html): string
    {
        return trim((string) preg_replace('/[\s\x{a0}]+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }
}
