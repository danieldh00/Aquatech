<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Articles\Media\ArticleDocument;
use App\Domains\Articles\Media\ArticleImage;
use App\Domains\Articles\Media\ArticleMedia;
use App\Domains\Articles\Media\PendingDocuments;
use App\Domains\Articles\Media\PictureSize;
use App\Domains\Articles\SubItems\SubItemLinks;
use App\Domains\Audit\AuditEntry;
use App\Models\User;
use App\Support\Pdf\PdfRebuild;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Picture and PDFs of an article (ADR 0041): content checks, metadata removal, encrypted storage and the download rules.
 */
final class ArticleMediaTest extends TestCase
{
    use ArticleTestHelpers, RefreshDatabase;

    private const string JPEG = '/9j/4AAQSkZJRgABAQEAYABgAAD//gA7Q1JFQVRPUjogZ2QtanBlZyB2MS4wICh1c2luZyBJSkcgSlBFRyB2ODApLCBxdWFsaXR5ID0gODAK/9sAQwAGBAUGBQQGBgUGBwcGCAoQCgoJCQoUDg8MEBcUGBgXFBYWGh0lHxobIxwWFiAsICMmJykqKRkfLTAtKDAlKCko/9sAQwEHBwcKCAoTCgoTKBoWGigoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgo/8AAEQgAAgACAwEiAAIRAQMRAf/EAB8AAAEFAQEBAQEBAAAAAAAAAAABAgMEBQYHCAkKC//EALUQAAIBAwMCBAMFBQQEAAABfQECAwAEEQUSITFBBhNRYQcicRQygZGhCCNCscEVUtHwJDNicoIJChYXGBkaJSYnKCkqNDU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6g4SFhoeIiYqSk5SVlpeYmZqio6Slpqeoqaqys7S1tre4ubrCw8TFxsfIycrS09TV1tfY2drh4uPk5ebn6Onq8fLz9PX29/j5+v/EAB8BAAMBAQEBAQEBAQEAAAAAAAABAgMEBQYHCAkKC//EALURAAIBAgQEAwQHBQQEAAECdwABAgMRBAUhMQYSQVEHYXETIjKBCBRCkaGxwQkjM1LwFWJy0QoWJDThJfEXGBkaJicoKSo1Njc4OTpDREVGR0hJSlNUVVZXWFlaY2RlZmdoaWpzdHV2d3h5eoKDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uLj5OXm5+jp6vLz9PX29/j5+v/aAAwDAQACEQMRAD8A5Ciiivpz50//2Q==';

    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAFklEQVQImWM0TpvJwMDAxMDAwMDAAAAOHAE29GR5owAAAABJRU5ErkJggg==';

    private const string WEBP = 'UklGRjgAAABXRUJQVlA4ICwAAADwAQCdASoCAAIAAUAmJaACdLoB+AAETAAA/u+9V/43bjDfgu/33oDeBgAAAA==';

    private function article(): Article
    {
        $article = new Article;
        $article->forceFill(['code' => 'MEDIA.1', 'name' => 'Media-artikel', 'unit' => 'st', 'vat_rate' => 21])->save();

        return $article;
    }

    private function upload(string $name, string $bytes): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    /** A tiny but structurally complete PDF with one A4 page; $page goes into the page dictionary. */
    private function pdf(string $extra = '', string $page = ''): string
    {
        return "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R $extra>>\nendobj\n2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 /MediaBox [0 0 595 842] >>\nendobj\n3 0 obj\n<< /Type /Page /Parent 2 0 R $page>>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";
    }

    public function test_guest_gets_401_and_user_without_voorraad_gets_403(): void
    {
        $id = (string) Str::uuid7();
        $this->getJson("/api/articles/{$id}/media")->assertUnauthorized();
        $this->postJson("/api/articles/{$id}/image", [])->assertUnauthorized();
        $this->putJson("/api/articles/{$id}/images/order", [])->assertUnauthorized();
        $this->deleteJson("/api/articles/{$id}/images/{$id}")->assertUnauthorized();
        $this->getJson("/api/articles/{$id}/documents/{$id}")->assertUnauthorized();

        $this->actingAs(User::factory()->withRights('nieuws.inzien')->create());
        $this->getJson("/api/articles/{$id}/media")->assertForbidden();
        $this->postJson("/api/articles/{$id}/image", [])->assertForbidden();
        $this->postJson("/api/articles/{$id}/documents", [])->assertForbidden();
        $this->deleteJson("/api/articles/{$id}/images/{$id}")->assertForbidden();
        $this->putJson("/api/articles/{$id}/images/order", [])->assertForbidden();
    }

