<?php

namespace App\Domains\Webshop\Terms;

use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;

/**
 * Keeps which texts applied at an order (ADR 0173, Melding: TAK-0372): the same texts give the same version, a changed
 * text gives the next number.
 */
final class ShopTermsVersions
{
    public function __construct(private readonly Tenancy $tenancy) {}

    /**
     * The version of these texts, made when it is new.
     *
     * @param  list<array{slug: string, title: string, html: string}>  $texts  The pages with their text.
     * @return string The id for the order.
     */
    public function current(array $texts): string
    {
        $hash = self::hash($texts);
        $known = ShopTermsVersion::query()->where('hash', $hash)->value('id');
        if (is_string($known)) {
            return $known;
        }

        return DB::transaction(function () use ($texts, $hash): string {
            // One at a time: two first orders with a new text must not take the same number.
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['shop-terms:'.$this->tenancy->id()]);
            $known = ShopTermsVersion::query()->where('hash', $hash)->value('id');
            if (is_string($known)) {
                return $known;
            }
            $last = ShopTermsVersion::query()->max('number');
            $version = new ShopTermsVersion;
            $version->forceFill(['number' => (is_numeric($last) ? (int) $last : 0) + 1, 'hash' => $hash, 'texts' => $texts])->save();

            return $version->id;
        });
    }

    /**
     * The mark of the texts on the checkout page: the form sends it back, so an order never records texts that changed
     * after the customer opened the page.
     *
     * @param  list<array{slug: string, title: string, html: string}>  $texts
     */
    public static function mark(array $texts): string
    {
        return substr(self::hash($texts), 0, 16);
    }

    /**
     * @param  list<array{slug: string, title: string, html: string}>  $texts
     */
    private static function hash(array $texts): string
    {
        return hash('sha256', (string) json_encode($texts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * A version as plain text for the staff screen.
     *
     * @return array{number: int, since: string, texts: list<array{title: string, text: string}>}
     */
    public static function readable(ShopTermsVersion $version): array
    {
        $texts = [];
        foreach ($version->texts as $text) {
            $lines = (string) preg_replace(['/<li>/i', '/<br\s*\/?>|<\/(p|h2|h3|li|blockquote)>/i'], ['- ', "\n"], $text['html']);
            $texts[] = ['title' => $text['title'], 'text' => trim((string) preg_replace("/\n{3,}/", "\n\n", html_entity_decode(strip_tags($lines), ENT_QUOTES | ENT_HTML5, 'UTF-8')))];
        }

        return ['number' => $version->number, 'since' => $version->created_at->toIso8601String(), 'texts' => $texts];
    }
}
