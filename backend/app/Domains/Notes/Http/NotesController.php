<?php

namespace App\Domains\Notes\Http;

use App\Domains\Notes\Notes;
use App\Models\User;
use App\Support\Http\Idempotency;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Own tasks and notes in the mobile app (Melding: TAK-0036): list, add, change, delete and the photo (`?thumb=1` for
 * the thumbnail). Every route works on the signed-in user's own items only; another user's item is a 404.
 */
final class NotesController
{
    public function __construct(private readonly Notes $notes) {}

    /** GET /api/notes */
    public function index(Request $request): JsonResponse
    {
        return new JsonResponse($this->notes->list($this->actor($request)), 200, ['Cache-Control' => 'no-store']);
    }

    /** POST /api/notes; with an `Idempotency-Key` a repeated save returns the first item (Melding: TAK-0147). */
    public function store(NoteRequest $request): JsonResponse
    {
        $due = $request->input('due_on');
        $actor = $this->actor($request);
        $kind = $request->string('kind')->toString();
        $body = $request->string('body')->toString();
        $dueOn = is_string($due) && $due !== '' ? $due : null;
        $photo = $request->bytes('photo');
        $thumb = $request->bytes('thumb');
        $fingerprint = hash('sha256', implode('|', [$kind, $body, $dueOn ?? '', $photo === null ? '' : hash('sha256', $photo)]));

        return Idempotency::once($request, 'notes.store', $actor->id, $fingerprint, function () use ($actor, $kind, $body, $dueOn, $photo, $thumb): JsonResponse {
            $note = $this->notes->add($actor, $kind, $body, $dueOn, $photo, $thumb);

            return new JsonResponse(Notes::describe($note), 201);
        });
    }

    /** PATCH /api/notes/{note} */
    public function update(NoteUpdateRequest $request, string $note): JsonResponse
    {
        $found = $this->notes->find($this->actor($request), $note);
        abort_if($found === null, 404);

        return new JsonResponse(Notes::describe($this->notes->update($found, $request->changes())));
    }

    /** DELETE /api/notes/{note} */
    public function destroy(Request $request, string $note): Response
    {
        $found = $this->notes->find($this->actor($request), $note);
        abort_if($found === null, 404);
        $this->notes->delete($found);

        return new Response('', 204);
    }

    /** GET /api/notes/{note}/photo: the picture; it never changes, so the browser may keep it a day. */
    public function photo(Request $request, string $note): Response
    {
        $file = $this->notes->photo($this->actor($request), $note, $request->boolean('thumb'));
        abort_if($file === null, 404);

        return new Response($file['bytes'], 200, [
            'Content-Type' => $file['mime'], 'Content-Disposition' => 'inline', 'Cache-Control' => 'private, max-age=86400', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
