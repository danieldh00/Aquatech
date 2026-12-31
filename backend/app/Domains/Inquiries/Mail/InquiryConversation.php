<?php

namespace App\Domains\Inquiries\Mail;

use App\Domains\Inquiries\Inquiries;
use App\Domains\Inquiries\Inquiry;
use App\Domains\Inquiries\InquiryFile;
use App\Domains\Inquiries\InquiryMessage;
use App\Domains\Inquiries\Mail\Jobs\SendInquiryReplyJob;
use App\Domains\Mail\MailFrame;
use App\Domains\Push\Push;
use App\Domains\Push\PushMessage;
use App\Domains\Push\PushTopic;
use App\Domains\Settings\DocumentLayout;
use App\Domains\Settings\Settings;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * The conversation of an aanvraag by mail (ADR 0193, Melding: TAK-0626): takes in what customers mail, puts it with the
 * aanvraag it belongs to, and sends the replies staff write in the Hub.
 *
 * @phpstan-import-type Mail from InquiryMailbox
 */
final class InquiryConversation
{
    /** What reading the mailboxes last did, per site (setting `inquiryMailState`). */
    private const string STATE = 'inquiryMailState';

    /** Longer than any letter; the whole mail stays in the mailbox. */
    private const int MAX_TEXT = 50_000;

    public function __construct(private readonly InquiryMailbox $mailbox, private readonly Inquiries $inquiries, private readonly Push $push, private readonly MailFrame $frame) {}

    /** Reads both mailboxes once. A mailbox or mail that fails never holds up the rest. */
    public function readAll(): void
    {
        if (! InquiryMailbox::configured()) {
            return;
        }
        foreach (array_keys(Inquiry::SITES) as $site) {
            $error = null;
            try {
                $mails = $this->mailbox->inbox($site);
            } catch (Throwable $failure) {
                [$mails, $error] = [[], self::reason($failure)];
            }
            foreach ($mails as $mail) {
                try {
                    $this->takeIn($site, $mail);
                    $this->mailbox->putAway($site, $mail['id']);
                } catch (Throwable $failure) {
                    $error = self::reason($failure);
                }
            }
            $this->remember($site, $error);
        }
    }

    /**
     * How each mailbox is doing, for the settings screen and Bewaking.
     *
     * @return array<string, array{mailbox: string, read_at: ?string, error: ?string, failing_since: ?string}>
     */
    public static function state(): array
    {
        $stored = (new Settings)->array(self::STATE);
        $state = [];
        foreach (Inquiry::SITES as $site => $about) {
            $last = is_array($stored[$site] ?? null) ? $stored[$site] : [];
            $text = static fn (string $key): ?string => is_string($last[$key] ?? null) ? $last[$key] : null;
            $state[$site] = ['mailbox' => $about['mailbox'], 'read_at' => $text('read_at'), 'error' => $text('error'), 'failing_since' => $text('failing_since')];
        }

        return $state;
    }

    /**
     * Keeps a mail once, with the aanvraag it belongs to or as a new one.
     *
     * @param  Mail  $mail
     */
    private function takeIn(string $site, array $mail): void
    {
        if (InquiryMessage::query()->where('message_key', $mail['key'])->exists()) {
            return;
        }
        // Read before the transaction: a slow answer of Microsoft must not hold a lock.
        [$files, $left] = [[], []];
        foreach ($mail['files'] ? $this->mailbox->files($site, $mail['id']) : [] as $file) {
            if ($file['bytes'] === null) {
                $left[] = $file['name'];
            } else {
                $files[] = ['name' => $file['name'], 'size_bytes' => strlen($file['bytes']), 'content' => Crypt::encryptString($file['bytes'])];
            }
        }
        $text = mb_substr($mail['text'], 0, self::MAX_TEXT);
        if ($left !== []) {
            $text .= "\n\n[Niet in de Hub, staat nog in het postvak in de map ".InquiryMailbox::DONE_FOLDER.': '.implode(', ', $left).']';
        }

        $inquiry = DB::transaction(function () use ($site, $mail, $files, $text): Inquiry {
            $known = $this->belongsTo($site, $mail);
            $inquiry = $known ?? $this->inquiries->receive($site, [
                'kind' => Inquiry::MAIL, 'name' => $mail['name'] === '' ? Inquiry::UNKNOWN_SENDER : $mail['name'], 'email' => $mail['email'], 'phone' => null, 'reference' => null,
                'message' => mb_substr(trim($mail['subject']."\n".$text), 0, self::MAX_TEXT),
            ], sentAt: $mail['at']);
            $message = new InquiryMessage;
            $message->forceFill([
                'inquiry_id' => $inquiry->id, 'direction' => InquiryMessage::IN, 'status' => InquiryMessage::RECEIVED,
                'name' => $mail['name'], 'email' => $mail['email'], 'subject' => $mail['subject'], 'body' => $text, 'automatic' => $mail['automatic'],
                'graph_id' => strlen($mail['id']) <= 512 ? $mail['id'] : null, 'conversation_id' => $mail['conversation'] === '' ? null : $mail['conversation'],
                'message_key' => $mail['key'], 'sent_at' => $mail['at'],
            ])->save();
            foreach ($files as $file) {
                (new InquiryFile)->forceFill(['inquiry_message_id' => $message->id, ...$file])->save();
            }
            if ($known !== null && ! $mail['automatic'] && ! in_array($known->status, Inquiry::TO_ANSWER, true)) {
                $known->forceFill(['status' => $known->assigned_to === null ? Inquiry::NEW : 'in_behandeling', 'closed_at' => null])->save();
            }

            return $inquiry;
        });
        if ($inquiry->assigned_to !== null && ! $mail['automatic']) {
            // The mobile app has no screen for aanvragen, so tapping it opens the start screen. The number only: what the customer writes stays out of the push service and off a locked screen.
            $this->push->notify([$inquiry->assigned_to], new PushMessage(PushTopic::Inquiries, 'Antwoord op '.$inquiry->number(), 'De klant heeft geantwoord op een aanvraag die jij behandelt.', '/', 'aanvraag-'.$inquiry->id));
        }
    }

