<?php

namespace App\Domains\Website\Transfer;

use App\Domains\Audit\AuditLog;
use App\Domains\Inquiries\Inquiries;
use App\Domains\Inquiries\Inquiry;
use App\Domains\Inquiries\InquiryPhoto;
use App\Domains\Inquiries\VisitorText;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use JsonException;

/**
 * Takes over what visitors asked on the website, from `website:aanvragen-exporteren` there: all or nothing. Every aanvraag has a key, so
 * running it again only adds what came in since; what is here already, with its status and notes, stays as it is. Nobody gets a mail.
 *
 * Each one is read back from the database, its photo opened with the key of this Hub, and compared with what the website sent.
 */
final class InquiriesImport
{
    public const int FORMAT = 1;

    /** In front of the key of an aanvraag from before the website: its own figures never counted those. */
    public const string OLD = 'oud-';

    /** Days in which nobody may have answered yet. What is older comes in as handled, or the number in the menu would say nothing any more. */
    private const int OPEN_DAYS = 30;

    /** @var array<string, int> The longest value of a field; what is cut off goes into the note. */
    private const array LENGTHS = ['name' => 120, 'phone' => 40, 'address' => 255];

    private const array FIELDS = ['key', 'name', 'email', 'phone', 'address', 'message', 'source', 'campaign', 'sent_at', 'dated', 'archived', 'photo'];

    public function __construct(private readonly Inquiries $inquiries, private readonly AuditLog $audit) {}

    /**
     * @param  iterable<string>  $lines
     * @return array{added: int, known: int, photos: int, lost: int} `lost`: photos that the website itself no longer had, or that are no photo
     *
     * @throws WebsiteRefused
     */
    public function read(iterable $lines): array
    {
        try {
            return DB::transaction(fn (): array => $this->readAll($lines));
        } catch (QueryException $error) {
            // Its message holds what the visitor typed, so that does not go on.
            throw new WebsiteRefused("De database weigert een aanvraag (fout {$error->getCode()}). Er is niets overgenomen.");
        }
    }

    /**
     * @param  iterable<string>  $lines
     * @return array{added: int, known: int, photos: int, lost: int}
     */
    private function readAll(iterable $lines): array
    {
        $result = ['added' => 0, 'known' => 0, 'photos' => 0, 'lost' => 0];
        $sums = [];
        $started = false;
        $tail = null;
        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }
            $entry = self::decode($line);
            if ($tail !== null) {
                throw self::damaged();
            }
            if (! $started) {
                if (($entry['format'] ?? null) !== self::FORMAT || ($entry['site'] ?? null) !== Inquiry::SERVICE || ($entry['kind'] ?? null) !== 'aanvragen') {
                    throw new WebsiteRefused('Dit zijn geen aanvragen van de website, of de website heeft een andere versie. Er is niets overgenomen.');
                }
                $started = true;
            } elseif (isset($entry['count'], $entry['sum'])) {
                $tail = $entry;
            } else {
                $row = $entry['request'] ?? null;
                if (! is_array($row) || array_keys($row) !== self::FIELDS) {
                    throw new WebsiteRefused('De website stuurt iets wat deze Hub niet kent. Werk allebei bij en probeer het opnieuw. Er is niets overgenomen.');
                }
                $sums[] = hash('sha256', json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
                $this->keep($row, $entry['content'] ?? null, $result);
            }
        }
        // The tail is missing when the other side stopped halfway.
        if ($tail === null || $tail['count'] !== count($sums) || $tail['sum'] !== WebsiteImport::sum($sums)) {
            throw new WebsiteRefused('De aanvragen van de website zijn niet compleet. Er is niets overgenomen.');
        }
        $this->audit->record('website.inquiries_imported', null, $result);

        return $result;
    }

    /**
     * @param  array<array-key, mixed>  $row
     * @param  array{added: int, known: int, photos: int, lost: int}  $result
     */
    private function keep(array $row, mixed $content, array &$result): void
    {
        $text = static fn (string $field): string => is_string($row[$field]) ? $row[$field] : throw self::damaged();
        $key = $text('key');
        if (preg_match('/^[A-Za-z0-9-]{1,64}$/D', $key) !== 1 || preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/D', $text('sent_at')) !== 1) {
            throw self::damaged();
        }
        $sent = CarbonImmutable::parse($text('sent_at'));
        $photo = $content === null ? null : (is_string($content) ? base64_decode($content, true) : false);
        if ($photo === false || ($photo !== null && hash('sha256', $photo) !== $row['photo'])) {
            throw self::damaged();
        }
        $fields = ['message' => VisitorText::text($text('message')), 'email' => mb_strtolower(VisitorText::line($text('email'), 254))];
        $notes = [];
        foreach (self::LENGTHS as $field => $length) {
            $fields[$field] = VisitorText::line($text($field), $length);
            $whole = VisitorText::line($text($field), PHP_INT_MAX);
            if ($whole !== $fields[$field]) {
                $notes[] = "Volledig zoals ingevuld: {$whole}";
            }
        }
        $origin = ['source' => $row['source'] === null ? null : $text('source'), 'campaign' => $row['campaign'] === null ? null : $text('campaign')];
        $inquiry = $this->inquiries->receiveOnce(Inquiry::SERVICE, $key, ['kind' => 'aanvraag', 'reference' => '', ...$fields, ...$origin], $sent, $photo);
        if (! $inquiry->wasRecentlyCreated) {
            $result['known']++;

            return;
        }
        $isPhoto = $photo !== null && InquiryPhoto::typeOf($photo) !== null;
        if ($row['photo'] !== null && ! $isPhoto) {
            $notes[] = 'De foto bij deze aanvraag was op de website niet meer te openen.';
            $result['lost']++;
        }
        if ($row['dated'] !== true) {
            $notes[] = 'De website wist niet meer wanneer deze aanvraag binnenkwam. De datum is die van de aanvraag ervoor.';
        }
        if ($row['archived'] === true) {
            $notes[] = 'Stond op de website in het archief.';
        }
        $isOpen = $row['archived'] !== true && ! str_starts_with($key, self::OLD) && $sent->isAfter(CarbonImmutable::now()->subDays(self::OPEN_DAYS));
        $inquiry->forceFill(['note' => implode("\n", $notes), 'status' => $isOpen ? Inquiry::NEW : Inquiry::CLOSED, 'closed_at' => $isOpen ? null : CarbonImmutable::now()])->save();

        $stored = Inquiry::query()->with('photo')->findOrFail($inquiry->id);
        $same = $stored->only(array_keys($fields + $origin)) == $fields + $origin && $stored->created_at?->equalTo($sent) === true;
        if (! $same || ($isPhoto && $stored->photo?->bytes() !== $photo)) {
            throw new WebsiteRefused('Een aanvraag is na het opslaan niet gelijk aan die van de website. Er is niets overgenomen.');
        }
        $result['added']++;
        $result['photos'] += $isPhoto ? 1 : 0;
    }

    /** @return array<array-key, mixed> */
    private static function decode(string $line): array
    {
        try {
            $entry = json_decode($line, true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw self::damaged();
        }

        return is_array($entry) ? $entry : throw self::damaged();
    }

    private static function damaged(): WebsiteRefused
    {
        return new WebsiteRefused('De aanvragen van de website zijn beschadigd. Er is niets overgenomen.');
    }
}
