<?php

namespace App\Domains\Mail;

use App\Support\TestStand;
use Illuminate\Mail\Transport\LogTransport;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

/**
 * The transport of the `log` mailer. Server environment says `log` (the default of ops/stack.env.example), but when
 * the organisation has filled in Microsoft Graph in the settings (ADR 0047) the mail must really go out: the choice is
 * made on every send, so a change of the settings applies without restarting the queue worker. The test stack
 * switches this off (MAIL_SETTINGS_WIN=false) and logs; as a test stand it still sends what TestStand lets through.
 */
final class MailerSwitch extends AbstractTransport
{
    private readonly LogTransport $log;

    public function __construct(
        private readonly MailAccount $account,
        private readonly GraphTokenProvider $tokens,
        LoggerInterface $logger,
    ) {
        parent::__construct();
        $this->log = new LogTransport($logger);
    }

    public function __toString(): string
    {
        return 'log';
    }

    /** Whether a send now goes through Graph. */
    public static function usesGraph(MailAccount $account): bool
    {
        return config()->boolean('mail.settings_win') && $account->hasOwnSettings();
    }

    protected function doSend(SentMessage $message): void
    {
        $real = self::usesGraph($this->account) || (TestStand::maySend($message->getEnvelope()) && $this->account->hasOwnSettings());
        $transport = $real ? new GraphTransport($this->tokens, $this->account) : $this->log;
        $transport->send($message->getOriginalMessage(), $message->getEnvelope());
    }
}
