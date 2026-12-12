<?php

namespace App\Domains\Settings;

/**
 * What kind of value a setting holds. `Internal` settings have their own screen and API (modules, theme,
 * document layout) and are left out of Beheer > Instellingen.
 */
enum SettingType: string
{
    case Bool = 'bool';
    case Int = 'int';
    case Choice = 'choice';
    case Url = 'url';
    case Text = 'text';
    case Secret = 'secret';
    case Internal = 'internal';
}
