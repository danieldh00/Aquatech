<?php

namespace App\Domains\Push;

/** How sending one notification to one phone went, with what the user can do about it (Melding: TAK-0666). */
enum PushOutcome
{
    case Sent;
    case NotAllowed;
    case Gone;
    case Unreachable;
    case Busy;
    case Refused;

    /** Null when it went well. */
    public function problem(): ?string
    {
        return match ($this) {
            self::Sent => null,
            self::NotAllowed => 'Je rol of instelling laat geen meldingen op deze telefoon toe.',
            self::Gone => 'Een telefoon was niet meer aangemeld en is weggehaald. Zet de meldingen op die telefoon opnieuw aan.',
            self::Unreachable => 'De server kan de meldingsdienst van Apple, Google of Mozilla niet bereiken. Kijk bij Beheer > Systeem > Updates of er nog een servertaak openstaat.',
            self::Busy => 'De meldingsdienst van je telefoon is nu te druk. Probeer het over een paar minuten opnieuw.',
            self::Refused => 'De meldingsdienst van je telefoon weigerde de melding. Zet de meldingen op die telefoon uit en weer aan.',
        };
    }
}
