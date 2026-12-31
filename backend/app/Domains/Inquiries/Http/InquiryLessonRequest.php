<?php

namespace App\Domains\Inquiries\Http;

use App\Domains\Inquiries\Inquiry;
use App\Domains\Inquiries\Lessons\LessonText;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/** The text of a lesson. With an aanvraag it may not name that customer. */
final class InquiryLessonRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $inquiry = $this->route('inquiry');
        $nobody = static function (string $attribute, mixed $value, Closure $fail) use ($inquiry): void {
            $problem = is_string($value) ? LessonText::problem($value, $inquiry instanceof Inquiry ? $inquiry : null) : null;
            if ($problem !== null) {
                $fail($problem);
            }
        };

        return [
            'question' => ['required', 'string', 'max:150', 'not_regex:/[\x00-\x1F\x7F]/', $nobody],
            'lesson' => ['required', 'string', 'max:300', 'not_regex:/[\x00-\x1F\x7F]/', $nobody],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['question' => 'vraag', 'lesson' => 'les'];
    }
}
