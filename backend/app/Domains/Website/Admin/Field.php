<?php

namespace App\Domains\Website\Admin;

/** One field of a form for content of the website: how the screen shows it and what it accepts. */
final readonly class Field
{
    /**
     * @param  'text'|'area'|'html'|'image'|'number'|'slug'|'check'|'links'  $type
     * @param  list<string>  $rules
     */
    private function __construct(
        public string $name,
        public string $label,
        public string $type,
        public array $rules,
        public string $section = '',
        public ?string $hint = null,
        public bool $required = false,
    ) {}

    public static function text(string $name, string $label, bool $required = false, string $section = '', ?string $hint = null): self
    {
        return new self($name, $label, 'text', ['string', 'max:255'], $section, $hint, $required);
    }

    public static function area(string $name, string $label, bool $required = false, string $section = '', ?string $hint = null): self
    {
        return new self($name, $label, 'area', ['string', 'max:20000'], $section, $hint, $required);
    }

    /** On is '1', off is empty. */
    public static function check(string $name, string $label, string $section = ''): self
    {
        return new self($name, $label, 'check', ['string', 'in:1'], $section);
    }

    /** A list of links: one per line, "text | address". */
    public static function links(string $name, string $label, string $section = '', ?string $hint = null): self
    {
        return new self($name, $label, 'links', ['string', 'max:5000'], $section, $hint, true);
    }

    public static function html(string $name, string $label): self
    {
        // Room for texts of the old CMS with images inside them.
        return new self($name, $label, 'html', ['string', 'max:1000000'], 'Teksten');
    }

    /** The path of an image in the library. */
    public static function image(string $name, string $label): self
    {
        return new self($name, $label, 'image', ['string', 'max:255'], "Foto's");
    }

    public static function number(string $name, string $label): self
    {
        return new self($name, $label, 'number', ['integer', 'between:1,999'], required: true);
    }

    /** The last part of an address; the screen fills it in from the title. */
    public static function slug(): self
    {
        return new self('slug', 'URL', 'slug', ['string', 'max:255', 'regex:~^[^/?#%\\\\\s]+$~u', 'not_in:.,..'], '',
            'Het laatste deel van het adres. Wijzig dit niet bij een bestaande pagina: Google en andere sites kennen het oude adres.', true);
    }

    /** @return list<self> The fields for search engines, the same everywhere. */
    public static function meta(): array
    {
        return [
            self::area('meta_description', 'Meta omschrijving', section: 'Zoekmachines'),
            self::area('meta_keywords', 'Meta keywords', section: 'Zoekmachines', hint: 'Google gebruikt dit veld niet.'),
            self::text('meta_author', 'Meta auteur', section: 'Zoekmachines'),
        ];
    }

    /** @return list<self> */
    public static function texts(): array
    {
        return array_map(static fn (int $number): self => self::html("text{$number}", "Tekst {$number}"), range(1, 6));
    }

    /** @return array{name: string, label: string, type: string, section: string, hint: string|null, required: bool, locked: bool} */
    public function toArray(bool $locked): array
    {
        return [
            'name' => $this->name, 'label' => $this->label, 'type' => $this->type, 'section' => $this->section,
            'hint' => $this->hint, 'required' => $this->required, 'locked' => $locked,
        ];
    }
}
