<?php

namespace App\Domains\Inquiries\Mail;

use App\Domains\Inquiries\Inquiry;
use App\Domains\Mail\GraphTokenProvider;
use App\Domains\Mail\MailCredentials;
use App\Domains\Settings\Settings;
use App\Support\TestStand;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * The two shared mailboxes of the aanvragen in Microsoft Graph (ADR 0193): what is in the inbox, putting a mail away and
 * sending a reply. An app registration of its own, which Exchange limits to these mailboxes; the app that sends all other
 * mail of the Hub cannot read anything.
 *
 * Only the queue container reaches Microsoft. A test server never connects: two Hubs on one mailbox would each take half.
 *
 * @phpstan-type Mail array{id: string, key: string, conversation: string, subject: string, name: string, email: string, text: string, at: CarbonImmutable, automatic: bool, files: bool}
 */
final class InquiryMailbox
{
    /** The folder a mail goes to once it is in the Hub, so the inbox only holds what is not. */
    public const string DONE_FOLDER = 'Geïmporteerd';

    /** Most mails of one mailbox in one round. */
    private const int BATCH = 25;

    private const int MAX_FILES = 20;

    /** Of one file, and of the files of one mail together: the queue worker has to hold them. */
    private const int FILE_BYTES = 10_485_760;

    private const int MAX_BYTES = 26_214_400;

    /** A smaller picture inside the text is a logo or an icon of somebody's signature. */
    private const int INLINE_BYTES = 20_480;

    /** @var array<string, string> The id of DONE_FOLDER per site, looked up once in a round. */
    private array $folders = [];

    public function __construct(private readonly GraphTokenProvider $tokens) {}

    /** Whether this server may use the mailboxes at all. */
    public static function allowed(): bool
    {
        return ! TestStand::on() && ! config()->boolean('app.testdata');
    }

    public static function configured(): bool
    {
        return self::allowed() && self::credentials()->complete();
    }

    public static function secretUntil(): ?CarbonImmutable
    {
        $until = (new Settings)->string('inquiryMailSecretUntil');

        return $until === '' ? null : CarbonImmutable::parse($until, 'Europe/Amsterdam');
    }

    /**
     * The oldest mails in the inbox.
     *
     * @return list<Mail>
     */
    public function inbox(string $site): array
    {
        $rows = $this->ok($this->request()->replaceHeaders(['Prefer' => 'IdType="ImmutableId", outlook.body-content-type="text"'])->get($this->url($site, '/mailFolders/inbox/messages'), [
            '$top' => self::BATCH,
            '$orderby' => 'receivedDateTime asc',
            '$select' => 'id,internetMessageId,conversationId,subject,from,receivedDateTime,uniqueBody,hasAttachments,internetMessageHeaders',
        ]), 'het postvak lezen')->json('value');
        $mails = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (is_array($row) && is_string($row['id'] ?? null)) {
                $mails[] = self::mail($row, $row['id']);
            }
        }

