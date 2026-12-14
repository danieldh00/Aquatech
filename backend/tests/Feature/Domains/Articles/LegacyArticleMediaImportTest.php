<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Articles\Media\ArticleDocument;
use App\Domains\Articles\Media\ArticleImage;
use App\Domains\Articles\Media\ArticleMedia;
use App\Domains\Settings\Settings;
use App\Domains\WorkOrders\LegacyWorkOrderImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

/** Taking the pictures and PDFs of articles over from the old app (ADR 0146), sealed with the old master key. */
final class LegacyArticleMediaImportTest extends TestCase
{
    use RefreshDatabase;

    private const string OLD_TENANT = '0193a1c2-7d4e-7f00-8a00-00000000f201';

    private const string IMAGE = '0193a1c2-7d4e-7f00-8a00-00000000d001';

    private const string DOCUMENT = '0193a1c2-7d4e-7f00-8a00-00000000d101';

    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAFklEQVQImWM0TpvJwMDAxMDAwMDAAAAOHAE29GR5owAAAABJRU5ErkJggg==';

    private const string WEBP = 'UklGRjgAAABXRUJQVlA4ICwAAADwAQCdASoCAAIAAUAmJaACdLoB+AAETAAA/u+9V/43bjDfgu/33oDeBgAAAA==';

    private string $key;

    /** @var list<string> */
    private array $articleIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->key = random_bytes(32);
        foreach (['MEDIA.1', 'MEDIA.2'] as $code) {
            $article = new Article;
            $article->forceFill(['code' => $code, 'name' => 'Artikel '.$code, 'unit' => 'st', 'vat_rate' => 21])->save();
            $this->articleIds[] = $article->id;
        }

