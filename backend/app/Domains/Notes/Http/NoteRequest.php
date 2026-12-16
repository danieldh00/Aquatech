<?php

namespace App\Domains\Notes\Http;

use App\Domains\Notes\Note;
use App\Domains\Notes\Notes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/**
 * A new task or note (Melding: TAK-0036): kind, the text, a date for a task, and optionally a photo (at most 3 MB, the
 * browser shrinks it first) with the thumbnail made by the browser. What is inside the files is checked by Notes.
 */
final class NoteRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', 'string', Rule::in([Note::TASK, Note::NOTE])],
            'body' => ['required', 'string', 'max:2000'],
            'due_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'],
            'photo' => ['nullable', 'file', 'max:3000'],
            'thumb' => ['nullable', 'required_with:photo', 'file', 'max:'.intdiv(Notes::MAX_THUMB_BYTES, 1024)],
        ];
    }

    /** The bytes of an uploaded file, or null when it is missing or unreadable. */
    public function bytes(string $field): ?string
    {
        $file = $this->file($field);
        $bytes = $file instanceof UploadedFile ? $file->get() : false;

        return is_string($bytes) ? $bytes : null;
    }
}
