<?php

namespace App\Domains\Mail;

use App\Domains\Settings\DocumentLayout;
use App\Domains\Settings\Settings;
use Illuminate\Container\Container;

/**
 * The subject and text of the editable mail templates (setting `mailTemplates`, Beheer > Mail-opmaak). A text class asks
 * `resolve()` with its built-in text and gets the own text of the organisation when there is one, so the mail keeps its
 * old wording until someone changes it. Only changed templates are stored.
 */
final class MailTexts
{
    /** Key of the Installatie version of a template that follows the kind of sale. */
    public const string INSTALLATION_SUFFIX = '_installatie';

    public const int SUBJECT_MAX = 200;

    public const int BODY_MAX = 5000;

    public function __construct(private readonly Settings $settings) {}

    /**
     * The text a mail uses: the own one when stored, else the built-in one.
     *
     * @param  array{subject: string, body: string}  $default
     * @return array{subject: string, body: string}
     */
    public static function resolve(string $key, array $default): array
    {
        // Plain unit tests of a text class run without an application: the built-in text applies.
        if (! Container::getInstance()->bound('config')) {
            return $default;
        }

        return app(self::class)->get($key) ?? $default;
    }

    /**
     * The text of a mail that follows the kind of sale (ADR 0175): the own text of Installatie, else the text of Handel.
     *
     * @param  string|null  $kind  handel or installatie
     * @param  array{subject: string, body: string}  $default
     * @return array{subject: string, body: string}
     */
    public static function resolveForKind(string $key, ?string $kind, array $default): array
    {
        $trade = self::resolve($key, $default);

        return $kind === DocumentLayout::INSTALLATION ? self::resolve($key.self::INSTALLATION_SUFFIX, $trade) : $trade;
    }

    /**
     * The own text of one template, or null when it was never changed.
     *
     * @return array{subject: string, body: string}|null
     */
    public function get(string $key): ?array
    {
        $own = $this->settings->array('mailTemplates')[$key] ?? null;
        if (! is_array($own) || ! is_string($own['subject'] ?? null) || ! is_string($own['body'] ?? null) || trim($own['subject']) === '' || trim($own['body']) === '') {
            return null;
        }

        return ['subject' => $own['subject'], 'body' => $own['body']];
    }

    /** Stores the own text of one template. */
    public function save(string $key, string $subject, string $body): void
    {
        $all = $this->settings->array('mailTemplates');
        $all[$key] = ['subject' => trim($subject), 'body' => str_replace("\r", '', trim($body))];
        $this->settings->set('mailTemplates', $all);
    }

    /** Removes the own text: the built-in text applies again. */
    public function reset(string $key): void
    {
        $all = $this->settings->array('mailTemplates');
        unset($all[$key]);
        $all === [] ? $this->settings->forget('mailTemplates') : $this->settings->set('mailTemplates', $all);
    }
}
