<?php

namespace App\Domains\Quotes\FollowUp;

use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Mail\MailAccount;
use App\Domains\Mail\MailTemplate;
use App\Domains\Mail\MailTexts;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteLink;
use App\Domains\Quotes\QuoteMail;
use App\Domains\Settings\Modules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * The hourly round of quote follow-up (ADR 0133): a sent quote without an answer gets a friendly reminder with the
 * link to the online quote after the chosen days, and a second one after the same time when two are chosen. Never
 * for a quote that was answered, expired, has no valid address or no link. The reminder is claimed (counter plus
 * moment, in one conditional update) before the mail is queued, so nothing is ever sent twice; when queueing fails
 * the claim is given back. Same behaviour as the old app (hub/backend/src/verkoop/quote-follow-up.js).
 */
final class QuoteFollowUps
{
    private const int MAILS_PER_RUN = 50;

    /** The built-in texts per document language; the Dutch one is editable per kind of quote (Melding: TAK-0406). */
    public const array TEXTS = [
        'nl' => [
            'subject' => 'Herinnering: offerte {nummer}',
            'body' => "Beste {klant},\n\nEnkele dagen geleden stuurden wij u onze offerte {nummer}{over}. Wij hebben nog geen reactie van u ontvangen en vragen ons af of u de offerte al heeft kunnen bekijken. Via de link hieronder opent u de offerte online en kunt u direct digitaal akkoord geven.\n\nDe offerte is geldig tot {geldig_tot}.\n\nHeeft u vragen, neem dan gerust contact met ons op.\n\n{link}\n\nMet vriendelijke groet,\n{bedrijf}",
        ],
        'en' => [
            'subject' => 'Reminder: quotation {nummer}',
            'body' => "Dear {klant},\n\nA few days ago we sent you our quotation {nummer}{over}. We have not received a reply yet and wonder whether you have had a chance to look at it. Use the link below to open the quotation online and approve it digitally right away.\n\nThe quotation is valid until {geldig_tot}.\n\nIf you have any questions, please do not hesitate to contact us.\n\n{link}\n\nKind regards,\n{bedrijf}",
        ],
    ];

    public function __construct(
        private readonly QuoteFollowUpSettings $settings,
        private readonly InvoiceSettings $invoiceSettings,
        private readonly QuoteLink $link,
        private readonly MailAccount $mail,
        private readonly Modules $modules,
    ) {}

    /**
     * Sends what is due now. Nothing without the module, a mail account or a public address.
     *
     * @return array{sent: int, skipped: int, failed: int}
     */
    public function run(?CarbonImmutable $now = null): array
    {
        $result = ['sent' => 0, 'skipped' => 0, 'failed' => 0];
        if (! $this->active()) {
            return $result;
        }
        $config = $this->settings->get();
        $now ??= CarbonImmutable::now();
        $cutoff = $now->subDays($config['after_days']);
        // A quote sent longer ago than all reminders together gets nothing any more (also not when the function is switched on).
        $oldest = $now->subDays($config['after_days'] * ($config['max_reminders'] + 1));
        $today = $now->setTimezone('Europe/Amsterdam')->startOfDay();

        $due = Quote::query()->select(Quote::COLUMNS)
            ->where('status', Quote::SENT)->whereNull('deleted_at')->whereNull('acceptance')->whereNull('archived_at')
            ->whereNotNull('sent_at')->whereNotNull('sent_to')->whereNull('send_error')->where('followup_off', false)->where('followup_count', '<', $config['max_reminders'])
            ->where('sent_at', '>=', $oldest)
            ->whereRaw('COALESCE(followup_at, sent_at) <= ?', [$cutoff])
            ->orderByRaw('COALESCE(followup_at, sent_at)')->limit(self::MAILS_PER_RUN)->get();

        foreach ($due as $quote) {
            $recipients = array_values(array_filter(preg_split('/[,;\s]+/', (string) $quote->sent_to) ?: [], static fn (string $address): bool => filter_var($address, FILTER_VALIDATE_EMAIL) !== false));
            $link = $this->link->url($quote);
            // Expired, no usable address or no link: never a reminder; settle it so the quote does not come back.
            if ($quote->valid_until->format('Y-m-d') < $today->toDateString() || $recipients === [] || $link === null) {
                $this->claim($quote, $now, $config['max_reminders']);
                $result['skipped']++;

                continue;
            }
            if (! $this->claim($quote, $now)) {
                continue;
            }
            try {
                $mail = $this->build($quote, $link, $this->invoiceSettings->profile($quote->kind)['company_name']);
                Mail::to($recipients)->queue((new QuoteMail($quote->id, $mail['subject'], $mail['text'], reminder: true))->forKind($quote->kind));
                $result['sent']++;
            } catch (Throwable $error) {
                $result['failed']++;
                $this->release($quote);
                Log::error('Quote follow-up not queued', ['quote' => $quote->number, 'error' => $error::class]);
                if ($result['failed'] >= 3) {
                    break;
                }
            }
        }

        return $result;
    }

