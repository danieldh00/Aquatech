<?php

namespace App\Domains\Notes\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Changing a task or note (Melding: TAK-0036): the text, the date of a task, or ticking it off (only what is given).
 */
final class NoteUpdateRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'body' => ['sometimes', 'required', 'string', 'max:2000'],
            'due_on' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'],
            'done' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array{body?: string, due_on?: string|null, done?: bool}
     */
    public function changes(): array
    {
        $changes = [];
        if ($this->has('body')) {
            $changes['body'] = $this->string('body')->toString();
        }
        if ($this->has('due_on')) {
            $due = $this->input('due_on');
            $changes['due_on'] = is_string($due) && $due !== '' ? $due : null;
        }
        if ($this->has('done')) {
            $changes['done'] = $this->boolean('done');
        }

        return $changes;
    }
}
