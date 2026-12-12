<?php

namespace App\Domains\ServiceRequests\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\ServiceRequests\Season\SeasonReminders;
use App\Domains\ServiceRequests\Season\SeasonReminderSettings;
use App\Domains\Settings\Modules;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Seizoensherinneringen (ADR 0092): the reminders for staff with the right `beheer`, and in Mijn portaal what is due
 * now plus the switch to stop the mails.
 */
final class SeasonRemindersController
{
    public function __construct(private readonly SeasonReminderSettings $settings, private readonly SeasonReminders $reminders, private readonly AuditLog $audit) {}

    public function show(Modules $modules): JsonResponse
    {
        return new JsonResponse(['enabled' => $modules->isOn(SeasonReminderSettings::MODULE), 'items' => $this->settings->items()], 200, ['Cache-Control' => 'no-store']);
    }

    public function update(SeasonReminderSettingsRequest $request, Modules $modules): JsonResponse
    {
        $items = $this->settings->save($request->items());
        $this->audit->record('seizoensherinneringen_gewijzigd', $this->user($request)->id, ['items' => count($items)]);

        return new JsonResponse(['enabled' => $modules->isOn(SeasonReminderSettings::MODULE), 'items' => $items]);
    }

    public function portal(Request $request): JsonResponse
    {
        return new JsonResponse($this->reminders->forPortal($this->user($request)), 200, ['Cache-Control' => 'no-store']);
    }

    public function subscribe(Request $request): JsonResponse
    {
        $request->validate(['subscribed' => ['required', 'boolean']]);
        $user = $this->user($request);
        $this->reminders->subscribe($user, $request->boolean('subscribed'));

        return new JsonResponse($this->reminders->forPortal($user->refresh()));
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        // The signed-in user is loaded without every column; preferences come from a fresh read.
        $fresh = $user instanceof User ? User::query()->find($user->id) : null;

        return $fresh instanceof User ? $fresh : throw new NotFoundHttpException;
    }
}