    /**
     * The aanvraag a mail answers: the same conversation, or its number in the subject. A number alone is easy to guess, so
     * then the sender must be somebody who wrote on that aanvraag before.
     *
     * @param  Mail  $mail
     */
    private function belongsTo(string $site, array $mail): ?Inquiry
    {
        if ($mail['conversation'] !== '') {
            $same = InquiryMessage::query()->where('conversation_id', $mail['conversation'])->latest('sent_at')->value('inquiry_id');
            if (is_string($same)) {
                return Inquiry::query()->where('site', $site)->whereKey($same)->lockForUpdate()->first();
            }
        }
        if (preg_match('/\b'.preg_quote(Inquiry::SITES[$site]['prefix'], '/').'(\d{4,9})\b/i', $mail['subject'], $number) !== 1) {
            return null;
        }
        $inquiry = Inquiry::query()->where('site', $site)->where('sequence', (int) $number[1])->lockForUpdate()->first();
        if ($inquiry === null || $mail['email'] === '') {
            return null;
        }
        // Our reply could not be delivered: that belongs with the aanvraag.
        if ($mail['automatic'] && preg_match('/^(postmaster|mailer-daemon|microsoftexchange[0-9a-f]+)@/', $mail['email']) === 1) {
            return $inquiry;
        }

        return mb_strtolower($inquiry->email) === $mail['email'] || $inquiry->messages()->where('direction', InquiryMessage::IN)->where('email', $mail['email'])->exists() ? $inquiry : null;
    }

    /** Why nobody can reply to this aanvraag from here; null when it is possible. */
    public static function blocked(Inquiry $inquiry): ?string
    {
        return match (true) {
            ! InquiryMailbox::allowed() => 'Dit is een testomgeving: van hieruit gaat er geen mail naar klanten.',
            ! InquiryMailbox::configured() => 'Antwoorden kan zodra de postvakken zijn gekoppeld (Beheer > Koppelingen > Websites).',
            filter_var($inquiry->email, FILTER_VALIDATE_EMAIL) === false => 'Bij deze aanvraag staat geen geldig e-mailadres.',
            default => null,
        };
    }

    /**
     * Keeps a reply and queues it. Whoever replies to an aanvraag of nobody handles it from then on.
     *
     * @throws ValidationException
     */
    public function reply(Inquiry $inquiry, string $text, string $status, User $author): InquiryMessage
    {
        $blocked = self::blocked($inquiry);
        if ($blocked !== null) {
            throw ValidationException::withMessages(['message' => $blocked]);
        }

        return DB::transaction(function () use ($inquiry, $text, $status, $author): InquiryMessage {
            $locked = Inquiry::query()->whereKey($inquiry->id)->lockForUpdate()->firstOrFail();
            $last = $locked->messages()->where('direction', InquiryMessage::IN)->where('automatic', false)->latest('sent_at')->first();
            $message = new InquiryMessage;
            $message->forceFill([
                'inquiry_id' => $locked->id, 'direction' => InquiryMessage::OUT, 'status' => InquiryMessage::WAITING, 'user_id' => $author->id,
                'name' => $author->name, 'email' => Inquiry::SITES[$locked->site]['mailbox'], 'subject' => self::subject($locked, $last?->subject), 'body' => $text,
                'sent_at' => CarbonImmutable::now(),
            ])->save();
            $this->inquiries->update($locked, ['status' => $status] + ($locked->assigned_to === null ? ['assigned_to' => $author->id] : []), $author);
            SendInquiryReplyJob::dispatch($message->id)->afterCommit();

            return $message;
        });
    }