    public function test_unknown_article_and_unknown_document_are_404(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article();
        $unknown = (string) Str::uuid7();

        $this->getJson("/api/articles/{$unknown}/media")->assertNotFound();
        $this->getJson("/api/articles/{$unknown}/image")->assertNotFound();
        $this->deleteJson("/api/articles/{$unknown}/images/{$unknown}")->assertNotFound();
        $this->getJson("/api/articles/{$article->id}/image")->assertNotFound();
        $this->deleteJson("/api/articles/{$article->id}/images/{$unknown}")->assertNotFound();
        $this->getJson("/api/articles/{$article->id}/documents/{$unknown}")->assertNotFound();
        $this->patchJson("/api/articles/{$article->id}/documents/{$unknown}", ['public' => true])->assertNotFound();
        $this->deleteJson("/api/articles/{$article->id}/documents/{$unknown}")->assertNotFound();
    }

    public function test_an_image_is_stored_encrypted_without_metadata_and_served_with_an_etag(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article();
        $jpeg = base64_decode(self::JPEG, true);
        $this->assertStringContainsString('CREATOR', $jpeg);
        // An EXIF segment right after the start of the file.
        $payload = "Exif\x00\x00GPS-secret";
        $exif = "\xFF\xE1".pack('n', strlen($payload) + 2).$payload;
        $withExif = substr($jpeg, 0, 2).$exif.substr($jpeg, 2);

        $answer = $this->postJson("/api/articles/{$article->id}/image", ['image' => $this->upload('foto.jpg', $withExif)]);

        $answer->assertOk()->assertJsonPath('images.0.mime', 'image/jpeg')->assertJsonPath('images.0.width', 2)->assertJsonPath('images.0.height', 2)->assertJsonPath('images.0.name', 'foto');
        $stored = ArticleImage::query()->where('article_id', $article->id)->value('data');
        $this->assertIsString($stored);
        $this->assertStringNotContainsString('JFIF', $stored);
        $served = $this->get("/api/articles/{$article->id}/image");
        $served->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff');
        $body = $served->getContent();
        $this->assertIsString($body);
        $this->assertStringNotContainsString('GPS-secret', $body);
        $this->assertStringNotContainsString('CREATOR', $body);
        $this->assertNotFalse(getimagesizefromstring($body));
        $etag = $served->headers->get('ETag');
        $this->assertIsString($etag);
        $this->get("/api/articles/{$article->id}/image", ['If-None-Match' => $etag])->assertStatus(304);
    }

    public function test_png_text_chunks_are_removed_and_webp_is_accepted(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article();
        $png = base64_decode(self::PNG, true);
        $text = 'Comment'."\x00".'verborgen';
        $chunk = pack('N', strlen($text)).'tEXt'.$text.pack('N', crc32('tEXt'.$text));
        $withText = substr($png, 0, -12).$chunk.substr($png, -12);

        $this->postJson("/api/articles/{$article->id}/image", ['image' => $this->upload('a.png', $withText)])->assertOk()->assertJsonPath('images.0.mime', 'image/png');
        $body = $this->get("/api/articles/{$article->id}/image")->getContent();
        $this->assertIsString($body);
        $this->assertStringNotContainsString('verborgen', $body);

        $webp = base64_decode(self::WEBP, true);
        $this->postJson("/api/articles/{$article->id}/image", ['image' => $this->upload('b.webp', $webp)])->assertOk()->assertJsonPath('images.1.mime', 'image/webp');
    }

