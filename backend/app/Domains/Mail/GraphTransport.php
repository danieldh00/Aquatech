<?php

namespace App\Domains\Mail;

use App\Domains\Settings\DocumentLayout;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Message;
use Symfony\Component\Mime\MessageConverter;
use Throwable;

/**
 * Laravel mail transport `graph`: sends through Microsoft Graph /users/{sender}/sendMail (ADR 0019).
 *
 * Always sends as the configured sender mailbox, whatever From the message carries; Exchange Online
 * RBAC for Applications limits the app registration to that mailbox. Mail is sent from queued
 * jobs only: the queue container has egress, the app container has not.
 *
 * Files go inside the request, which Microsoft documents for attachments below 3 MB; above that it wants a draft with an
 * upload session, and that needs Mail.ReadWrite on the mailbox. So a screen where people choose files to mail refuses
 * more than MAX_ATTACHMENT_BYTES together (Melding: TAK-0394).
 */
final class GraphTransport extends AbstractTransport
{
    /** Most bytes of attachments in one mail. */
    public const int MAX_ATTACHMENT_BYTES = 3 * 1024 * 1024;

    public function __construct(
        private readonly GraphTokenProvider $tokens,
        private readonly MailAccount $account,
    ) {
        parent::__construct();
    }

    public function __toString(): string
    {
        return 'graph';
    }

    protected function doSend(SentMessage $message): void
    {
        $credentials = $this->account->credentials();
        $sender = $credentials->sender;
        // config/mail.php falls back to an example.com placeholder when MAIL_FROM_ADDRESS is empty.
        if ($sender === '' || str_ends_with(strtolower($sender), '@example.com')) {
            throw new RuntimeException('Microsoft Graph sender mailbox is not configured (Beheer > Koppelingen > Microsoft 365, or MAIL_FROM_ADDRESS).');
        }

        $response = Http::withToken($this->tokens->token($credentials))
            ->acceptJson()
            ->timeout(30)
            ->post('https://graph.microsoft.com/v1.0/users/'.rawurlencode($sender).'/sendMail', [
                'message' => self::payload($message),
                'saveToSentItems' => true,
            ]);

        if ($response->status() === 401) {
            $this->tokens->forget();
        }

        // Graph answers 202 Accepted. Anything else fails the job, so the queue retries it.
        if ($response->status() !== 202) {
            if ($response->status() === 413) {
                throw new RuntimeException('Microsoft Graph sendMail failed with HTTP 413: de mail met bijlagen is te groot voor Microsoft 365. Stuur minder of kleinere bijlagen mee.');
            }
            $code = $response->json('error.code');

            throw new RuntimeException('Microsoft Graph sendMail failed with HTTP '.$response->status().(is_string($code) ? " ({$code})" : '').'.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function payload(SentMessage $message): array
    {
        $original = $message->getOriginalMessage();
        if (! $original instanceof Message) {
            throw new RuntimeException('Microsoft Graph transport needs a MIME message.');
        }
        $email = MessageConverter::toEmail($original);
        $html = $email->getHtmlBody();
        $text = $email->getTextBody();
        if ($html !== null) {
            $html = self::framed(self::stringBody($html), self::kind($email), MailSite::of($email->getHeaders()->get(MailSite::HEADER)?->getBodyAsString()));
        }

        $payload = [
            'subject' => (string) $email->getSubject(),
            'body' => $html !== null
                ? ['contentType' => 'HTML', 'content' => self::stringBody($html)]
                : ['contentType' => 'Text', 'content' => self::stringBody($text ?? '')],
            'toRecipients' => self::recipients($email->getTo()),
        ];

        foreach (['ccRecipients' => $email->getCc(), 'bccRecipients' => $email->getBcc(), 'replyTo' => $email->getReplyTo()] as $key => $addresses) {
            if ($addresses !== []) {
                $payload[$key] = self::recipients($addresses);
            }
        }

        $attachments = [];
        foreach ($email->getAttachments() as $part) {
            $attachments[] = [
                '@odata.type' => '#microsoft.graph.fileAttachment',
                'name' => $part->getFilename() ?? 'bijlage',
                'contentType' => $part->getContentType(),
                'contentBytes' => base64_encode($part->getBody()),
            ];
        }
        if ($attachments !== []) {
            $payload['attachments'] = $attachments;
        }

        return $payload;
    }

    /** The kind of sale the mail is for (ForSalesKind); the header itself stays here. */
    private static function kind(Email $email): ?string
    {
        $kind = $email->getHeaders()->get(MailFrame::KIND_HEADER)?->getBodyAsString();

        return in_array($kind, DocumentLayout::KINDS, true) ? $kind : null;
    }

    /**
     * The HTML body in the house style of the organisation (ADR 0113). A mail is never lost over its look: when the
     * frame cannot be drawn the body goes out as it is.
     */
    private static function framed(string $html, ?string $kind, ?MailSite $site): string
    {
        try {
            return app(MailFrame::class)->wrap($html, $kind, $site);
        } catch (Throwable $error) {
            // Never the body: only that the layout fell away and why.
            Log::warning('Mail-opmaak kon niet worden toegepast', ['error' => $error::class]);

            return $html;
        }
    }

    /**
     * Symfony keeps a body as a string or a stream resource.
     */
    private static function stringBody(mixed $body): string
    {
        if (is_string($body)) {
            return $body;
        }

        return is_resource($body) ? (string) stream_get_contents($body) : '';
    }

    /**
     * @param  list<Address>|array<array-key, Address>  $addresses
     * @return list<array{emailAddress: array{address: string, name?: string}}>
     */
    private static function recipients(array $addresses): array
    {
        $list = [];
        foreach ($addresses as $address) {
            $entry = ['address' => $address->getAddress()];
            if ($address->getName() !== '') {
                $entry['name'] = $address->getName();
            }
            $list[] = ['emailAddress' => $entry];
        }

        return $list;
    }
}