    /** Whether a reply is stuck: it failed, or its job got lost (after a restore of a backup, for example). */
    public static function canRetry(InquiryMessage $message): bool
    {
        return InquiryMailbox::allowed() && ($message->status === InquiryMessage::FAILED || ($message->status === InquiryMessage::WAITING && $message->updated_at?->lessThan(CarbonImmutable::now()->subMinutes(30)) === true));
    }

    /** Queues a reply that is stuck again. */
    public function retry(InquiryMessage $message): void
    {
        $changed = InquiryMessage::query()->whereKey($message->id)->where('status', $message->status)->where('updated_at', $message->updated_at)
            ->update(['status' => InquiryMessage::WAITING, 'error' => null, 'updated_at' => CarbonImmutable::now()]);
        if ($changed === 1) {
            SendInquiryReplyJob::dispatch($message->id)->afterCommit();
        }
    }

    /** Sends one reply. Running it again after a failure half-way sends one mail: the draft it made is kept. */
    public function send(InquiryMessage $message): void
    {
        $inquiry = $message->inquiry;
        if ($message->graph_id === null) {
            $answers = $inquiry->messages()->where('direction', InquiryMessage::IN)->where('automatic', false)->whereNotNull('graph_id')->latest('sent_at')->value('graph_id');
            $draft = $this->mailbox->draft($inquiry->site, is_string($answers) ? $answers : null);
            $message->forceFill(['graph_id' => $draft['id'], 'conversation_id' => $draft['conversation'], 'message_key' => $draft['key']])->save();
        }
        $name = $inquiry->name === Inquiry::UNKNOWN_SENDER ? $inquiry->email : $inquiry->name;
        if (! $this->mailbox->send($inquiry->site, (string) $message->graph_id, $inquiry->email, $name, $message->subject, $this->html($message, $inquiry->site))) {
            $message->forceFill(['graph_id' => null])->save();

            throw new RuntimeException('Het klaargezette antwoord was weg uit het postvak.');
        }
        $message->forceFill(['status' => InquiryMessage::SENT, 'error' => null, 'sent_at' => CarbonImmutable::now()])->save();
    }

    /** The number is always in it, so an answer finds its way back when the mail program of the customer starts a new conversation. */
    private static function subject(Inquiry $inquiry, ?string $last): string
    {
        $number = $inquiry->number();
        if ($last === null || $last === '') {
            return 'Je aanvraag bij '.Inquiry::SITES[$inquiry->site]['label']." [{$number}]";
        }
        // Cut first: a number that falls off at the end is added again.
        $subject = mb_substr(preg_match('/^re:/i', $last) === 1 ? $last : 'Re: '.$last, 0, 255);

        return stripos($subject, $number) === false ? mb_substr($subject, 0, 235)." [{$number}]" : $subject;
    }

    private function html(InquiryMessage $message, string $site): string
    {
        $paragraphs = '';
        foreach (preg_split("/\n{2,}/", $message->body) ?: [] as $paragraph) {
            $paragraphs .= '<p style="margin:0 0 14px">'.nl2br(e($paragraph), false).'</p>';
        }

        return $this->frame->wrap($paragraphs, $site === Inquiry::SERVICE ? DocumentLayout::INSTALLATION : DocumentLayout::TRADE);
    }

    /** What went wrong, for the screen; an unknown error only by its name, because it can hold the text of a mail. */
    private static function reason(Throwable $failure): string
    {
        if ($failure::class === RuntimeException::class) {
            return mb_substr($failure->getMessage(), 0, 255);
        }
        Log::warning('Aanvragen: een postvak of mail kon niet worden verwerkt', ['error' => $failure::class]);

        return 'Een mail kon niet worden verwerkt ('.class_basename($failure).').';
    }

    private function remember(string $site, ?string $error): void
    {
        $settings = new Settings;
        $state = $settings->array(self::STATE);
        $last = is_array($state[$site] ?? null) ? $state[$site] : [];
        $now = CarbonImmutable::now()->toIso8601String();
        $state[$site] = $error === null ? ['read_at' => $now] : ['read_at' => $last['read_at'] ?? null, 'error' => $error, 'failing_since' => $last['failing_since'] ?? $now];
        $settings->set(self::STATE, $state);
    }
}
