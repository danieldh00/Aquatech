<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Articles\Media\ArticleDocument;
use App\Domains\Articles\Media\ArticleImage;
use App\Domains\Articles\Media\ArticleMedia;
use App\Domains\Articles\Media\PictureSize;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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
        $this->getJson("/api/articles/{$id}/documents/{$id}")->assertUnauthorized();

        $this->actingAs(User::factory()->withRights('nieuws.inzien')->create());
        $this->getJson("/api/articles/{$id}/media")->assertForbidden();
        $this->postJson("/api/articles/{$id}/image", [])->assertForbidden();
        $this->postJson("/api/articles/{$id}/documents", [])->assertForbidden();
        $this->deleteJson("/api/articles/{$id}/image")->assertForbidden();
    }

    public function test_unknown_article_and_unknown_document_are_404(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article();
        $unknown = (string) Str::uuid7();

        $this->getJson("/api/articles/{$unknown}/media")->assertNotFound();
        $this->getJson("/api/articles/{$unknown}/image")->assertNotFound();
        $this->deleteJson("/api/articles/{$unknown}/image")->assertNotFound();
        $this->getJson("/api/articles/{$article->id}/image")->assertNotFound();
        $this->deleteJson("/api/articles/{$article->id}/image")->assertNotFound();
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

        $answer->assertOk()->assertJsonPath('image.mime', 'image/jpeg')->assertJsonPath('image.width', 2)->assertJsonPath('image.height', 2)->assertJsonPath('image.name', 'foto');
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

        $this->postJson("/api/articles/{$article->id}/image", ['image' => $this->upload('a.png', $withText)])->assertOk()->assertJsonPath('image.mime', 'image/png');
        $body = $this->get("/api/articles/{$article->id}/image")->getContent();
        $this->assertIsString($body);
        $this->assertStringNotContainsString('verborgen', $body);

        // A second upload replaces the first: still one picture.
        $webp = base64_decode(self::WEBP, true);
        $this->postJson("/api/articles/{$article->id}/image", ['image' => $this->upload('b.webp', $webp)])->assertOk()->assertJsonPath('image.mime', 'image/webp');
        $this->assertSame(1, ArticleImage::query()->where('article_id', $article->id)->count());
    }

    public function test_a_small_picture_comes_along_is_listed_as_pending_and_served_small(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article();
        $jpeg = base64_decode(self::JPEG, true);
        $webp = base64_decode(self::WEBP, true);

        // Without a small picture the article is pending.
        $this->postJson("/api/articles/{$article->id}/image", ['image' => $this->upload('foto.jpg', $jpeg)])->assertOk()->assertJsonPath('image.has_thumb', false);
        $this->getJson('/api/articles/image-thumbs')->assertOk()->assertJsonPath('pending', 1)->assertJsonPath('ids.0', $article->id)->assertJsonPath('next', null);
        $this->getJson('/api/articles/image-thumbs?after='.$article->id)->assertOk()->assertJsonCount(0, 'ids');
        $this->getJson('/api/articles/image-thumbs?after=abc')->assertOk();

        // The browser delivers it afterwards; PNG is no small picture.
        $this->putJson("/api/articles/{$article->id}/image/thumb", ['thumb' => $this->upload('t.png', base64_decode(self::PNG, true))])->assertUnprocessable()->assertJsonValidationErrors('thumb');
        $this->putJson("/api/articles/{$article->id}/image/thumb", [])->assertUnprocessable()->assertJsonValidationErrors('thumb');
        $this->putJson("/api/articles/{$article->id}/image/thumb", ['thumb' => $this->upload('t.webp', $webp)])->assertOk()->assertJsonPath('image.has_thumb', true);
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

        // The same picture again keeps the small one; a different picture drops it; a new upload may bring its own.
        $this->postJson("/api/articles/{$article->id}/image", ['image' => $this->upload('foto.jpg', $jpeg)])->assertOk()->assertJsonPath('image.has_thumb', true);
        $this->postJson("/api/articles/{$article->id}/image", ['image' => $this->upload('b.webp', $webp)])->assertOk()->assertJsonPath('image.has_thumb', false);
        $this->postJson("/api/articles/{$article->id}/image", ['image' => $this->upload('foto.jpg', $jpeg), 'thumb' => $this->upload('t.webp', $webp)])->assertOk()->assertJsonPath('image.has_thumb', true);
        $this->assertStringEndsNotWith('-middel', $media->imageOfArticle($article->id, PictureSize::Medium)['hash'] ?? '');
        // A broken small picture is skipped; the picture itself counts.
        $this->postJson("/api/articles/{$article->id}/image", ['image' => $this->upload('c.webp', $webp), 'thumb' => $this->upload('t.webp', 'geen plaatje')])->assertOk()->assertJsonPath('image.has_thumb', false);
        // Without a picture there is nothing to attach it to.
        $other = new Article;
        $other->forceFill(['code' => 'MEDIA.2', 'name' => 'Leeg', 'unit' => 'st', 'vat_rate' => 21])->save();
        $this->putJson("/api/articles/{$other->id}/image/thumb", ['thumb' => $this->upload('t.webp', $webp)])->assertUnprocessable();
    }

    public function test_smaller_versions_of_a_replaced_picture_are_refused(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article();
        $webp = base64_decode(self::WEBP, true);
        $path = "/api/articles/{$article->id}/image";
        $old = $this->postJson($path, ['image' => $this->upload('a.jpg', base64_decode(self::JPEG, true))])->assertOk()->json('image.hash');
        $new = $this->postJson($path, ['image' => $this->upload('b.webp', $webp)])->assertOk()->json('image.hash');

        $this->putJson("{$path}/thumb", ['thumb' => $this->upload('t.webp', $webp), 'hash' => $old])->assertUnprocessable()->assertJsonValidationErrors('thumb');
        $this->getJson("/api/articles/{$article->id}/media")->assertOk()->assertJsonPath('image.has_thumb', false);
        $this->putJson("{$path}/thumb", ['thumb' => $this->upload('t.webp', $webp), 'hash' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('hash');
        $this->putJson("{$path}/thumb", ['thumb' => $this->upload('t.webp', $webp), 'hash' => $new])->assertOk()->assertJsonPath('image.has_thumb', true);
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

        $this->deleteJson("/api/articles/{$article->id}/image")->assertNoContent();

        $this->getJson("/api/articles/{$article->id}/media")->assertOk()->assertJsonPath('image', null);
    }

    public function test_a_pdf_is_stored_listed_downloaded_as_attachment_and_removed(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article();
        $pdf = $this->pdf();

        $added = $this->postJson("/api/articles/{$article->id}/documents", ['document' => $this->upload('Technische fiche (v2).pdf', $pdf)]);

        $added->assertCreated()->assertJsonPath('documents.0.name', 'Technische fiche (v2).pdf')->assertJsonPath('documents.0.public', false)->assertJsonPath('documents.0.size_bytes', strlen($pdf));
        $id = $added->json('documents.0.id');
        $this->assertIsString($id);
        $stored = ArticleDocument::query()->whereKey($id)->value('data');
        $this->assertIsString($stored);
        $this->assertStringNotContainsString('%PDF', $stored);

        $this->patchJson("/api/articles/{$article->id}/documents/{$id}", ['public' => true])->assertOk()->assertJsonPath('documents.0.public', true);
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
        $id = $this->postJson($url, ['document' => $this->upload('link.pdf', $linked)])->assertCreated()->json('documents.0.id');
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
            $this->postJson($url, ['document' => $this->upload("f{$number}.pdf", $this->pdf("/N {$number}"))])->assertCreated();
        }

        $this->postJson($url, ['document' => $this->upload('f6.pdf', $this->pdf('/N 6'))])->assertUnprocessable()->assertJsonValidationErrors('document');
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
