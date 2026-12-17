<?php

namespace App\Domains\Push\Http;

use App\Domains\Push\PushTopic;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The user's choices for push notifications (Melding: TAK-0146): per kind on or off, and quiet hours (only what is
 * given).
 */
final class PushPreferencesRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $keys = implode(',', array_map(static fn (PushTopic $topic): string => $topic->value, PushTopic::choices()));
        $rules = [
            'topics' => ['sometimes', 'array:'.$keys],
            'quiet' => ['sometimes', 'boolean'],
        ];
        foreach (PushTopic::choices() as $topic) {
            $rules['topics.'.$topic->value] = ['sometimes', 'boolean'];
        }

        return $rules;
    }

    /**
     * @return array<string, bool>
     */
    public function topics(): array
    {
        $given = $this->input('topics');
        $topics = [];
        foreach (PushTopic::choices() as $topic) {
            if (is_array($given) && array_key_exists($topic->value, $given)) {
                $topics[$topic->value] = filter_var($given[$topic->value], FILTER_VALIDATE_BOOL);
            }
        }

        return $topics;
    }

    public function quiet(): ?bool
    {
        return $this->has('quiet') ? $this->boolean('quiet') : null;
    }
}
