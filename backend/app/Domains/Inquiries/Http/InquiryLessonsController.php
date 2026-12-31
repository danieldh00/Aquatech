<?php

namespace App\Domains\Inquiries\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Inquiries\Inquiries;
use App\Domains\Inquiries\Inquiry;
use App\Domains\Inquiries\Lessons\EarlierInquiries;
use App\Domains\Inquiries\Lessons\InquiryLesson;
use App\Domains\Inquiries\Lessons\InquiryLessons;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** "Eerder gehad" and "Geleerd" (ADR 0194): what came up before, and the lessons. */
final class InquiryLessonsController
{
    /** More than staff will ever read; the least used ones fall off the list. */
    private const int MOST = 500;

    public function __construct(private readonly InquiryLessons $lessons, private readonly AuditLog $audit) {}

    public function earlier(Inquiry $inquiry, EarlierInquiries $earlier): JsonResponse
    {
        return new JsonResponse($earlier->of($inquiry), 200, ['Cache-Control' => 'no-store']);
    }

    public function learn(InquiryLessonRequest $request, Inquiry $inquiry): JsonResponse
    {
        return new JsonResponse(['inquiry' => Inquiries::describe($this->lessons->learn($inquiry, trim($request->string('question')->toString()), trim($request->string('lesson')->toString())))]);
    }

    /** A lesson that is there already was for this aanvraag too. */
    public function link(Inquiry $inquiry, InquiryLesson $lesson): JsonResponse
    {
        return new JsonResponse(['inquiry' => Inquiries::describe($this->lessons->link($inquiry, $lesson->id))]);
    }

    public function unlink(Inquiry $inquiry): JsonResponse
    {
        return new JsonResponse(['inquiry' => Inquiries::describe($this->lessons->link($inquiry, null))]);
    }

    public function index(): JsonResponse
    {
        $lessons = [];
        foreach (InquiryLesson::query()->orderByDesc('uses')->orderBy('question')->limit(self::MOST)->get() as $lesson) {
            $lessons[] = $lesson->describe();
        }

        return new JsonResponse(['items' => $lessons]);
    }

    public function update(InquiryLessonRequest $request, InquiryLesson $lesson): JsonResponse
    {
        $lesson->forceFill(['question' => trim($request->string('question')->toString()), 'lesson' => trim($request->string('lesson')->toString())])->save();

        return new JsonResponse(['lesson' => $lesson->describe()]);
    }

    public function destroy(Request $request, InquiryLesson $lesson): JsonResponse
    {
        $lesson->delete();
        $this->audit->record('aanvraag_les_verwijderd', $request->user()?->id, ['question' => $lesson->question]);

        return new JsonResponse(['ok' => true]);
    }
}
