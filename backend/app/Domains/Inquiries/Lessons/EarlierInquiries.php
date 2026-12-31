<?php

namespace App\Domains\Inquiries\Lessons;

use App\Domains\Articles\Article;
use App\Domains\Inquiries\Inquiry;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * "Eerder gehad" beside an aanvraag (ADR 0194, Melding: TAK-0627): earlier aanvragen of the same customer, about the same
 * article or with the same words, and the lessons that fit. PostgreSQL compares the words; no AI and nothing leaves the Hub.
 */
final class EarlierInquiries
{
    private const int MOST = 5;

    private const int MOST_LESSONS = 3;

    /** Words (as PostgreSQL shortens them) that are in most mails and say nothing about the question. */
    private const string COMMON = '{aanvrag,alvast,bedankt,best,bericht,dag,dank,gedaan,goed,goedemiddag,goedemorg,goedenavond,grag,groet,hallo,hartelijk,heer,hoor,jull,kunt,laat,mail,mevrouw,mvg,offert,onderwerp,vriend,vrag,weet,wet,zou}';

    public function __construct(private readonly Tenancy $tenancy) {}

    /**
     * @return array{lessons: list<array{id: string, site: string, question: string, lesson: string, uses: int}>, inquiries: list<array<string, mixed>>}
     */
    public function of(Inquiry $inquiry): array
    {
        $words = $this->words($inquiry);
        $alike = $this->alike($inquiry, $words);
        $reasons = array_fill_keys($this->sameCustomer($inquiry), 'Zelfde klant')
            + array_fill_keys($this->sameArticle($inquiry), 'Zelfde artikel')
            + array_fill_keys($alike, 'Lijkt erop');
        $reasons = array_slice($reasons, 0, self::MOST, true);

        $found = Inquiry::query()->with('lesson')->whereKey(array_keys($reasons))->get(['id', 'tenant_id', 'site', 'sequence', 'kind', 'message', 'status', 'lesson_id', 'created_at'])->keyBy('id');
        $earlier = [];
        foreach ($reasons as $id => $reason) {
            $one = $found->get($id);
            if ($one === null) {
                continue;
            }
            $earlier[] = [
                'id' => $one->id, 'number' => $one->number(), 'site' => $one->site, 'reason' => $reason, 'status_label' => Inquiry::STATUSES[$one->status] ?? $one->status,
                'excerpt' => mb_strimwidth(trim((string) preg_replace('/\s+/u', ' ', $one->message)), 0, 120, '…'), 'created_at' => $one->created_at?->toIso8601String(), 'lesson' => $one->lesson?->lesson,
            ];
        }

        return ['lessons' => $this->lessons($inquiry, $words, $alike), 'inquiries' => $earlier];
    }

    /** @return list<string> */
    private function sameCustomer(Inquiry $inquiry): array
    {
        // A mail without a sender has no address: that says nothing about who it was.
        if ($inquiry->email === '' && $inquiry->customer_id === null) {
            return [];
        }

        return self::ids(Inquiry::query()->whereKeyNot($inquiry->id)->where(static function (Builder $match) use ($inquiry): void {
            if ($inquiry->email !== '') {
                $match->whereRaw('lower(email) = lower(?)', [$inquiry->email]);
            }
            if ($inquiry->customer_id !== null) {
                $match->orWhere('customer_id', $inquiry->customer_id);
            }
        }));
    }

    /**
     * Aanvragen that name an article code which is in this one too.
     *
     * @return list<string>
     */
    private function sameArticle(Inquiry $inquiry): array
    {
        preg_match_all('/(?<![\w-])(?=[\w.\/-]*\d)[A-Z0-9][A-Z0-9.\/-]{2,39}(?<![.\/-])/i', $inquiry->message, $possible);
        $codes = array_filter(Article::query()->whereIn(DB::raw('upper(code)'), array_slice(array_unique(array_map(mb_strtoupper(...), $possible[0])), 0, 30))->pluck('code')->all(), is_string(...));
        if ($codes === []) {
            return [];
        }

        return self::ids(Inquiry::query()->whereKeyNot($inquiry->id)->where(static function (Builder $match) use ($codes): void {
            foreach ($codes as $code) {
                // The whole code: 0123-4 is another article than 0123-45.
                $match->orWhereRaw('message ~* ?', ['(?<![[:alnum:]_-])'.preg_quote($code).'(?![[:alnum:]_-])']);
            }
        }));
    }

