<?php

namespace App\Domains\News;

use App\Domains\Team\Rights;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Mail;

/**
 * Sends a message by e-mail to the colleagues: active staff accounts, not the author. Customers never get news
 * by e-mail (only in the app), so no newsletter arises without consent.
 */
final class NewsMailer
{
    /** Upper bound per message, against a mistake that mails far too many people. */
    public const int LIMIT = 300;

    /**
     * @return int number of mails queued
     */
    public function toColleagues(NewsItem $item, User $author): int
    {
        $addresses = User::query()
            ->whereNull('disabled_at')
            ->where('id', '!=', $author->id)
            ->whereHas('role', fn (Builder $role) => $role->where('kind', Rights::KIND_STAFF))
            ->orderBy('email')
            ->limit(self::LIMIT)
            ->pluck('email');

        $sent = 0;
        foreach ($addresses as $address) {
            if (! is_string($address) || $address === '') {
                continue;
            }
            Mail::to($address)->queue(new NewsMail($item->title, $item->body, $author->name, $author->email));
            $sent++;
        }

        return $sent;
    }
}
