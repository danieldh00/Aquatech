<?php

namespace App\Domains\Push;

use App\Domains\Auth\RequireConfirmedTwoFactor;
use App\Domains\Push\Jobs\SendWebPush;
use App\Domains\Settings\Modules;
use App\Models\User;

/**
 * Sends push notifications to staff (Melding: TAK-0146, ADR 0153). A user gets one only when push and the module the
 * kind is about are on (Beheer > Modules), the role has the right `pwa` and the right of the kind, and the user did not switch the
 * kind off. Each phone gets its own job in the queue; during the user's quiet hours the job waits until 07:00.
 */
final class Push
{
    public function __construct(private readonly Modules $modules) {}

    /** Whether the organisation sends this kind at all (push itself and every module the kind is about). */
    public function topicOn(PushTopic $topic): bool
    {
        if (! $this->modules->isOn('pwa-push')) {
            return false;
        }
        foreach ($topic->modules() as $module) {
            if (! $this->modules->isOn($module)) {
                return false;
            }
        }

        return true;
    }

    /** Whether this user may get this kind (role, mandatory 2FA and organisation; the user's own choice not included). */
    public function available(User $user, PushTopic $topic): bool
    {
        return ! $user->isDisabled() && ! RequireConfirmedTwoFactor::isMissingFor($user) && array_all(['mobiel.app', ...$topic->rights()], static fn (string $right): bool => $user->hasRight($right)) && $this->topicOn($topic);
    }

    /** Whether this user gets this kind now: allowed and not switched off by the user. */
    public function allowed(User $user, PushTopic $topic): bool
    {
        return $this->available($user, $topic) && PushPreferences::wants($user, $topic);
    }

    /**
     * Puts the notification in the queue for every phone of the given users that may get it.
     *
     * @param  list<string>  $userIds
     * @return int how many phones it goes to
     */
    public function notify(array $userIds, PushMessage $message): int
    {
        if ($userIds === [] || ! $this->topicOn($message->topic)) {
            return 0;
        }
        // A notification is extra: a failure here (database, queue) must never break the save that triggered it.
        try {
            return $this->queue($userIds, $message);
        } catch (\Throwable $error) {
            report($error);

            return 0;
        }
    }

    /**
     * Puts one send job per phone of the allowed users in the queue.
     *
     * @param  list<string>  $userIds
     */
    private function queue(array $userIds, PushMessage $message): int
    {
        $users = User::query()->with('role')->whereIn('id', array_values(array_unique($userIds)))
            ->get(['id', 'tenant_id', 'role_id', 'right_changes', 'disabled_at', 'two_factor_confirmed_at', 'preferences']);
        $phonesByUser = PushSubscription::query()->whereIn('user_id', $users->pluck('id')->all())->get(['id', 'user_id'])->groupBy('user_id');
        $sent = 0;
        foreach ($users as $user) {
            if (! $this->allowed($user, $message->topic)) {
                continue;
            }
            $sendAt = PushPreferences::sendAt($user);
            $phones = ($phonesByUser->get($user->id) ?? collect())->pluck('id')->filter(fn (mixed $id): bool => is_string($id))->all();
            foreach ($phones as $phoneId) {
                $job = new SendWebPush($phoneId, $user->id, $message);
                dispatch($sendAt === null ? $job : $job->delay($sendAt));
                $sent++;
            }
        }

        return $sent;
    }

    /**
     * The ids of the active users whose role has all the given rights (the recipients of a kind for everybody).
     *
     * @param  list<string>  $rights
     * @return list<string>
     */
    public function usersWithRights(array $rights): array
    {
        $ids = [];
        $users = User::query()->with('role')->whereNull('disabled_at')->whereNotNull('role_id')
            ->whereIn('id', PushSubscription::query()->select('user_id'))
            ->get(['id', 'role_id', 'right_changes', 'disabled_at']);
        foreach ($users as $user) {
            if (array_all($rights, static fn (string $right): bool => $user->hasRight($right))) {
                $ids[] = $user->id;
            }
        }

        return $ids;
    }
}