    /**
     * What the quote page tells about the reminders: the last one that went out, the day of the next one (null when
     * run() will not send any) and whether they are off for this quote. Null while the function itself is off.
     *
     * @return array{last_at: string|null, next_on: string|null, off: bool}|null
     */
    public function view(Quote $quote): ?array
    {
        if (! $this->active()) {
            return null;
        }

        return ['last_at' => $quote->followup_at?->toIso8601ZuluString(), 'next_on' => $this->nextOn($quote), 'off' => $quote->followup_off];
    }

    private function active(): bool
    {
        return $this->modules->isOn(QuoteFollowUpSettings::MODULE) && $this->modules->isOn('offertes') && $this->mail->source() !== 'none' && $this->link->base() !== '';
    }

    /** The same conditions as the selection in run(). */
    private function nextOn(Quote $quote): ?string
    {
        $config = $this->settings->get();
        if ($quote->status !== Quote::SENT || $quote->deleted_at !== null || $quote->acceptance !== null || $quote->archived_at !== null || $quote->sent_at === null
            || $quote->sent_to === null || $quote->send_error !== null || $quote->followup_off || $quote->share_hash === null || $quote->followup_count >= $config['max_reminders']) {
            return null;
        }
        $due = ($quote->followup_at ?? $quote->sent_at)->addDays($config['after_days'])->max(CarbonImmutable::now());
        $day = $due->setTimezone('Europe/Amsterdam')->toDateString();

        return $day > $quote->valid_until->toDateString() || $quote->sent_at->lessThan($due->subDays($config['after_days'] * ($config['max_reminders'] + 1))) ? null : $day;
    }

    /**
     * The reminder as it goes out, in the language of the quote.
     *
     * @return array{subject: string, text: string}
     */
    public function build(Quote $quote, string $link, string $company): array
    {
        $english = $quote->language === 'en';
        $text = $english ? self::TEXTS['en'] : MailTexts::resolveForKind('quote_followup', $quote->kind, self::TEXTS['nl']);
        $name = (string) ($quote->customer['contact'] ?? $quote->customer['name'] ?? '');
        $values = [
            'nummer' => $quote->number,
            'klant' => $name !== '' ? $name : ($english ? 'customer' : 'klant'),
            'over' => $quote->title !== '' ? ($english ? ' for ' : ' voor ').mb_strtolower($quote->title) : '',
            'geldig_tot' => $quote->valid_until->format('d-m-Y'),
            'link' => $link,
            'bedrijf' => $company,
        ];

        return ['subject' => MailTemplate::subject($text['subject'], $values), 'text' => implode("\n\n", MailTemplate::paragraphs($text['body'], $values))];
    }

    /**
     * Claims the next reminder (or settles the quote at `$finalCount`); false when another round or an answer was first.
     */
    private function claim(Quote $quote, CarbonImmutable $at, ?int $finalCount = null): bool
    {
        return Quote::query()->whereKey($quote->id)->where('followup_count', $quote->followup_count)
            ->where('status', Quote::SENT)->whereNull('acceptance')->where('followup_off', false)
            // Settled without a mail: the moment stays that of the last reminder that really went out.
            ->update($finalCount !== null ? ['followup_count' => $finalCount] : ['followup_count' => $quote->followup_count + 1, 'followup_at' => $at]) === 1;
    }

    /** Gives a claimed reminder back after a failed attempt. */
    private function release(Quote $quote): void
    {
        Quote::query()->whereKey($quote->id)->where('followup_count', $quote->followup_count + 1)
            ->update(['followup_count' => $quote->followup_count, 'followup_at' => $quote->followup_at]);
    }
}
