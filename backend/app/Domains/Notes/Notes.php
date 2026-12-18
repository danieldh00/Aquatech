<?php

namespace App\Domains\Notes;

use App\Domains\Articles\Media\ImageCleaner;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Own tasks and notes of a staff member (Melding: TAK-0036). Only the author reads, changes or deletes them; a note of
 * someone else is "not found". A photo is checked on its content, stripped of its metadata and kept encrypted, like the
 * photos of a work order; the browser shrinks it and makes the thumbnail.
 */
final class Notes
{
    /** At most this many tasks and notes per user, so the list on the phone stays short. */
    public const int MAX_PER_USER = 500;

    /** Ticked-off items shown under "Afgerond". */
    public const int DONE_SHOWN = 30;

    public const int MAX_THUMB_BYTES = 300_000;

    public const int MAX_THUMB_SIDE = 1024;

    /**
     * The open items of the user (tasks with a date first, by date), then the last ticked-off ones.
     *
     * @return array{open: list<array<string, mixed>>, done: list<array<string, mixed>>}
     */
    public function list(User $user): array
    {
        $open = Note::query()->where('user_id', $user->id)->whereNull('done_at')
            ->orderByRaw('due_on IS NULL')->orderBy('due_on')->orderByDesc('created_at')->orderByDesc('id')
            ->limit(self::MAX_PER_USER)->get(Note::DESCRIPTION);
        $done = Note::query()->where('user_id', $user->id)->whereNotNull('done_at')
            ->orderByDesc('done_at')->orderByDesc('id')->limit(self::DONE_SHOWN)->get(Note::DESCRIPTION);

        return [
            'open' => array_values($open->map(fn (Note $note): array => self::describe($note))->all()),
            'done' => array_values($done->map(fn (Note $note): array => self::describe($note))->all()),
        ];
    }

    /**
     * Adds a task or note, with an optional photo and thumbnail.
     *
     * @throws ValidationException when the photo or thumbnail is not a valid picture
     * @throws NoteLimit when the user has the maximum number of items
     */
    public function add(User $user, string $kind, string $body, ?string $dueOn, ?string $photoBytes, ?string $thumbBytes): Note
    {
        $photo = null;
        $thumb = null;
        if ($photoBytes !== null) {
            $photo = ImageCleaner::clean($photoBytes);
            if ($photo === null) {
                throw ValidationException::withMessages(['photo' => 'Dit is geen geldige foto (JPEG, PNG of WebP).']);
            }
            $thumb = $thumbBytes !== null && strlen($thumbBytes) <= self::MAX_THUMB_BYTES ? ImageCleaner::clean($thumbBytes) : null;
            if ($thumb === null || $thumb['width'] > self::MAX_THUMB_SIDE || $thumb['height'] > self::MAX_THUMB_SIDE) {
                throw ValidationException::withMessages(['thumb' => 'De verkleinde foto ontbreekt of is te groot.']);
            }
        }

        return DB::transaction(function () use ($user, $kind, $body, $dueOn, $photo, $thumb): Note {
            // The lock on the user makes the limit hold for two saves at the same time.
            User::query()->whereKey($user->id)->lockForUpdate()->first(['id']);
            if (Note::query()->where('user_id', $user->id)->count() >= self::MAX_PER_USER) {
                throw new NoteLimit('Je hebt al '.self::MAX_PER_USER.' taken en notities. Verwijder eerst wat je niet meer nodig hebt.');
            }
            $note = new Note;
            $note->forceFill([
                'user_id' => $user->id,
                'kind' => $kind === Note::TASK ? Note::TASK : Note::NOTE,
                'body' => mb_substr(trim($body), 0, 2000),
                'due_on' => $kind === Note::TASK ? $dueOn : null,
                'photo_mime' => $photo['mime'] ?? null,
                'photo' => $photo === null ? null : Crypt::encryptString($photo['bytes']),
                'photo_thumb' => $thumb === null ? null : Crypt::encryptString($thumb['bytes']),
            ])->save();

            return $note;
        });
    }

    /** The user's own item, or null (also for an item of someone else). */
    public function find(User $user, string $id): ?Note
    {
        return Note::query()->where('user_id', $user->id)->whereKey($id)->first(Note::DESCRIPTION);
    }

    /**
     * Changes the text, the date or whether it is done (only what is given).
     *
     * @param  array{body?: string, due_on?: string|null, done?: bool}  $changes
     */
    public function update(Note $note, array $changes): Note
    {
        if (array_key_exists('body', $changes)) {
            $note->body = mb_substr(trim($changes['body']), 0, 2000);
        }
        if (array_key_exists('due_on', $changes) && $note->kind === Note::TASK) {
            $note->due_on = $changes['due_on'] === null ? null : CarbonImmutable::parse($changes['due_on']);
        }
        if (array_key_exists('done', $changes)) {
            $note->done_at = $changes['done'] ? ($note->done_at ?? CarbonImmutable::now()) : null;
        }
        $note->save();

        return $note;
    }

    public function delete(Note $note): void
    {
        Note::query()->whereKey($note->id)->delete();
    }

    /**
     * The photo or its thumbnail, decrypted; null when the item has none.
     *
     * @return array{bytes: string, mime: string}|null
     */
    public function photo(User $user, string $id, bool $thumb): ?array
    {
        $note = Note::query()->where('user_id', $user->id)->whereKey($id)->first(['id', 'photo_mime', $thumb ? 'photo_thumb' : 'photo']);
        $sealed = $note === null ? null : ($thumb ? $note->photo_thumb : $note->photo);
        if ($note === null || $sealed === null) {
            return null;
        }
        $bytes = Crypt::decryptString($sealed);
        $info = @getimagesizefromstring($bytes);

        return ['bytes' => $bytes, 'mime' => $info !== false ? $info['mime'] : (string) $note->photo_mime];
    }

    /**
     * An item for the API, without the picture bytes.
     *
     * @return array<string, mixed>
     */
    public static function describe(Note $note): array
    {
        return [
            'id' => $note->id,
            'kind' => $note->kind,
            'body' => $note->body,
            'due_on' => $note->due_on?->toDateString(),
            'done_at' => $note->done_at?->toIso8601String(),
            'has_photo' => $note->photo_mime !== null,
            'created_at' => $note->created_at?->toIso8601String(),
        ];
    }
}