    public function test_a_small_picture_comes_along_is_listed_as_pending_and_served_small(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article();
        $jpeg = base64_decode(self::JPEG, true);
        $webp = base64_decode(self::WEBP, true);

        // Without a small picture the article is pending.
        $this->postJson("/api/articles/{$article->id}/image", ['image' => $this->upload('foto.jpg', $jpeg)])->assertOk()->assertJsonPath('images.0.has_thumb', false);
        $image = ArticleImage::query()->where('article_id', $article->id)->firstOrFail();
        $this->getJson('/api/articles/image-thumbs')->assertOk()->assertJsonPath('pending', 1)->assertJsonPath('images', [['article_id' => $article->id, 'hash' => $image->content_hash]])->assertJsonPath('next', null);
        $this->getJson('/api/articles/image-thumbs?after='.$image->id)->assertOk()->assertJsonCount(0, 'images');
        $this->getJson('/api/articles/image-thumbs?after=abc')->assertOk();

        // The browser delivers it afterwards; PNG is no small picture.
        $this->putJson("/api/articles/{$article->id}/image/thumb", ['thumb' => $this->upload('t.png', base64_decode(self::PNG, true))])->assertUnprocessable()->assertJsonValidationErrors('thumb');
        $this->putJson("/api/articles/{$article->id}/image/thumb", [])->assertUnprocessable()->assertJsonValidationErrors('thumb');
        $this->putJson("/api/articles/{$article->id}/image/thumb", ['thumb' => $this->upload('t.webp', $webp)])->assertOk()->assertJsonPath('images.0.has_thumb', true);
        // The medium one for the product page still misses (TAK-0594); a wrong one is refused with its own reason.
        $this->getJson('/api/articles/image-thumbs')->assertOk()->assertJsonPath('pending', 1);
        $this->putJson("/api/articles/{$article->id}/image/thumb", ['medium' => $this->upload('m.png', base64_decode(self::PNG, true))])->assertUnprocessable()->assertJsonValidationErrors('medium');
        $this->putJson("/api/articles/{$article->id}/image/thumb", ['medium' => $this->upload('m.webp', $webp)])->assertOk();
        $this->getJson('/api/articles/image-thumbs')->assertOk()->assertJsonPath('pending', 0);
        $stored = ArticleImage::query()->where('article_id', $article->id)->value('thumb');
        $this->assertIsString($stored);
        $this->assertStringNotContainsString('RIFF', $stored);

        $media = app(ArticleMedia::class);
        $small = $media->imageOfArticle($article->id, PictureSize::Small);
        $this->assertNotNull($small);
        $this->assertSame('image/webp', $small['mime']);
        $this->assertStringEndsWith('-klein', $small['hash']);
        $this->assertStringEndsWith('-middel', $media->imageOfArticle($article->id, PictureSize::Medium)['hash'] ?? '');
        $this->assertSame('image/jpeg', $media->imageOfArticle($article->id)['mime'] ?? '');

        // A picture may bring its own small one; a broken small picture is skipped, the picture itself counts.
        $this->postJson("/api/articles/{$article->id}/image", ['image' => $this->upload('b.webp', $webp), 'thumb' => $this->upload('t.webp', $webp)])->assertOk()->assertJsonPath('images.1.has_thumb', true);
        $this->postJson("/api/articles/{$article->id}/image", ['image' => $this->upload('c.png', base64_decode(self::PNG, true)), 'thumb' => $this->upload('t.webp', 'geen plaatje')])->assertOk()->assertJsonPath('images.2.has_thumb', false);
        // Without a picture there is nothing to attach it to.
        $other = new Article;
        $other->forceFill(['code' => 'MEDIA.2', 'name' => 'Leeg', 'unit' => 'st', 'vat_rate' => 21])->save();
        $this->putJson("/api/articles/{$other->id}/image/thumb", ['thumb' => $this->upload('t.webp', $webp)])->assertUnprocessable();
    }

