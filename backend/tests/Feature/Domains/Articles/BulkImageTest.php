<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Articles\Media\ArticleImage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * One picture on several articles at once (Melding: TAK-0051).
 */
final class BulkImageTest extends TestCase
{
    use ArticleTestHelpers, RefreshDatabase;

    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAFklEQVQImWM0TpvJwMDAxMDAwMDAAAAOHAE29GR5owAAAABJRU5ErkJggg==';

    public function test_guest_401_and_without_right_403(): void
    {
        $this->postJson('/api/articles/bulk-image', [])->assertUnauthorized();
        $this->actingAs(User::factory()->withRights('nieuws.inzien')->create());
        $this->postJson('/api/articles/bulk-image', [])->assertForbidden();
    }

    public function test_the_picture_is_set_on_every_article_and_an_unknown_id_is_counted(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $first = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'A-1'])));
        $second = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'A-2'])));

        $this->post('/api/articles/bulk-image', [
            'ids' => [$first, $second, (string) Str::uuid7()],
            'image' => UploadedFile::fake()->createWithContent('foto.png', (string) base64_decode(self::PNG, true)),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('done', 2)->assertJsonPath('unknown', 1);

        $this->assertSame(2, ArticleImage::query()->whereIn('article_id', [$first, $second])->count());
        $this->assertNotNull(Article::query()->find($first));
    }

    /** Melding: TAK-0634. */
    public function test_it_becomes_the_main_picture_and_the_ones_that_are_there_stay(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'A-1'])));
        (new ArticleImage)->forceFill(['article_id' => $article, 'name' => 'oud', 'mime' => 'image/png', 'width' => 1, 'height' => 1, 'size_bytes' => 1, 'content_hash' => 'abc', 'data' => 'x'])->save();

        // The second time the picture is there already: it stays the main one.
        foreach ([1, 2] as $time) {
            $this->post('/api/articles/bulk-image', [
                'ids' => [$article],
                'image' => UploadedFile::fake()->createWithContent('foto.png', (string) base64_decode(self::PNG, true)),
            ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('done', 1);
            $this->assertSame(['foto', 'oud'], ArticleImage::inOrder()->where('article_id', $article)->pluck('name')->all(), "time {$time}");
        }
    }

    public function test_a_file_that_is_not_a_picture_is_refused(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->idOf($this->postJson('/api/articles', $this->articleInput()));

        $this->post('/api/articles/bulk-image', [
            'ids' => [$article],
            'image' => UploadedFile::fake()->createWithContent('x.png', 'geen afbeelding'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('image');
    }
}
