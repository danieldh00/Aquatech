<?php

/*
 * Dutch texts of the Team domain (roles, rights, staff accounts; ADR 0020).
 */
return [
    'forbidden' => 'Je hebt geen rechten voor deze actie.',
    'account_disabled' => 'Dit account is uitgeschakeld.',

    'right_unknown' => 'Onbekend recht.',
    'right_locked' => 'Het recht ":right" is alleen voor de rol Beheerder.',
    'right_wrong_kind' => 'Het recht ":right" past niet bij deze soort rol.',

    'import_money_columns' => 'Dit bestand heeft kolommen met prijzen of waarden: :columns. Die kan alleen een beheerder inlezen. Verwijder deze kolommen en probeer het opnieuw.',

    'role_name_invalid' => 'Kies een naam die met een letter begint en minstens twee letters of cijfers heeft.',
    'role_name_taken' => 'Er is al een rol met deze naam.',
    'role_locked' => 'De rol Beheerder ligt vast en is niet te wijzigen.',
    'role_default' => 'Een standaardrol is niet te verwijderen.',
    'role_in_use' => '{1} Deze rol heeft nog 1 gebruiker. Geef die eerst een andere rol.|[2,*] Deze rol heeft nog :count gebruikers. Geef hen eerst een andere rol.',

    'last_admin_role' => 'Dit is de laatste actieve beheerder. Geef eerst iemand anders de rol Beheerder.',
    'last_admin_disable' => 'De laatste actieve beheerder is niet uit te schakelen.',
    'disable_self' => 'Je kunt je eigen account niet uitschakelen.',
    'delete_self' => 'Je kunt je eigen account niet verwijderen.',
    'last_admin_delete' => 'De laatste actieve beheerder is niet te verwijderen. Maak eerst een andere beheerder aan.',
    'delete_password_wrong' => 'Je wachtwoord klopt niet.',
    'two_factor_self' => 'Je eigen tweestapsverificatie beheer je bij Beveiliging.',

    'invite_disabled' => 'Dit account is uitgeschakeld. Schakel het eerst weer in.',
    'invite_sent' => 'De mail om een wachtwoord in te stellen is verstuurd.',
    'app_invite_sent' => 'De uitnodiging voor de mobiele app is verstuurd.',
    'app_invite_no_right' => 'Dit account heeft het recht Mobiele app niet. Zet het eerst aan bij de rol of bij deze persoon.',
];
