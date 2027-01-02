<?php

namespace App\Domains\Inquiries;

use App\Domains\Push\Push;
use App\Domains\Push\PushMessage;
use App\Domains\Push\PushTopic;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Push notifications about aanvragen (Melding: TAK-0626, TAK-0665); a tap opens the aanvraag in the mobile app. Only the
 * number, the site and the kind: what a visitor writes stays out of the push service and off a locked screen.
 */
final readonly class InquiryPush
{
    /** An older one is no news: a mailbox that was just linked, or a site that catches up. */
    private const int NEWS_HOURS = 24;

    public function __construct(private Push $push) {}

    /**
     * A new aanvraag goes to everybody who may answer it and has the screen in the mobile app. Call it after the save: the
     * visitor must never notice that a notification failed.
     */
    public function arrived(Inquiry $inquiry): void
    {
        rescue(function () use ($inquiry): void {
            if ($inquiry->created_at?->isBefore(CarbonImmutable::now()->subHours(self::NEWS_HOURS)) === true || ! $this->push->topicOn(PushTopic::NewInquiries)) {
                return;
            }
            $this->push->notify($this->push->usersWithRights(PushTopic::NewInquiries->rights()), new PushMessage(
                PushTopic::NewInquiries,
                'Nieuwe aanvraag '.$inquiry->number(),
                (Inquiry::SITES[$inquiry->site]['label'] ?? $inquiry->site).' · '.(Inquiry::KINDS[$inquiry->kind] ?? $inquiry->kind),
                '/aanvragen/'.$inquiry->id,
                'aanvraag-'.$inquiry->id,
            ));
        });
    }

    /** The customer answered by mail: to the one who handles the aanvraag. Without the screen in the mobile app it opens Start. */
    public function answered(Inquiry $inquiry): void
    {
        if ($inquiry->assigned_to === null) {
            return;
        }
        $hasScreen = User::query()->with('role')->whereKey($inquiry->assigned_to)->first(['id', 'role_id', 'right_changes', 'disabled_at'])?->hasRight('mobiel.klanten') === true;
        $this->push->notify([$inquiry->assigned_to], new PushMessage(
            PushTopic::Inquiries,
            'Antwoord op '.$inquiry->number(),
            'De klant heeft geantwoord op een aanvraag die jij behandelt.',
            $hasScreen ? '/aanvragen/'.$inquiry->id : '/',
            'aanvraag-'.$inquiry->id,
        ));
    }
}
