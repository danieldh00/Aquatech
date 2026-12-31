<?php

namespace App\Domains\Inquiries\Lessons;

use App\Domains\Inquiries\Inquiry;
use Illuminate\Support\Facades\DB;

/** The lessons of aanvragen (ADR 0194, Melding: TAK-0627): keeping one, and counting how often it was for an aanvraag. */
final class InquiryLessons
{
    /** Puts a new lesson with an aanvraag. The same text again is the same lesson. */
    public function learn(Inquiry $inquiry, string $question, string $lesson): Inquiry
    {
        return DB::transaction(function () use ($inquiry, $question, $lesson): Inquiry {
            $known = InquiryLesson::query()->whereRaw('lower(question) = lower(?) and lower(lesson) = lower(?)', [$question, $lesson])->first();
            if ($known === null) {
                $known = new InquiryLesson;
                $known->forceFill(['site' => $inquiry->site, 'kind' => $inquiry->kind, 'question' => $question, 'lesson' => $lesson])->save();
            }

            return $this->link($inquiry, $known->id);
        });
    }

    /** Says which lesson was for this aanvraag; null takes it away. */
    public function link(Inquiry $inquiry, ?string $lessonId): Inquiry
    {
        return DB::transaction(function () use ($inquiry, $lessonId): Inquiry {
            $locked = Inquiry::query()->whereKey($inquiry->id)->lockForUpdate()->firstOrFail();
            if ($locked->lesson_id === $lessonId) {
                return $locked;
            }
            if ($locked->lesson_id !== null) {
                InquiryLesson::query()->whereKey($locked->lesson_id)->where('uses', '>', 0)->decrement('uses');
            }
            if ($lessonId !== null) {
                InquiryLesson::query()->whereKey($lessonId)->increment('uses');
            }
            $locked->forceFill(['lesson_id' => $lessonId])->save();

            return $locked;
        });
    }
}
