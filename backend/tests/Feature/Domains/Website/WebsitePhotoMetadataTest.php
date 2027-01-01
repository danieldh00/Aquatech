<?php

namespace Tests\Feature\Domains\Website;

use App\Domains\Website\Images\PhotoMetadata;
use App\Domains\Website\Models\Page;
use App\Domains\Website\Models\Project;
use App\Domains\Website\Models\SiteFile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/** A photo comes on the site without the place where it was made (Melding: TAK-0635). */
final class WebsitePhotoMetadataTest extends TestCase
{
    use RefreshDatabase;

    /** 16 by 8 pixels, all with a place and with "Telefoon 9" as the phone. The JPEG lies on its side and has a second picture after it. */
    private const string JPEG = '/9j/4AAQSkZJRgABAQAAAQABAAD/4QCsRXhpZgAATU0AKgAAAAgAAwEQAAIAAAALAAAAMgESAAMAAAABAAYAAIglAAQAAAABAAAAPgAAAABUZWxlZm9vbiA5AAAABAABAAIAAAACTgAAAAACAAUAAAADAAAAdAADAAIAAAACRQAAAAAEAAUAAAADAAAAjAAAAAAAAAA0AAAAAQAAAAwAAAABAAAAHgAAAAEAAAAFAAAAAQAAADoAAAABAAAAAQAAAAH//gAMVGVsZWZvb24gOf/bAEMAKBweIx4ZKCMhIy0rKDA8ZEE8Nzc8e1hdSWSRgJmWj4CMiqC05sOgqtqtiozI/8va7vX///+bwf////r/5v3/+P/AAAsIAAgAEAEBEQD/xAAfAAABBQEBAQEBAQAAAAAAAAAAAQIDBAUGBwgJCgv/xAC1EAACAQMDAgQDBQUEBAAAAX0BAgMABBEFEiExQQYTUWEHInEUMoGRoQgjQrHBFVLR8CQzYnKCCQoWFxgZGiUmJygpKjQ1Njc4OTpDREVGR0hJSlNUVVZXWFlaY2RlZmdoaWpzdHV2d3h5eoOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4eLj5OXm5+jp6vHy8/T19vf4+fr/2gAIAQEAAD8AFtoLcfvnVTjOO/5daDc5XbbREEj7zjp+Ff/Z/9j/4VRlbGVmb29uIDkgc2Vjb25kIHBpY3R1cmX/2Q==';

    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAABAAAAAICAAAAADVHSBLAAAAEHRFWHRNb2RlbABUZWxlZm9vbiA5JU/O/AAAAKRlWElmTU0AKgAAAAgAAwEQAAIAAAALAAAAMgESAAMAAAABAAYAAIglAAQAAAABAAAAPgAAAABUZWxlZm9vbiA5AAAABAABAAIAAAACTgAAAAACAAUAAAADAAAAdAADAAIAAAACRQAAAAAEAAUAAAADAAAAjAAAAAAAAAA0AAAAAQAAAAwAAAABAAAAHgAAAAEAAAAFAAAAAQAAADoAAAABAAAAAQAAAAHcTK7vAAAAI0lEQVR4nGNk4EUFjPJoAiyEBORRBeRRVcijaIHRjDfRDAUA89wIC6kFmrgAAAAASUVORK5CYII=';

    private const string WEBP = 'UklGRgABAABXRUJQVlA4WAoAAAAMAAAADwAABwAAVlA4TBsAAAAvD8ABAM1lRP8DRNo2MzAN86/06DwiJgDX7gAARVhJRqQAAABNTQAqAAAACAADARAAAgAAAAsAAAAyARIAAwAAAAEABgAAiCUABAAAAAEAAAA+AAAAAFRlbGVmb29uIDkAAAAEAAEAAgAAAAJOAAAAAAIABQAAAAMAAAB0AAMAAgAAAAJFAAAAAAQABQAAAAMAAACMAAAAAAAAADQAAAABAAAADAAAAAEAAAAeAAAAAQAAAAUAAAABAAAAOgAAAAEAAAABAAAAAVhNUCARAAAAPHg+VGVsZWZvb24gOTwveD4A';

    /** @return array<string, array{string, string}> */
    public static function photos(): array
    {
        return ['jpg' => ['jpg', self::JPEG], 'png' => ['png', self::PNG], 'webp' => ['webp', self::WEBP]];
    }

    #[DataProvider('photos')]
    public function test_an_upload_takes_out_where_and_with_what_it_was_made(string $kind, string $photo): void
    {
        $this->signIn();
        $this->assertStringContainsString('Telefoon 9', $this->bytes($photo));
        $path = $this->upload($this->file($kind, $photo))->assertCreated()->json('path');
        $file = (string) $this->get('http://localhost/storage/'.(is_string($path) ? $path : ''))->assertOk()->getContent();
        $this->assertStringNotContainsString('Telefoon', $file);
        $size = getimagesizefromstring($file);
        $this->assertIsArray($size);
        $this->assertSame([16, 8], [$size[0], $size[1]]);
    }