        return $mails;
    }

    /**
     * The files of a mail, one at a time. One that is too large, an attached mail and a link to a file in
     * the cloud come without bytes; those stay in the mailbox.
     *
     * @return Generator<int, array{name: string, bytes: ?string}>
     */
    public function files(string $site, string $id): Generator
    {
        $rows = $this->ok($this->request()->get($this->url($site, '/messages/'.rawurlencode($id).'/attachments'), ['$select' => 'id,name,size,isInline', '$top' => 50]), 'de bijlagen lezen')->json('value');
        $count = 0;
        $total = 0;
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (! is_array($row) || ! is_string($row['id'] ?? null)) {
                continue;
            }
            $size = is_int($row['size'] ?? null) ? $row['size'] : 0;
            if (($row['isInline'] ?? false) === true && $size < self::INLINE_BYTES) {
                continue;
            }
            $name = self::fileName($row['name'] ?? null);
            if (++$count > self::MAX_FILES || ($row['@odata.type'] ?? '') !== '#microsoft.graph.fileAttachment' || $size > self::FILE_BYTES || $total + $size > self::MAX_BYTES) {
                yield ['name' => $name, 'bytes' => null];

                continue;
            }
            $total += $size;
            yield ['name' => $name, 'bytes' => $this->ok($this->request()->get($this->url($site, '/messages/'.rawurlencode($id).'/attachments/'.rawurlencode($row['id']).'/$value')), 'een bijlage lezen')->body()];
        }
    }

    /** Moves a mail out of the inbox. */
    public function putAway(string $site, string $id): void
    {
        $this->ok($this->request()->post($this->url($site, '/messages/'.rawurlencode($id).'/move'), ['destinationId' => $this->doneFolder($site)]), 'een mail verplaatsen');
    }

    /**
     * Makes the draft of a reply: in the thread of the mail it answers when that is known, else a new mail.
     *
     * @return array{id: string, key: ?string, conversation: ?string}
     */
    public function draft(string $site, ?string $answers): array
    {
        $response = $answers === null ? null : $this->request()->withBody('{}', 'application/json')->post($this->url($site, '/messages/'.rawurlencode($answers).'/createReply'));
        // Somebody removed that mail from the mailbox: the reply still goes out, as a new mail.
        if ($response === null || $response->status() === 404) {
            $response = $this->request()->post($this->url($site, '/messages'), ['subject' => 'Aquatech']);
        }
        $draft = $this->ok($response, 'een antwoord klaarzetten')->json();
        if (! is_array($draft) || ! is_string($draft['id'] ?? null)) {
            throw new RuntimeException('Microsoft Graph gaf geen concept terug.');
        }

        return ['id' => $draft['id'], 'key' => self::key($draft['internetMessageId'] ?? null), 'conversation' => self::short($draft['conversationId'] ?? null)];
    }

    /**
     * Fills the draft and sends it. Doing it twice sends one mail: a draft that was sent is not sent again.
     *
     * @return bool false when the draft is no longer in the mailbox, so nothing went out
     */
    public function send(string $site, string $id, string $to, string $name, string $subject, string $html): bool
    {
        $url = $this->url($site, '/messages/'.rawurlencode($id));
        $draft = $this->request()->get($url, ['$select' => 'isDraft']);
        if ($draft->status() === 404) {
            return false;
        }
        if ($this->ok($draft, 'het concept lezen')->json('isDraft') === false) {
            return true;
        }
        $this->ok($this->request()->patch($url, [
            'subject' => $subject,
            'body' => ['contentType' => 'HTML', 'content' => $html],
            'toRecipients' => [['emailAddress' => ['address' => $to, 'name' => $name]]],
            'ccRecipients' => [],
        ]), 'het antwoord invullen');
        $this->ok($this->request()->withBody('', 'application/json')->post($url.'/send'), 'het antwoord versturen');

        return true;
    }

    /** The id of the folder for what is in the Hub, made when it is not there. */
    private function doneFolder(string $site): string
    {
        if (isset($this->folders[$site])) {
            return $this->folders[$site];
        }
        $url = $this->url($site, '/mailFolders');
        $find = fn (): mixed => $this->ok($this->request()->get($url, ['$filter' => "displayName eq '".self::DONE_FOLDER."'", '$select' => 'id']), 'de map zoeken')->json('value.0.id');
        $id = $find() ?? $this->ok($this->request()->post($url, ['displayName' => self::DONE_FOLDER]), 'de map maken')->json('id');

        return $this->folders[$site] = is_string($id) ? $id : throw new RuntimeException('Microsoft Graph gaf de map '.self::DONE_FOLDER.' niet terug.');
    }

    /**
     * @param  array<array-key, mixed>  $row
     * @return Mail
     */
    private static function mail(array $row, string $id): array
    {
        $from = data_get($row, 'from.emailAddress');
        $from = is_array($from) ? $from : [];
        $email = is_string($from['address'] ?? null) ? mb_strtolower(trim($from['address'])) : '';
        // Some mail programs send the address as the name.
        $name = self::line($from['name'] ?? null, 320);
        $text = data_get($row, 'uniqueBody.content');
        $at = $row['receivedDateTime'] ?? null;

        return [
            'id' => $id,
            'key' => self::key($row['internetMessageId'] ?? null) ?? hash('sha256', $id),
            'conversation' => self::short($row['conversationId'] ?? null) ?? '',
            'subject' => self::line($row['subject'] ?? null, 255),
            'name' => mb_strtolower(trim($name, ' \'"<>')) === $email ? '' : mb_substr($name, 0, 120),
            'email' => mb_substr($email, 0, 254),
            'text' => is_string($text) ? trim(str_replace(["\r\n", "\0"], ["\n", ''], mb_scrub($text))) : '',
            'at' => is_string($at) ? CarbonImmutable::parse($at) : CarbonImmutable::now(),
            'automatic' => self::isAutomatic($row['internetMessageHeaders'] ?? null),
            'files' => ($row['hasAttachments'] ?? false) === true || (is_string($text) && str_contains($text, '[cid:')),
        ];
    }

    /** An out-of-office answer or a mail about a failed delivery (RFC 3834), which nobody has to answer. */
    private static function isAutomatic(mixed $headers): bool
    {
        foreach (is_array($headers) ? $headers : [] as $header) {
            if (is_array($header) && is_string($header['name'] ?? null) && is_string($header['value'] ?? null)
                && strcasecmp($header['name'], 'Auto-Submitted') === 0 && ! str_starts_with(strtolower(trim($header['value'])), 'no')) {
                return true;
            }
        }

        return false;
    }

    private static function key(mixed $messageId): ?string
    {
        return is_string($messageId) && $messageId !== '' ? hash('sha256', $messageId) : null;
    }

    /** An id of Microsoft that is longer than the column can never be the same as one that was kept. */
    private static function short(mixed $id): ?string
    {
        return is_string($id) && $id !== '' && strlen($id) <= 255 ? $id : null;
    }

    private static function line(mixed $value, int $max): string
    {
        return is_string($value) ? mb_substr(trim((string) preg_replace('/[\p{C}\s]+/u', ' ', mb_scrub($value))), 0, $max) : '';
    }

    private static function fileName(mixed $name): string
    {
        $clean = str_replace(['/', '\\', '"'], '-', self::line($name, 200));

        return $clean === '' ? 'bijlage' : $clean;
    }

    private function url(string $site, string $path): string
    {
        return 'https://graph.microsoft.com/v1.0/users/'.rawurlencode(Inquiry::SITES[$site]['mailbox']).$path;
    }

    /** Ids stay the same when a mail moves to another folder. */
    private function request(): PendingRequest
    {
        // Every call passes here, so a copy of production on a test server cannot mail anybody either.
        if (! self::allowed()) {
            throw new RuntimeException('Dit is een testomgeving: die gebruikt de postvakken niet.');
        }

        return Http::withToken($this->tokens->token(self::credentials()))->withHeaders(['Prefer' => 'IdType="ImmutableId"'])->acceptJson()->timeout(30)->withoutRedirecting();
    }

    /** @throws RuntimeException With what failed and the code of Microsoft, never the content of a mail. */
    private function ok(Response $response, string $doing): Response
    {
        if ($response->successful()) {
            return $response;
        }
        if ($response->status() === 401) {
            $this->tokens->forget();
        }
        $code = $response->json('error.code');

        throw new RuntimeException("Microsoft weigerde {$doing} (HTTP {$response->status()}".(is_string($code) ? ', '.mb_substr($code, 0, 60) : '').').');
    }

    private static function credentials(): MailCredentials
    {
        $settings = new Settings;

        // The sender is the mailbox of the site; the field only tells that the rest is complete.
        return new MailCredentials($settings->string('inquiryMailTenantId'), $settings->string('inquiryMailClientId'), $settings->string('inquiryMailSecret'), Inquiry::SITES[Inquiry::SHOP]['mailbox']);
    }
}