    /**
     * @param  Builder<Inquiry>  $query
     * @return list<string>
     */
    private static function ids(Builder $query): array
    {
        return array_values(array_filter($query->orderByDesc('created_at')->limit(self::MOST)->pluck('id')->all(), is_string(...)));
    }

    /**
     * The words of the message that say something, as PostgreSQL shortens them ("sproeiers" and "sproeier" are one).
     *
     * @return list<string>
     */
    private function words(Inquiry $inquiry): array
    {
        $rows = DB::select(
            'select word from inquiries, unnest(tsvector_to_array(words)) as word where tenant_id = ? and id = ? and length(word) between 3 and 60 and word !~ ? and word <> all (?::text[])',
            [$this->tenancy->id(), $inquiry->id, '^[0-9.,:/-]+$', self::COMMON],
        );

        return self::column($rows, 'word');
    }

    /**
     * Aanvragen that share at least three words, or two of a short message. A word that few others have counts most, and one
     * that a fifth of them has says nothing.
     *
     * @param  list<string>  $words
     * @return list<string>
     */
    private function alike(Inquiry $inquiry, array $words): array
    {
        if (count($words) < 2) {
            return [];
        }
        // Each aanvraag is read once, with the words PostgreSQL keeps with it; twelve months of them is little work.
        $rows = DB::select(
            'with total as (select count(*)::numeric as n from inquiries where tenant_id = :t1),
             hits as (
                 select i.id, word, count(*) over (partition by word)::numeric as n
                 from inquiries i, unnest(tsvector_to_array(i.words)) as word
                 where i.tenant_id = :t2 and word in (select jsonb_array_elements_text(:words::jsonb))
             )
             select hits.id from hits, total
             where hits.id <> :id and hits.n <= greatest(5, total.n / 5)
             group by hits.id having count(*) >= :least
             order by sum(ln((total.n + 1) / hits.n)) desc, hits.id desc limit '.self::MOST,
            ['t1' => $this->tenancy->id(), 't2' => $this->tenancy->id(), 'words' => json_encode($words, JSON_THROW_ON_ERROR), 'id' => $inquiry->id, 'least' => count($words) <= 6 ? 2 : 3],
        );

        return self::column($rows, 'id');
    }

    /**
     * The lesson of an aanvraag that is alike, or one that shares words: two, or one when it is about the same subject.
     *
     * @param  list<string>  $words
     * @param  list<string>  $alike
     * @return list<array{id: string, site: string, question: string, lesson: string, uses: int}>
     */
    private function lessons(Inquiry $inquiry, array $words, array $alike): array
    {
        $scores = array_count_values(array_filter(Inquiry::query()->whereKey($alike)->whereNotNull('lesson_id')->pluck('lesson_id')->all(), is_string(...)));
        $rows = DB::select(
            "select l.id, count(*) + (case when l.kind = :kind then 1 else 0 end) as score
             from inquiry_lessons l, unnest(tsvector_to_array(to_tsvector('dutch', l.question || ' ' || l.lesson))) as word
             where l.tenant_id = :t and word in (select jsonb_array_elements_text(:words::jsonb)) group by l.id",
            ['kind' => $inquiry->kind, 'words' => json_encode($words, JSON_THROW_ON_ERROR), 't' => $this->tenancy->id()],
        );
        foreach ($rows as $row) {
            if ($row instanceof \stdClass && is_string($row->id) && is_numeric($row->score) && (int) $row->score >= 2) {
                $scores[$row->id] = ($scores[$row->id] ?? 0) + (int) $row->score;
            }
        }
        $lessons = InquiryLesson::query()->whereKey(array_keys($scores))->get()->all();
        usort($lessons, static fn (InquiryLesson $a, InquiryLesson $b): int => [$scores[$b->id], $b->uses] <=> [$scores[$a->id], $a->uses]);

        return array_map(static fn (InquiryLesson $lesson): array => $lesson->describe(), array_slice($lessons, 0, self::MOST_LESSONS));
    }

    /**
     * @param  array<array-key, mixed>  $rows
     * @return list<string>
     */
    private static function column(array $rows, string $name): array
    {
        $values = [];
        foreach ($rows as $row) {
            if ($row instanceof \stdClass && is_string($row->{$name})) {
                $values[] = $row->{$name};
            }
        }

        return $values;
    }
}
