<?php

namespace App\Domains\Webshop\Storefront\Routes;

use App\Domains\Articles\Media\ArticleMedia;
use App\Domains\Articles\Media\PictureSize;
use App\Domains\Webshop\Content\ShopImages;
use App\Domains\Webshop\ShopVisibility;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The shop's files that the old storefront served (Melding: TAK-0184): pictures uploaded in Beheer (/media/<id>), article
 * pictures (/artikelfoto/<id>[/miniatuur|/middel]) and public article PDFs (/artikel-pdf/<id>/<name>). Same addresses, ids, checks
 * and headers as the storefront in API mode (storefront.js + api-media.js + api-shop-content.js).
 */
final class ShopFileController
{
    /** A strict uuid (UUID in api-media.js and api-shop-content.js). */
    private const string UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

    /** The id of an article picture: `<article id>.<first 16 characters of the picture's hash>` (IMAGE_ID). */
    private const string IMAGE_ID = '/^([0-9a-f-]{36})\.([0-9a-f]{16})$/';

    /** The id of an article PDF: `<article id>.<document id>` (DOCUMENT_ID). */
    private const string DOCUMENT_ID = '/^([0-9a-f-]{36})\.([0-9a-f-]{36})$/';

    /** The picture types the shop serves. */
    private const array IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    /** A picture never changes under its id: a year in the browser. */
    private const string FOREVER = 'public, max-age=31536000, immutable';

    /**
     * A picture uploaded in Beheer (Webshop-inhoud).
     *
     * @param  Request  $request  The visitor's request.
     * @param  string  $id  The picture's id.
     * @return Response The picture, or an empty 404.
     */
    public function media(Request $request, string $id): Response
    {
        $refused = ShopGate::refused($request);
        if ($refused !== null) {
            return $refused;
        }
        $file = preg_match(self::UUID, $id) === 1 ? app(ShopImages::class)->file($id) : null;
        $mime = $file === null ? '' : self::mimeOf($file['mime']);
        if ($file === null || ! in_array($mime, self::IMAGE_TYPES, true)) {
            return ShopGate::notFound();
        }

        return self::picture($file['bytes'], $mime);
    }

    /** A picture that stands in for a small one that is not made yet: a day, then the browser asks again. */
    private const string ONE_DAY = 'public, max-age=86400';

    /**
     * The small picture of an article for the product cards (Melding: TAK-0533), or the picture itself as long as there is
     * no small one. Its address was /klein, which gave the full picture with a year in the browser: hence a new one.
     *
     * @param  Request  $request  The visitor's request.
     * @param  string  $id  The picture's id (article id and hash).
     * @return Response The picture, or an empty 404.
     */
    public function smallArticlePicture(Request $request, string $id): Response
    {
        return $this->articlePicture($request, $id, PictureSize::Small);
    }

    /**
     * The medium picture of an article for the product page (Melding: TAK-0594), or the picture itself as long as there is
     * no medium one.
     *
     * @param  Request  $request  The visitor's request.
     * @param  string  $id  The picture's id (article id and hash).
     * @return Response The picture, or an empty 404.
     */
    public function mediumArticlePicture(Request $request, string $id): Response
    {
        return $this->articlePicture($request, $id, PictureSize::Medium);
    }

    /**
     * The picture of an article.
     *
     * @param  Request  $request  The visitor's request.
     * @param  string  $id  The picture's id (article id and hash).
     * @param  PictureSize|null  $size  A smaller version, when there is one.
     * @return Response The picture, or an empty 404.
     */
    public function articlePicture(Request $request, string $id, ?PictureSize $size = null): Response
    {
        $refused = ShopGate::refused($request, 'artikelfoto', ShopGate::PICTURE_MAX_PER_MINUTE);
        if ($refused !== null) {
            return $refused;
        }
        if (preg_match(self::IMAGE_ID, $id, $match) !== 1 || preg_match(self::UUID, $match[1]) !== 1 || ! app(ShopVisibility::class)->visible($match[1])) {
            return ShopGate::notFound();
        }
        $image = app(ArticleMedia::class)->imageOfArticle($match[1], $size);
        $mime = $image === null ? '' : self::mimeOf((string) $image['mime']);
        // The hash in the address must belong to the picture: an old link never gets a new picture under a year's cache.
        if ($image === null || ! in_array($mime, self::IMAGE_TYPES, true) || ! str_starts_with((string) $image['hash'], $match[2])) {
            return ShopGate::notFound();
        }

        return self::picture($image['bytes'], $mime, $size !== null && ! str_ends_with((string) $image['hash'], $size->hashSuffix()) ? self::ONE_DAY : self::FOREVER);
    }

    /**
     * A PDF of an article that is public for the shop, as a download. The name in the address is for the visitor only.
     *
     * @param  Request  $request  The visitor's request.
     * @param  string  $id  The PDF's id (article id and document id).
     * @return Response The PDF, or an empty 404.
     */
    public function articleDocument(Request $request, string $id): Response
    {
        $refused = ShopGate::refused($request);
        if ($refused !== null) {
            return $refused;
        }
        if (preg_match(self::DOCUMENT_ID, $id, $match) !== 1 || preg_match(self::UUID, $match[1]) !== 1 || preg_match(self::UUID, $match[2]) !== 1 || ! app(ShopVisibility::class)->visible($match[1])) {
            return ShopGate::notFound();
        }
        $document = app(ArticleMedia::class)->publicDocument($match[1], $match[2]);
        if ($document === null) {
            return ShopGate::notFound();
        }
        $name = self::documentName($document['name']);

        return ShopGate::withHeaders(response($document['bytes'], 200, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'public, max-age=300',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Content-Disposition' => 'attachment; filename="'.(string) preg_replace('/[^A-Za-z0-9_.\- ]/u', '_', $name).'"; filename*=UTF-8\'\''.self::uriComponent($name),
        ]));
    }

    /**
     * The file name the storefront used: the stored name as the API sent it (quotes, backslashes and line breaks left
     * out), or document.pdf when nothing is left.
     *
     * @param  string  $stored  The stored name.
     * @return string The name.
     */
    public static function documentName(string $stored): string
    {
        $name = str_replace(['"', '\\', "\r", "\n"], '', $stored);

        return $name === '' ? 'document.pdf' : $name;
    }

    /**
     * JavaScript's encodeURIComponent: like rawurlencode, but ! * ' ( ) stay as they are.
     *
     * @param  string  $text  The text.
     * @return string The encoded text.
     */
    public static function uriComponent(string $text): string
    {
        return strtr(rawurlencode($text), ['%21' => '!', '%2A' => '*', '%27' => "'", '%28' => '(', '%29' => ')']);
    }

    /**
     * The bare type of a stored mime type, in lower case.
     *
     * @param  string  $mime  The stored type.
     * @return string The type without parameters.
     */
    private static function mimeOf(string $mime): string
    {
        return strtolower(trim(explode(';', $mime)[0]));
    }

    /**
     * A picture with a year's cache and the shop headers.
     *
     * @param  string  $bytes  The picture.
     * @param  string  $mime  Its type.
     * @param  string  $cache  How long the browser keeps it.
     * @return Response The answer.
     */
    private static function picture(string $bytes, string $mime, string $cache = self::FOREVER): Response
    {
        return ShopGate::withHeaders(response($bytes, 200, ['Content-Type' => $mime, 'Cache-Control' => $cache]));
    }
}
