<?php

namespace App\Domains\Website\Archive;

/** POST /api/website/archive/delete: also the password and the code of the user, as for the archive of the Hub. */
final class DeleteForGoodRequest extends ArchiveItemsRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'password' => ['required', 'string'], 'code' => ['nullable', 'string', 'max:20']];
    }
}
