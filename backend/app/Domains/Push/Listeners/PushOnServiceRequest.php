<?php

namespace App\Domains\Push\Listeners;

use App\Domains\Push\Push;
use App\Domains\Push\PushMessage;
use App\Domains\Push\PushTopic;
use App\Domains\ServiceRequests\ServiceRequestCreated;

/**
 * A new melding of a customer: a push notification to the staff who handle meldingen (right `werkorders`) and use the
 * mobile app (Melding: TAK-0146). The app has no meldingen screen, so tapping it opens the start screen.
 */
final class PushOnServiceRequest
{
    public function __construct(private readonly Push $push) {}

    public function handle(ServiceRequestCreated $event): void
    {
        if (! $this->push->topicOn(PushTopic::ServiceRequests)) {
            return;
        }
        $this->push->notify($this->push->usersWithRights(['mobiel.app', ...PushTopic::ServiceRequests->rights()]), new PushMessage(
            PushTopic::ServiceRequests,
            ($event->urgent ? 'Spoed: ' : '').'Nieuwe melding '.$event->number,
            $event->subject,
            '/',
            'melding-'.$event->serviceRequestId,
        ));
    }
}
