<?php

namespace App\Domains\Mail;

use Illuminate\Mail\Mailables\Headers;

/**
 * A mail that belongs to Handel or Installatie (ADR 0175): it leaves in the logo, colours and company block of that
 * kind. The kind travels as a header to the transport, which draws the frame (GraphTransport); it is never sent on.
 */
trait ForSalesKind
{
    /** Null = no kind of sale: the general company details. Also what a mail queued before this field existed has. */
    public ?string $salesKind = null;

    public function forKind(?string $kind): static
    {
        $this->salesKind = $kind;

        return $this;
    }

    public function headers(): Headers
    {
        return new Headers(text: $this->salesKind === null ? [] : [MailFrame::KIND_HEADER => $this->salesKind]);
    }
}
