<?php

namespace App\Domains\Webshop\Http\Contact;

use App\Domains\Audit\AuditLog;
use App\Domains\Inquiries\Inquiries;
use App\Domains\Inquiries\Inquiry;
use App\Domains\Inquiries\InquiryPush;
use App\Domains\Mail\MailAccount;
use App\Domains\Settings\CompanyProfile;
use App\Domains\Settings\Spam\SpamGuard;
use App\Domains\Webshop\Contact\ContactMail;
use App\Domains\Webshop\Http\ThrottleShopVisitors;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Mail;

/**
 * A visitor sends a message from the contact page of the shop (ADR 0124, 0191). SpamGuard first (limits per visitor and
 * per address, honeypot, fill time, captcha). Then the message is kept as an aanvraag, and a mail goes to the company
 * address through the queue. Without mail or a company address the aanvraag is still there, so the visitor hears that it
 * arrived. The audit log only notes that a message came in, without name, address or text. A honeypot hit answers as if
 * it succeeded.
 */
final class ContactController
{
    public function __invoke(ContactRequest $request, SpamGuard $spam, CompanyProfile $company, MailAccount $mail, AuditLog $audit, Inquiries $inquiries, InquiryPush $push): JsonResponse
    {
        $contact = $request->contact();
        $refusal = $spam->check($request, 'contact', ThrottleShopVisitors::visitorOf($request), $contact['email'], false);
        if ($refusal !== null) {
            return $refusal['silent'] ? self::sent() : SpamGuard::response($refusal);
        }

        $inquiry = $inquiries->receive(Inquiry::SHOP, [
            'kind' => $contact['subject'], 'name' => $contact['name'], 'email' => $contact['email'],
            'phone' => $contact['phone'], 'reference' => $contact['order_number'], 'message' => $contact['message'],
        ]);
        $push->arrived($inquiry);

        $to = $company->get()['email'];
        if ($mail->source() !== 'none' && filter_var($to, FILTER_VALIDATE_EMAIL) !== false) {
            Mail::to($to)->queue(new ContactMail(
                senderName: $contact['name'],
                senderEmail: $contact['email'],
                phone: $contact['phone'],
                orderNumber: $contact['order_number'],
                subjectKey: $contact['subject'],
                messageText: $contact['message'],
            ));
        }
        $audit->record('webshop.contact_sent', null, ['onderwerp' => $contact['subject']]);

        return self::sent();
    }

    private static function sent(): JsonResponse
    {
        return new JsonResponse(['message' => __('webshop.contact_sent')], 202);
    }
}