        config(['database.legacy_schema' => 'oude_media_test']);
        DB::unprepared(<<<'SQL'
            CREATE SCHEMA oude_media_test;
            CREATE TABLE oude_media_test.tenants (id uuid primary key, slug text, environment text, parent_id uuid, created_at timestamptz);
            CREATE TABLE oude_media_test.stock_items (id uuid, tenant_id uuid, image_id uuid);
            CREATE TABLE oude_media_test.item_images (id uuid, tenant_id uuid, name text, mime text, data text, thumb text);
            CREATE TABLE oude_media_test.item_documents (id uuid, tenant_id uuid, item_id uuid, name text, content_hash text, public bigint, data text, created_at timestamptz);
            SQL);
        DB::table('oude_media_test.tenants')->insert(['id' => self::OLD_TENANT, 'slug' => 'aquatech', 'environment' => 'live', 'parent_id' => null, 'created_at' => '2026-01-01T00:00:00Z']);
        // Both articles share one picture in the old app; a third article is not here and is skipped.
        DB::table('oude_media_test.stock_items')->insert([
            ['id' => $this->articleIds[0], 'tenant_id' => self::OLD_TENANT, 'image_id' => self::IMAGE],
            ['id' => $this->articleIds[1], 'tenant_id' => self::OLD_TENANT, 'image_id' => self::IMAGE],
            ['id' => '0193a1c2-7d4e-7f00-8a00-00000000eeee', 'tenant_id' => self::OLD_TENANT, 'image_id' => self::IMAGE],
        ]);
        DB::table('oude_media_test.item_images')->insert([
            'id' => self::IMAGE, 'tenant_id' => self::OLD_TENANT, 'name' => 'sproeier', 'mime' => 'image/png',
            'data' => LegacyWorkOrderImport::sealFile((string) base64_decode(self::PNG), $this->key, self::OLD_TENANT.':artikel-afbeelding:'.self::IMAGE),
            'thumb' => LegacyWorkOrderImport::sealFile((string) base64_decode(self::WEBP), $this->key, self::OLD_TENANT.':artikel-afbeelding-klein:'.self::IMAGE),
        ]);
        $pdf = $this->pdf();
        DB::table('oude_media_test.item_documents')->insert([
            'id' => self::DOCUMENT, 'tenant_id' => self::OLD_TENANT, 'item_id' => $this->articleIds[0], 'name' => 'Handleiding.pdf',
            'content_hash' => hash('sha256', $pdf), 'public' => 1, 'created_at' => '2026-02-01T00:00:00Z',
            'data' => LegacyWorkOrderImport::sealFile($pdf, $this->key, self::OLD_TENANT.':artikel-pdf:'.self::DOCUMENT),
        ]);
    }

    /** A tiny but structurally complete PDF. */
    private function pdf(): string
    {
        return "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";
    }

    public function test_auto_waits_for_the_articles_and_the_key_then_takes_pictures_and_pdfs_over(): void
    {
        config(['database.legacy_master_key_file' => '']);
        $this->import(['--auto' => true])->assertSuccessful();
        $this->assertSame(0, ArticleImage::query()->count());

        (new Settings)->set('articlesImport', ['at' => now()->toIso8601String()]);
        $this->import(['--auto' => true])->assertSuccessful()->expectsOutputToContain('hoofdsleutel');
        $this->assertSame(0, ArticleImage::query()->count());
        $this->assertFalse((new Settings)->isStored('articleMediaImport'), 'runs again at the next start');

        $keyFile = (string) tempnam(sys_get_temp_dir(), 'sleutel');
        file_put_contents($keyFile, bin2hex($this->key));
        config(['database.legacy_master_key_file' => $keyFile]);
        $this->import(['--auto' => true])->assertSuccessful();
        unlink($keyFile);

        $this->assertSame(2, ArticleImage::query()->count(), 'every article gets its own copy of the shared picture');
        $media = app(ArticleMedia::class);
        $this->assertSame(base64_decode(self::WEBP), $media->imageOfArticle($this->articleIds[1], true)['bytes'] ?? null);
        $this->assertNotNull($media->imageOfArticle($this->articleIds[0]));
        $document = ArticleDocument::query()->sole();
        $this->assertSame([$this->articleIds[0], 'Handleiding.pdf', true], [$document->article_id, $document->name, $document->public]);
        $this->assertSame($this->pdf(), $media->documentBytes($document));
        $stored = (new Settings)->array('articleMediaImport');
        $this->assertSame([2, 1], [$stored['images'] ?? null, $stored['documents'] ?? null]);
    }

    public function test_a_second_run_adds_nothing_twice_and_keeps_a_picture_set_here(): void
    {
        $keyFile = (string) tempnam(sys_get_temp_dir(), 'sleutel');
        file_put_contents($keyFile, bin2hex($this->key));
        $this->import(['--sleutelbestand' => $keyFile])->assertSuccessful();
        $first = ArticleImage::query()->where('article_id', $this->articleIds[0])->value('content_hash');
        $this->import(['--sleutelbestand' => $keyFile])->assertSuccessful();
        unlink($keyFile);

        $this->assertSame(2, ArticleImage::query()->count());
        $this->assertSame(1, ArticleDocument::query()->count());
        $this->assertSame($first, ArticleImage::query()->where('article_id', $this->articleIds[0])->value('content_hash'));
    }

    public function test_auto_with_a_wrong_key_is_not_remembered_and_retries(): void
    {
        (new Settings)->set('articlesImport', ['at' => now()->toIso8601String()]);
        $keyFile = (string) tempnam(sys_get_temp_dir(), 'sleutel');
        file_put_contents($keyFile, bin2hex(random_bytes(32)));
        config(['database.legacy_master_key_file' => $keyFile]);
        $this->import(['--auto' => true])->assertSuccessful()->expectsOutputToContain('controleer de sleutel');
        $this->assertFalse((new Settings)->isStored('articleMediaImport'));
        $this->assertArrayHasKey('artikelmedia', (new Settings)->array('takeoverFailures'));

        file_put_contents($keyFile, bin2hex($this->key));
        $this->import(['--auto' => true])->assertSuccessful();
        unlink($keyFile);
        $this->assertTrue((new Settings)->isStored('articleMediaImport'));
        $this->assertSame(2, ArticleImage::query()->count());
    }

    public function test_a_wrong_key_reads_nothing_and_a_dry_run_saves_nothing(): void
    {
        $keyFile = (string) tempnam(sys_get_temp_dir(), 'sleutel');
        file_put_contents($keyFile, bin2hex(random_bytes(32)));
        $this->import(['--sleutelbestand' => $keyFile])->assertSuccessful();
        $this->assertSame(0, ArticleImage::query()->count() + ArticleDocument::query()->count());

        file_put_contents($keyFile, bin2hex($this->key));
        $this->import(['--sleutelbestand' => $keyFile, '--dry-run' => true])->assertSuccessful();
        unlink($keyFile);
        $this->assertSame(0, ArticleImage::query()->count() + ArticleDocument::query()->count());
    }

    /** @param  array<string, mixed>  $options */
    private function import(array $options): PendingCommand
    {
        $command = $this->artisan('artikelmedia:import-oud', $options);
        $this->assertInstanceOf(PendingCommand::class, $command);

        return $command;
    }
}
