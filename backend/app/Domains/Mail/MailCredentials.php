<?php

namespace App\Domains\Mail;

/**
 * One set of Microsoft Graph credentials plus the sender mailbox. The secret never leaves the mail transport.
 */
final readonly class MailCredentials
{
    public function __construct(
        public string $tenantId,
        public string $clientId,
        #[\SensitiveParameter] public string $clientSecret,
        public string $sender,
    ) {}

    /** All four are filled in, and the sender is not the example.com placeholder of config/mail.php. */
    public function complete(): bool
    {
        return $this->tenantId !== '' && $this->clientId !== '' && $this->clientSecret !== ''
            && $this->sender !== '' && ! str_ends_with(strtolower($this->sender), '@example.com');
    }

    /** A key that changes when the app registration or its secret changes (for the token in memory). */
    public function fingerprint(): string
    {
        return hash('sha256', $this->tenantId."\0".$this->clientId."\0".$this->clientSecret);
    }
}
