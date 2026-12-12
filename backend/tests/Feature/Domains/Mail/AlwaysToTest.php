<?php

namespace Tests\Feature\Domains\Mail;

use Illuminate\Mail\Message;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/**
 * The test stack (proefomgeving) runs on a copy of production: with `mail.to` set, every mail must go to that one
 * address only, never to the real recipients or their Cc/Bcc.
 */
final class AlwaysToTest extends TestCase
{
    public function test_every_mail_goes_to_the_test_address_only(): void
    {
        config([
            'mail.default' => 'array',
            'mail.to' => ['address' => 'vangbak@example.test', 'name' => 'Proefomgeving'],
        ]);
        Mail::purge('array');

        Mail::raw('Uitnodiging', function (Message $message): void {
            $message->to('medewerker@example.test')->cc('collega@example.test')->bcc('boekhouding@example.test')->subject('Test');
        });

        $sent = $this->sentEmails();
        $this->assertCount(1, $sent);
        $this->assertSame(['vangbak@example.test'], array_map(fn (Address $address) => $address->getAddress(), $sent[0]->getTo()));
        $this->assertSame([], $sent[0]->getCc());
        $this->assertSame([], $sent[0]->getBcc());
    }

    public function test_without_the_setting_mail_goes_to_its_recipient(): void
    {
        config(['mail.default' => 'array', 'mail.to' => null]);
        Mail::purge('array');

        Mail::raw('Uitnodiging', fn (Message $message) => $message->to('medewerker@example.test')->subject('Test'));

        $sent = $this->sentEmails();
        $this->assertCount(1, $sent);
        $this->assertSame(['medewerker@example.test'], array_map(fn (Address $address) => $address->getAddress(), $sent[0]->getTo()));
    }

    /**
     * @return list<Email>
     */
    private function sentEmails(): array
    {
        $transport = Mail::mailer('array')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);

        $emails = [];
        foreach ($transport->messages() as $sent) {
            $this->assertInstanceOf(SentMessage::class, $sent);
            $email = $sent->getOriginalMessage();
            $this->assertInstanceOf(Email::class, $email);
            $emails[] = $email;
        }

        return $emails;
    }
}
