<?php

namespace App\Domains\Purchasing\Parcels;

use App\Domains\Mail\MailPatterns;
use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Settings\CompanyProfile;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

/**
 * Tells our own people that the supplier entered tracking links (Melding: TAK-0650): whoever sent the order, else the company
 * address. The links themselves are not in the mail: nobody has to click on what a stranger typed.
 */
final class SupplierTrackingNotice
{
    public function __construct(private readonly CompanyProfile $profile, private readonly SupplierLinks $links) {}

    public function send(PurchaseOrder $order, int $parcels): void
    {
        $sender = $order->mail_sent_by === null ? null : User::query()->whereKey($order->mail_sent_by)->whereNull('disabled_at')->value('email');
        $to = is_string($sender) ? $sender : $this->profile->get()['email'];
        if (preg_match(MailPatterns::ADDRESS, $to) !== 1) {
            return;
        }
        Mail::to($to)->queue(new SupplierTrackingNoticeMail($order->number, $parcels, $this->links->origin().'/app/inkooporders/'.$order->id));
    }
}