    public function test_the_picture_itself_stays_as_it_is(): void
    {
        $jpeg = $this->bytes(self::JPEG);
        $clean = (string) PhotoMetadata::remove($jpeg);
        // Only how the phone was held is left of what it wrote.
        $this->assertStringContainsString("Exif\0\0MM\0*\0\0\0\x08\0\x01\x01\x12\0\x03\0\0\0\x01\0\x06\0\0\0\0\0\0", $clean);
        $this->assertStringStartsWith("\xFF\xD8\xFF\xE0\0\x10JFIF", $clean);
        $tables = (int) strpos($jpeg, "\xFF\xDB");
        $this->assertTrue(str_ends_with($clean, substr($jpeg, $tables, (int) strpos($jpeg, "\xFF\xD9") + 2 - $tables)));

        $png = $this->bytes(self::PNG);
        $cleanPng = (string) PhotoMetadata::remove($png);
        $this->assertTrue(str_ends_with($cleanPng, substr($png, (int) strpos($png, 'IDAT') - 4)));

        $webp = (string) PhotoMetadata::remove($this->bytes(self::WEBP));
        $this->assertSame(pack('V', strlen($webp) - 8), substr($webp, 4, 4));
        // It says itself that it has no such parts any more.
        $this->assertSame("VP8X\x0A\0\0\0\0", substr($webp, 12, 9));

        foreach ([$clean, $cleanPng, $webp, 'GIF89a, or anything else'] as $done) {
            $this->assertSame($done, PhotoMetadata::remove($done));
        }
    }

    /** Whatever is in the file: this ends soon, and nothing that it does not understand gets through. */
    #[DataProvider('photos')]
    public function test_a_damaged_photo_is_refused(string $kind, string $photo): void
    {
        $bytes = $this->bytes($photo);
        for ($length = 13; $length < strlen($bytes); $length += 7) {
            $this->assertStringNotContainsString('Telefoon', (string) PhotoMetadata::remove(substr($bytes, 0, $length)));
        }
        mt_srand(1);
        for ($i = 0; $i < 300; $i++) {
            $broken = $bytes;
            $broken[mt_rand(12, strlen($bytes) - 1)] = chr(mt_rand(0, 255));
            $this->assertLessThanOrEqual(strlen($bytes) + 1, strlen((string) PhotoMetadata::remove($broken)));
        }

        $this->signIn();
        $this->upload($this->file($kind, base64_encode(substr($bytes, 0, 60))))->assertStatus(422);
        $this->assertSame(0, SiteFile::query()->count());
    }

    public function test_a_photo_is_not_pasted_into_a_text_but_an_old_one_may_stay(): void
    {
        $this->signIn();
        $new = '<p><img src="data:image/jpeg;base64,'.self::JPEG.'"></p>';
        $old = '<p>Tekst <img src="data:image/png;base64,'.self::PNG.'"></p>';
        $project = Project::query()->create(['title' => 'Tuin', 'slug' => 'tuin', 'text1' => $old]);
        $photo = $project->photos()->create(['image' => 'images/niet-meer-hier.png', 'text' => $old]);
        $url = "http://localhost/api/website/content/projecten/{$project->id}";
        $photos = [['id' => $photo->id, 'image' => $photo->image, 'text' => $old]];
        $this->putJson($url, ['title' => 'Tuin', 'slug' => 'tuin', 'text1' => $old.'<p>Meer</p>', 'photos' => $photos])->assertOk();
        $this->assertStringEndsWith('<p>Meer</p>', $project->refresh()->text1 ?? '');
        $this->assertSame($old, $photo->refresh()->text);
        foreach ([$new, str_replace('data:image', 'DATA:image', $new), str_replace('data:image', "data:\nimage", $new)] as $text) {
            $this->putJson($url, ['title' => 'Tuin', 'slug' => 'tuin', 'text1' => $old.$text, 'photos' => [['image' => $photo->image, 'text' => $text]]])
                ->assertStatus(422)->assertJsonValidationErrors(['text1', 'photos.0.text']);
        }
    }

    /** @return TestResponse<Response> */
    private function upload(UploadedFile $photo): TestResponse
    {
        return $this->post('http://localhost/api/website/images', ['photo' => $photo], ['Accept' => 'application/json']);
    }

    private function signIn(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        Page::query()->create(['name' => 'index']);
    }

    private function bytes(string $photo): string
    {
        return (string) base64_decode($photo, true);
    }

    /** Not a fake of Laravel: that one tells the kind of file by its name. */
    private function file(string $kind, string $photo): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'foto');
        file_put_contents($path, $this->bytes($photo));

        return new UploadedFile($path, "tuin.{$kind}", test: true);
    }
}
