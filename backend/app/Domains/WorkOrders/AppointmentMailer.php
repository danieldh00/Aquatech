<?php

namespace App\Domains\WorkOrders;

use App\Domains\Account\ProfileData;
use App\Domains\Klanten\CustomerDirectory;
use App\Domains\Mail\MailAccount;
use App\Domains\Mail\MailTemplate;
use App\Domains\Mail\MailTexts;
use App\Domains\Quotes\DocumentKind;
use App\Domains\Settings\CompanyProfile;
use App\Domains\WorkOrders\Mail\AppointmentAnsweredMail;
use App\Domains\WorkOrders\Mail\AppointmentMail;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Mails about the appointment (ADR 0081): the link to the customer (in the document language of the customer, as the
 * old app) and a note to the company when the customer answers.
 */
final class AppointmentMailer
{
    /** The built-in texts per language, editable in Beheer > Mail-opmaak (Melding: TAK-0408); the button text is fixed. */
    public const array TEXTS = [
        'nl' => [
            'subject' => 'Uw afspraak met {bedrijf}',
            'button' => 'Afspraak bekijken en bevestigen',
            'body' => "Beste {klant},\n\nWij komen graag langs voor {titel} op {moment}.\n\nVia de knop hieronder ziet u de afspraak. U kunt hem bevestigen of een ander moment voorstellen.\n\nMet vriendelijke groet,\n{bedrijf}",
        ],
        'en' => [
            'subject' => 'Your appointment with {bedrijf}',
            'button' => 'View and confirm the appointment',
            'body' => "Dear {klant},\n\nWe will be there for {titel} on {moment}.\n\nThe button below shows the appointment. You can confirm it or suggest another moment.\n\nKind regards,\n{bedrijf}",
        ],
    ];

    public function __construct(
        private readonly Appointments $appointments,
        private readonly MailAccount $mail,
        private readonly CompanyProfile $profile,
        private readonly CustomerDirectory $customers,
    ) {}

    /**
     * The mail as the screen shows it before sending.
     *
     * @return array{to: string, subject: string, text: string}
     */
    public function draft(WorkOrder $workOrder): array
    {
        $language = $this->language($workOrder);
        $default = self::TEXTS[$language];
        $texts = MailTexts::resolve('appointment_'.$language, ['subject' => $default['subject'], 'body' => $default['body']]);
        $profile = $this->profile->get(DocumentKind::find('work_orders', $workOrder->id));
        $values = [
            'bedrijf' => $profile['name'],
            'klant' => trim(($workOrder->customer['contact'] ?? '') !== '' ? $workOrder->customer['contact'] : ($workOrder->customer['name'] ?? '')),
            'titel' => $workOrder->title,
            'moment' => self::momentText(Appointments::moment($workOrder), $language),
            'nummer' => $workOrder->number,
        ];

        return ['to' => (string) ($workOrder->customer['email'] ?? ''), 'subject' => MailTemplate::subject($texts['subject'], $values), 'text' => implode("\n\n", MailTemplate::paragraphs($texts['body'], $values))];
    }

    /**
     * Makes the link when needed and queues the mail. A link made only for this mail is withdrawn when queuing fails.
     *
     * @param  list<string>  $to
     *
     * @throws WorkOrderRefused
     */
    public function send(WorkOrder $workOrder, array $to, ?string $subject, ?string $text, ?User $actor = null): WorkOrder
    {
        if ($workOrder->planned_date === null) {
            throw WorkOrderRefused::because('not_planned');
        }
        if (! Appointments::open($workOrder)) {
            throw WorkOrderRefused::because('closed');
        }
        if (! $this->mail->credentials()->complete()) {
            throw WorkOrderRefused::because('mail_not_configured');
        }
        $hadLink = $workOrder->share_hash !== null;
        $shared = $this->appointments->share($workOrder);
        $url = $this->appointments->shareOf($shared)['url'];
        if ($url === null) {
            throw WorkOrderRefused::because('public_url_missing');
        }
        $draft = $this->draft($shared);
        $kind = DocumentKind::find('work_orders', $shared->id);
        try {
            $pending = Mail::to($to);
            if ($actor !== null && ProfileData::wantsCopy($actor) && $actor->email !== '') {
                $pending->bcc($actor->email);
            }
            $pending->queue((new AppointmentMail(
                mb_substr($subject ?? $draft['subject'], 0, 300), mb_substr($text ?? $draft['text'], 0, 5000),
                self::TEXTS[$this->language($shared)]['button'], $url, $this->profile->get($kind)['email'],
                $shared->id, $shared->sent_at?->getTimestamp(), $shared->sent_at === null ? null : $shared->sent_to,
            ))->forKind($kind));
        } catch (Throwable $exception) {
            if (! $hadLink) {
                $this->appointments->unshare($shared);
            }
            throw $exception;
        }
        $this->appointments->markSent($shared, implode(', ', $to));

        return $shared;
    }

    /** Tells the company about the answer of the customer, when there is a mail account and a company address. */
    public function notifyAnswered(WorkOrder $workOrder): void
    {
        $address = $this->profile->get()['email'];
        $state = Appointments::stateOf($workOrder);
        $response = $state['response'];
        if ($response === null || $address === '' || ! $this->mail->credentials()->complete()) {
            return;
        }
        $when = self::momentText($response['moment'], 'nl');
        $customer = $workOrder->customer['name'] ?? '';
        $who = $response['name'].($customer !== '' && $customer !== $response['name'] ? " ({$customer})" : '');
        if ($response['answer'] === Appointments::CONFIRMED) {
            $subject = "Afspraak {$workOrder->number} bevestigd";
            $lines = ["{$who} heeft de afspraak voor werkorder {$workOrder->number} bevestigd: {$when}."];
        } else {
            $subject = "Afspraak {$workOrder->number}: ander moment gevraagd";
            $lines = ["{$who} vraagt een ander moment voor werkorder {$workOrder->number} (nu gepland: {$when}).", 'Toelichting: '.$response['reason']];
        }
        Mail::to($address)->queue(new AppointmentAnsweredMail($subject, $lines));
    }

    /**
     * The moment as text, e.g. "dinsdag 22 december 2026, 08:00-12:00 (2 werkdagen)".
     *
     * @param  array<array-key, mixed>  $moment
     */
    public static function momentText(array $moment, string $language = 'nl'): string
    {
        $date = is_string($moment['date'] ?? null) ? $moment['date'] : '';
        if ($date === '') {
            return $language === 'en' ? 'a moment to be agreed' : 'een nog af te spreken moment';
        }
        $locale = $language === 'en' ? 'en' : 'nl';
        $day = CarbonImmutable::parse($date)->locale($locale);
        $text = $day instanceof CarbonImmutable ? $day->isoFormat('dddd D MMMM YYYY') : $date;
        $start = is_string($moment['startTime'] ?? null) ? $moment['startTime'] : '';
        $end = is_string($moment['endTime'] ?? null) ? $moment['endTime'] : '';
        if ($start !== '') {
            $text .= ', '.$start.($end !== '' ? '-'.$end : '');
        }
        $days = is_numeric($moment['days'] ?? null) ? (int) $moment['days'] : 1;
        if ($days > 1) {
            $text .= $language === 'en' ? " ({$days} working days)" : " ({$days} werkdagen)";
        }

        return $text;
    }

    /** nl or en: the document language of the linked customer. */
    private function language(WorkOrder $workOrder): string
    {
        $profile = $workOrder->customer_id === null ? null : $this->customers->invoiceProfile($workOrder->customer_id);

        return ($profile['language'] ?? 'nl') === 'en' ? 'en' : 'nl';
    }
}