    public function test_smaller_versions_go_to_the_picture_they_were_made_from(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article();
        $webp = base64_decode(self::WEBP, true);
        $path = "/api/articles/{$article->id}/image";
        $this->postJson($path, ['image' => $this->upload('a.jpg', base64_decode(self::JPEG, true))])->assertOk();
        $second = $this->postJson($path, ['image' => $this->upload('b.webp', $webp)])->assertOk()->json('images.1.hash');

        $this->putJson("{$path}/thumb", ['thumb' => $this->upload('t.webp', $webp), 'hash' => str_repeat('a', 64)])->assertUnprocessable()->assertJsonValidationErrors('thumb');
        $this->putJson("{$path}/thumb", ['thumb' => $this->upload('t.webp', $webp), 'hash' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('hash');
        $this->putJson("{$path}/thumb", ['thumb' => $this->upload('t.webp', $webp), 'hash' => $second])->assertOk()
            ->assertJsonPath('images.0.has_thumb', false)->assertJsonPath('images.1.has_thumb', true);
    }

    /** Melding: TAK-0634. */
    public function test_adding_keeps_the_pictures_that_are_there_and_the_first_is_the_main_one(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article();
        $path = "/api/articles/{$article->id}";
        $names = fn (): array => array_column((array) $this->getJson("{$path}/media")->assertOk()->json('images'), 'name');
        foreach (['een.jpg' => self::JPEG, 'twee.png' => self::PNG, 'drie.webp' => self::WEBP] as $name => $picture) {
            $this->postJson("{$path}/image", ['image' => $this->upload($name, base64_decode($picture, true))])->assertOk();
        }
        $this->assertSame(['een', 'twee', 'drie'], $names());
        $this->postJson("{$path}/image", ['image' => $this->upload('weer.png', base64_decode(self::PNG, true))])->assertUnprocessable()
            ->assertJsonPath('errors.image.0', 'Deze afbeelding staat al bij dit artikel.');

        $images = ArticleImage::inOrder()->get(['id', 'content_hash']);
        [$first, $second, $third] = $images->map(static fn (ArticleImage $image): string => $image->id)->all();
        $hashes = $images->map(static fn (ArticleImage $image): string => $image->content_hash)->all();
        $this->get("{$path}/image")->assertOk()->assertHeader('ETag', "\"{$hashes[0]}\"");
        $this->get("{$path}/image?v={$hashes[2]}")->assertOk()->assertHeader('ETag', "\"{$hashes[2]}\"")->assertHeader('Content-Type', 'image/webp');
        $this->get("{$path}/image?v=".str_repeat('a', 64))->assertNotFound();

        // Another main picture; then the whole order.
        $this->putJson("{$path}/images/order", ['ids' => [$third]])->assertOk()->assertJsonPath('images.0.name', 'drie');
        $this->assertSame(['drie', 'een', 'twee'], $names());
        $this->putJson("{$path}/images/order", ['ids' => [$second, $first, $third]])->assertOk();
        $this->assertSame(['twee', 'een', 'drie'], $names());
        $this->putJson("{$path}/images/order", ['ids' => [$first, (string) Str::uuid7()]])->assertUnprocessable()->assertJsonValidationErrors('ids');
        $this->putJson("{$path}/images/order", ['ids' => []])->assertUnprocessable()->assertJsonValidationErrors('ids');
        $this->assertSame(['twee', 'een', 'drie'], $names());

        // Without the main picture the next one takes its place.
        $this->deleteJson("{$path}/images/{$second}")->assertNoContent();
        $this->deleteJson("{$path}/images/{$second}")->assertNotFound();
        $this->assertSame(['een', 'drie'], $names());
    }

    public function test_an_article_has_at_most_twenty_pictures_and_only_its_own_can_be_changed(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article();
        for ($number = 1; $number <= ArticleMedia::MAX_IMAGES; $number++) {
            (new ArticleImage)->forceFill(['article_id' => $article->id, 'name' => 'x', 'mime' => 'image/png', 'width' => 1, 'height' => 1, 'size_bytes' => 1, 'content_hash' => "h{$number}", 'data' => 'x', 'position' => $number])->save();
        }
        $this->postJson("/api/articles/{$article->id}/image", ['image' => $this->upload('a.png', base64_decode(self::PNG, true))])->assertUnprocessable()
            ->assertJsonPath('errors.image.0', 'Een artikel heeft hoogstens 20 afbeeldingen.');

        $other = new Article;
        $other->forceFill(['code' => 'MEDIA.3', 'name' => 'Ander', 'unit' => 'st', 'vat_rate' => 21])->save();
        $image = ArticleImage::query()->where('article_id', $article->id)->firstOrFail();
        $this->deleteJson("/api/articles/{$other->id}/images/{$image->id}")->assertNotFound();
        $this->putJson("/api/articles/{$other->id}/images/order", ['ids' => [$image->id]])->assertUnprocessable();
    }

    public function test_a_variant_without_pictures_shows_those_of_its_main_product_and_keeps_them_when_it_leaves(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $group = $this->article();
        $group->forceFill(['is_group' => true, 'options' => [['name' => 'Maat', 'values' => ['10']]]])->save();
        $variant = new Article;
        $variant->forceFill(['code' => 'MEDIA.4', 'name' => 'Variant', 'unit' => 'st', 'vat_rate' => 21, 'group_id' => $group->id, 'sub_values' => ['Maat' => '10']])->save();
        $this->postJson("/api/articles/{$group->id}/image", ['image' => $this->upload('een.png', base64_decode(self::PNG, true))])->assertOk();
        $this->postJson("/api/articles/{$group->id}/image", ['image' => $this->upload('twee.webp', base64_decode(self::WEBP, true))])->assertOk();

        $this->getJson("/api/articles/{$variant->id}/media")->assertOk()->assertJsonPath('images', [])
            ->assertJsonPath('inherited.article_id', $group->id)->assertJsonPath('inherited.images.0.name', 'een')->assertJsonPath('inherited.images.1.name', 'twee');

        (new SubItemLinks)->regroup($variant->refresh(), null);
        $this->getJson("/api/articles/{$variant->id}/media")->assertOk()->assertJsonPath('images.0.name', 'een')->assertJsonPath('images.1.name', 'twee')->assertJsonPath('inherited', null);
        $this->assertSame(2, ArticleImage::query()->where('article_id', $group->id)->count());
    }

    public function test_a_variant_that_moves_follows_its_new_main_product_or_keeps_its_photos_when_that_has_none(): void
    {
        $new = static function (string $code, ?Article $group = null): Article {
            $article = new Article;
            $article->forceFill(['code' => $code, 'name' => $code, 'unit' => 'st', 'vat_rate' => 21, 'is_group' => $group === null, 'options' => [], 'group_id' => $group?->id, 'sub_values' => $group === null ? [] : ['Maat' => $code]])->save();

            return $article;
        };
        $photo = static function (Article $article): void {
            (new ArticleImage)->forceFill(['article_id' => $article->id, 'name' => $article->code, 'mime' => 'image/png', 'width' => 1, 'height' => 1, 'size_bytes' => 1, 'content_hash' => hash('sha256', $article->code), 'data' => 'x'])->save();
        };
        $names = static fn (Article $article): array => ArticleImage::query()->where('article_id', $article->id)->pluck('name')->all();
        [$old, $bare, $full] = [$new('OUD'), $new('KAAL'), $new('VOL')];
        $photo($old);
        $photo($full);
        $links = new SubItemLinks;

        [$moved, $follows, $merged] = [$new('V1', $old), $new('V2', $old), $new('V3', $old)];
        $links->regroup($moved, $bare, 'Maat', 'V1');
        $this->assertSame(['OUD'], $names($moved));
        $links->regroup($follows, $full, 'Maat', 'V2');
        $this->assertSame([], $names($follows));
        $links->mergeGroups($bare, [$old], [$merged], [$merged->id => 'V3']);
        $this->assertSame(['OUD'], $names($merged));
    }

    public function test_something_that_is_not_a_picture_is_refused(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article();

        $this->postJson("/api/articles/{$article->id}/image", ['image' => $this->upload('x.jpg', '<?php echo 1;')])->assertUnprocessable()->assertJsonValidationErrors('image');
        $this->postJson("/api/articles/{$article->id}/image", ['image' => $this->upload('x.gif', 'GIF89a'.str_repeat("\x00", 20))])->assertUnprocessable()->assertJsonValidationErrors('image');
        $this->postJson("/api/articles/{$article->id}/image", [])->assertUnprocessable()->assertJsonValidationErrors('image');
        $big = UploadedFile::fake()->create('groot.jpg', 4000, 'image/jpeg');
        $this->postJson("/api/articles/{$article->id}/image", ['image' => $big])->assertUnprocessable()->assertJsonValidationErrors('image');
        $this->assertSame(0, ArticleImage::query()->count());
    }

    public function test_the_image_can_be_removed(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article();
        $jpeg = base64_decode(self::JPEG, true);
        $this->postJson("/api/articles/{$article->id}/image", ['image' => $this->upload('foto.jpg', $jpeg)])->assertOk();

        $this->deleteJson("/api/articles/{$article->id}/images/".ArticleImage::query()->firstOrFail()->id)->assertNoContent();

        $this->getJson("/api/articles/{$article->id}/media")->assertOk()->assertJsonPath('images', [])->assertJsonPath('inherited', null);
    }

    public function test_a_pdf_is_stored_listed_downloaded_as_attachment_and_removed(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article();
        $pdf = $this->pdf();

        $added = $this->postJson("/api/articles/{$article->id}/documents", ['document' => $this->upload('Technische fiche (v2).pdf', $pdf)]);

        $added->assertCreated()->assertJsonPath('documents.0.name', 'Technische fiche (v2).pdf')->assertJsonPath('documents.0.public', true)->assertJsonPath('documents.0.public_problem', '');
        $id = $added->json('documents.0.id');
        $this->assertIsString($id);
        $stored = ArticleDocument::query()->whereKey($id)->value('data');
        $this->assertIsString($stored);
        $this->assertStringNotContainsString('%PDF', $stored);

        $this->patchJson("/api/articles/{$article->id}/documents/{$id}", [])->assertUnprocessable()->assertJsonValidationErrors('public');

        $download = $this->get("/api/articles/{$article->id}/documents/{$id}");
        $download->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('attachment', (string) $download->headers->get('Content-Disposition'));
        $this->assertStringContainsString("default-src 'none'", (string) $download->headers->get('Content-Security-Policy'));
        $served = (string) $download->getContent();
        $this->assertStringStartsWith('%PDF-1.7', $served, 'a public PDF is the rebuilt file');
        $this->assertSame(hash('sha256', $served), ArticleDocument::query()->whereKey($id)->value('content_hash'));

        $this->deleteJson("/api/articles/{$article->id}/documents/{$id}")->assertNoContent();
        $this->assertSame(0, ArticleDocument::query()->count());
    }

    public function test_a_pdf_is_rebuilt_without_links_before_it_goes_public_and_an_unusable_one_stays_private(): void
    {
        // Melding: TAK-0311 (audit S-06): PdfCheck only screens uploads; a public PDF is rebuilt from its pages.
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article();
        $url = "/api/articles/{$article->id}/documents";
        $linked = $this->pdf('', '/Annots [<< /Type /Annot /Subtype /Link /Rect [0 0 10 10] /Border [0 0 0] >>]');
        $id = $this->postJson($url, ['document' => $this->upload('link.pdf', $linked), 'public' => false])->assertCreated()->json('documents.0.id');
        $this->assertIsString($id);

        $this->patchJson("{$url}/{$id}", ['public' => true])->assertOk()->assertJsonPath('documents.0.public', true);
        $public = app(ArticleMedia::class)->publicDocument($article->id, $id);
        $this->assertNotNull($public);
        $this->assertStringNotContainsString('/Annots', $public['bytes']);
        $this->assertStringContainsString('/Type /Page', $public['bytes']);

        $this->patchJson("{$url}/{$id}", ['public' => false])->assertOk()->assertJsonPath('documents.0.public', false);
        $this->assertNull(app(ArticleMedia::class)->publicDocument($article->id, $id));

        $tiny = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";
        $this->postJson($url, ['document' => $this->upload('leeg.pdf', $tiny)])->assertCreated();
        $bad = ArticleDocument::query()->where('name', 'leeg.pdf')->value('id');
        $this->assertIsString($bad);
        $this->patchJson("{$url}/{$bad}", ['public' => true])->assertUnprocessable()->assertJsonValidationErrors('public');
        $this->assertFalse((bool) ArticleDocument::query()->whereKey($bad)->value('public'));
    }

    public function test_a_new_pdf_is_visible_unless_the_upload_says_no_and_one_that_cannot_be_rebuilt_stays_hidden_with_the_reason(): void
    {
        // Melding: TAK-0644.
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article();
        $url = "/api/articles/{$article->id}/documents";
        $linked = $this->pdf('', '/Annots [<< /Type /Annot /Subtype /Link /Rect [0 0 10 10] /Border [0 0 0] >>]');

        $id = $this->postJson($url, ['document' => $this->upload('link.pdf', $linked)])->assertCreated()->json('documents.0.id');
        $this->assertIsString($id);
        $public = app(ArticleMedia::class)->publicDocument($article->id, $id);
        $this->assertNotNull($public);
        $this->assertStringNotContainsString('/Annots', $public['bytes']);
        // The same file again is recognised, although the stored one was rebuilt.
        $this->postJson($url, ['document' => $this->upload('weer.pdf', $linked)])->assertUnprocessable()->assertJsonValidationErrors('document');
        $this->postJson($url, ['document' => $this->upload('weer.pdf', $linked), 'public' => false])->assertUnprocessable()->assertJsonValidationErrors('document');

        $hidden = $this->postJson($url, ['document' => $this->upload('intern.pdf', $this->pdf('', '/Rotate 90 ')), 'public' => false])->assertCreated();
        $hidden->assertJsonPath('documents.1.public', false)->assertJsonPath('documents.1.public_problem', '')->assertJsonPath('documents.1.publish_pending', false);

        $tiny = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";
        $this->postJson($url, ['document' => $this->upload('leeg.pdf', $tiny)])->assertCreated()
            ->assertJsonPath('documents.2.public', false)->assertJsonPath('documents.2.public_problem', PdfRebuild::UNREADABLE);
    }

    public function test_the_pdfs_from_before_become_visible_once_and_what_was_switched_off_stays_off(): void
    {
        // Melding: TAK-0644.
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article();
        $media = app(ArticleMedia::class);
        $this->assertNull($media->addDocument($article, $this->pdf('', '/Annots [<< /Type /Annot >>]'), 'oud.pdf'));
        $this->assertNull($media->addDocument($article, $this->pdf('', '/Rotate 90 '), 'uitgezet.pdf'));
        $this->assertNull($media->addDocument($article, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n", 'kapot.pdf'));
        $this->assertNull($media->addDocument($article, $this->pdf('', '/Rotate 180 '), 'onleesbaar.pdf'));
        ArticleDocument::query()->update(['publish_pending' => true]);
        ArticleDocument::query()->where('name', 'onleesbaar.pdf')->update(['data' => 'geen versleutelde tekst']);
        $off = ArticleDocument::query()->where('name', 'uitgezet.pdf')->value('id');
        $this->assertIsString($off);
        $this->patchJson("/api/articles/{$article->id}/documents/{$off}", ['public' => false])->assertOk();

        $this->assertSame(1, app(PendingDocuments::class)->publish());
        $this->assertSame(0, app(PendingDocuments::class)->publish());

        $state = ArticleDocument::query()->orderBy('name')->get()->map(static fn (ArticleDocument $document): array => [$document->name, $document->public, $document->public_problem])->all();
        $this->assertSame([
            ['kapot.pdf', false, PdfRebuild::UNREADABLE],
            ['onleesbaar.pdf', false, ArticleMedia::NOT_FINISHED],
            ['oud.pdf', true, ''],
            ['uitgezet.pdf', false, ''],
        ], $state);
        $this->assertFalse(ArticleDocument::query()->where('publish_pending', true)->exists());
        $old = ArticleDocument::query()->where('name', 'oud.pdf')->firstOrFail();
        $this->assertStringNotContainsString('/Annots', $media->documentBytes($old));
        $published = AuditEntry::query()->where('event', 'articles.document_published')->sole();
        $this->assertEquals(['article' => $article->code, 'file' => 'oud.pdf'], $published->context);
        $this->assertSame(2, AuditEntry::query()->where('event', 'articles.document_kept_hidden')->count());
    }

    public function test_someone_who_switches_a_pdf_off_during_the_round_wins(): void
    {
        // Melding: TAK-0644.
        $article = $this->article();
        $media = app(ArticleMedia::class);
        $this->assertNull($media->addDocument($article, $this->pdf(), 'oud.pdf'));
        $document = ArticleDocument::query()->firstOrFail();
        ArticleDocument::query()->update(['public_problem' => ArticleMedia::NOT_FINISHED]);
        $media->setPublic($document, false);

        $this->assertNotNull($media->setPublic($document, true, claimed: true));
        $this->assertFalse((bool) ArticleDocument::query()->value('public'));
    }

    public function test_a_pdf_that_someone_switches_on_during_the_round_gets_no_line_as_kept_hidden(): void
    {
        // Melding: TAK-0644.
        $article = $this->article();
        $this->assertNull(app(ArticleMedia::class)->addDocument($article, $this->pdf(), 'oud.pdf'));
        ArticleDocument::query()->update(['publish_pending' => true]);
        DB::listen(static function (QueryExecuted $query): void {
            if (str_starts_with($query->sql, 'update') && $query->bindings[1] === ArticleMedia::NOT_FINISHED) {
                ArticleDocument::query()->update(['public' => true, 'public_problem' => '']);
            }
        });

        $this->assertSame(0, app(PendingDocuments::class)->publish());
        $this->assertTrue((bool) ArticleDocument::query()->value('public'));
        $this->assertSame(0, AuditEntry::query()->where('event', 'like', 'articles.document_%')->count());
    }

    public function test_a_pdf_that_someone_removes_during_the_round_gets_no_line_as_kept_hidden(): void
    {
        // Melding: TAK-0644.
        $article = $this->article();
        $this->assertNull(app(ArticleMedia::class)->addDocument($article, $this->pdf(), 'oud.pdf'));
        ArticleDocument::query()->update(['publish_pending' => true]);
        DB::listen(static function (QueryExecuted $query): void {
            if (str_starts_with($query->sql, 'update') && $query->bindings[1] === ArticleMedia::NOT_FINISHED) {
                ArticleDocument::query()->delete();
            }
        });

        $this->assertSame(0, app(PendingDocuments::class)->publish());
        $this->assertSame(0, AuditEntry::query()->where('event', 'like', 'articles.document_%')->count());
    }

    public function test_pdf_with_active_content_a_double_and_a_non_pdf_are_refused(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article();
        $url = "/api/articles/{$article->id}/documents";

        $this->postJson($url, ['document' => $this->upload('a.pdf', $this->pdf('/OpenAction << /S /JavaScript /JS (app.alert(1)) >>'))])->assertUnprocessable()->assertJsonValidationErrors('document');
        $this->postJson($url, ['document' => $this->upload('b.pdf', 'dit is geen pdf')])->assertUnprocessable()->assertJsonValidationErrors('document');
        $this->postJson($url, [])->assertUnprocessable()->assertJsonValidationErrors('document');
        $this->postJson($url, ['document' => $this->upload('c.pdf', $this->pdf())])->assertCreated();
        $this->postJson($url, ['document' => $this->upload('c2.pdf', $this->pdf())])->assertUnprocessable()->assertJsonValidationErrors('document');
    }

    public function test_a_stream_that_spells_a_forbidden_name_by_chance_is_fine(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article();
        $pdf = "%PDF-1.4\n1 0 obj\n<< /Length 9 >>\nstream\n/JS /Launch\nendstream\nendobj\n%%EOF\n";

        $this->postJson("/api/articles/{$article->id}/documents", ['document' => $this->upload('d.pdf', $pdf)])->assertCreated();
    }

    public function test_an_article_has_at_most_five_pdfs(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article();
        $url = "/api/articles/{$article->id}/documents";
        for ($number = 1; $number <= 5; $number++) {
            $this->postJson($url, ['document' => $this->upload("f{$number}.pdf", $this->pdf('', "/Rotate {$number} "))])->assertCreated();
        }

        $this->postJson($url, ['document' => $this->upload('f6.pdf', $this->pdf('', '/Rotate 6 '))])->assertUnprocessable()->assertJsonValidationErrors('document');
    }

    public function test_deleting_the_article_removes_its_media(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article();
        $jpeg = base64_decode(self::JPEG, true);
        $this->postJson("/api/articles/{$article->id}/image", ['image' => $this->upload('foto.jpg', $jpeg)])->assertOk();
        $this->postJson("/api/articles/{$article->id}/documents", ['document' => $this->upload('a.pdf', $this->pdf())])->assertCreated();

        $this->deleteJson("/api/articles/{$article->id}")->assertNoContent();

        $this->assertSame(0, ArticleImage::query()->count());
        $this->assertSame(0, ArticleDocument::query()->count());
    }
}
