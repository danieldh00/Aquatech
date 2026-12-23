<?php

namespace App\Domains\Webshop\Returns;

use App\Domains\Mail\MailTemplate;
use App\Domains\Mail\MailTexts;

/**
 * The texts of the return mails, word for word as the old shop sent them (hub/backend/src/webshop/web-returns-mail.js,
 * mail types `retour_ontvangen`, `retour_goedgekeurd`, `retour_afgewezen` and `retour_afgehandeld`, plus the notice of
 * a new request to the company): the return with its order number, the approved and the not approved lines, the reason
 * and the customer's explanation, the return address, and on completion the credit note.
 * `tests/Unit/Pariteit/RetourmailTest.php` holds it to the old output.
 *
 * @phpstan-type MailedReturn array{number: string, status: string, order_number: string, name: string, email: string, reason: string, note: ?string, decision_note: ?string, lines: list<array{code: string, name: string, requested_qty: int, qty: int}>, return_address: string, credit: array{number: string, status: string, several?: bool}|null}
 */
final class ReturnText
{
    /** The reasons as the customer chose them (old web-returns.js REASONS). */
    public const array REASONS = ['niet_nodig' => 'Niet meer nodig', 'verkeerd' => 'Verkeerd besteld', 'defect' => 'Defect of beschadigd', 'anders' => 'Anders'];

    /** @var array<string, array{subject: string, body: string}> */
    public const array TYPES = [
        'aangevraagd' => ['subject' => 'We hebben je retour {nummer} ontvangen', 'body' => "Beste {klant},\n\nWe hebben je retouraanvraag ontvangen. We beoordelen hem zo snel mogelijk en laten je weten hoe je de artikelen kunt terugsturen.\n\n{specificatie}"],
        'goedgekeurd' => ['subject' => 'Je retour {nummer} is goedgekeurd', 'body' => "Beste {klant},\n\nJe retour is goedgekeurd. {instructie}\n\n{specificatie}\n\nZodra we de artikelen hebben ontvangen, ontvang je de creditnota."],
        'afgewezen' => ['subject' => 'Je retour {nummer} is afgewezen', 'body' => "Beste {klant},\n\nHelaas kunnen we je retour niet accepteren.\n\nReden: {reden}\n\n{specificatie}\n\nHeb je vragen? Antwoord dan op deze mail."],
        'afgerond' => ['subject' => 'Je retour {nummer} is ontvangen en afgehandeld', 'body' => "Beste {klant},\n\n{afhandeling}\n\n{specificatie}"],
    ];

    /**
     * Subject and paragraphs of the mail to the customer for the status of the return.
     *
     * @param  MailedReturn  $return
     * @return array{subject: string, paragraphs: list<string>}
     */
    public static function customer(array $return): array
    {
        $status = isset(self::TYPES[$return['status']]) ? $return['status'] : 'aangevraagd';
        $type = MailTexts::resolve('return_'.$status, self::TYPES[$status]);
        $decision = (string) $return['decision_note'];
        $number = $return['number'];
        $instruction = ($return['return_address'] !== ''
            ? "Stuur de artikelen terug naar:\n".$return['return_address']."\n\nVermeld retournummer {$number} in het pakket."
            : "Het retouradres ontvang je van ons; antwoord op deze mail als je het nog niet hebt. Vermeld retournummer {$number} in het pakket.")
            .($decision !== '' ? "\n\n".$decision : '');
        $credit = $return['credit'];
        $values = [
            'klant' => $return['name'],
            'nummer' => $number,
            'specificatie' => self::details($return),
            'instructie' => $instruction,
            'reden' => $decision,
            'afhandeling' => 'We hebben de artikelen van je retour ontvangen.'.($credit !== null
                ? ($credit['several'] ?? false
                    ? ' Je creditnota\'s '.$credit['number'].' zijn aangemaakt'.($credit['status'] === 'concept' ? ' en volgen zo snel mogelijk' : ' en komen apart in je mailbox').'.'
                    : ' Je creditnota '.$credit['number'].' is aangemaakt'.($credit['status'] === 'concept' ? ' en volgt zo snel mogelijk' : ' en komt apart in je mailbox').'.')
                : ' Je ontvangt de creditnota van ons.'),
        ];

        return ['subject' => MailTemplate::subject($type['subject'], $values), 'paragraphs' => MailTemplate::paragraphs($type['body'], $values)];
    }

    /**
     * Subject and paragraphs of the notice of a new request to the company.
     *
     * @param  MailedReturn  $return
     * @return array{subject: string, paragraphs: list<string>}
     */
    public static function company(array $return): array
    {
        return [
            'subject' => 'Nieuwe retouraanvraag '.$return['number'],
            'paragraphs' => ['Nieuwe retouraanvraag van '.$return['name'].' ('.$return['email'].').', self::details($return)],
        ];
    }

    /**
     * The return with its order, the (approved and not approved) lines, the reason and the explanation.
     *
     * @param  MailedReturn  $return
     */
    private static function details(array $return): string
    {
        $text = self::lines(...);
        $approved = array_values(array_filter($return['lines'], static fn (array $line): bool => $line['qty'] > 0));
        $declined = [];
        foreach ($return['lines'] as $line) {
            if ($line['requested_qty'] > $line['qty']) {
                $declined[] = ['qty' => $line['requested_qty'] - $line['qty'], 'name' => $line['name'], 'code' => $line['code']];
            }
        }
        $note = (string) $return['note'];

        return 'Retour '.$return['number'].' bij bestelling '.$return['order_number']."\n\n"
            .($declined !== [] ? "Goedgekeurd:\n" : '').$text($approved)
            .($declined !== [] ? "\n\nNiet goedgekeurd:\n".$text($declined) : '')
            ."\n\nReden: ".(self::REASONS[$return['reason']] ?? '').($note !== '' ? "\nToelichting: ".$note : '');
    }

    /**
     * One line per article: "qty × name (code)".
     *
     * @param  list<array{code: string, name: string, qty: int}>  $lines
     */
    private static function lines(array $lines): string
    {
        $rows = [];
        foreach ($lines as $line) {
            $rows[] = $line['qty'].' × '.$line['name'].' ('.$line['code'].')';
        }

        return implode("\n", $rows);
    }
}
