<?php

namespace App\Domains\Mail\Console;

use App\Domains\Mail\TestMail;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;

/**
 * Check before the switch-over: queues a test mail, so it travels the real path (queue worker -> Microsoft Graph).
 */
final class SendTestMailCommand extends Command
{
    protected $signature = 'mail:test {to : Ontvanger}';

    protected $description = 'Zet een testmail in de wachtrij (controle van de mailkoppeling)';

    public function handle(): int
    {
        $to = (string) $this->argument('to');
        if (Validator::make(['to' => $to], ['to' => ['required', 'email:rfc']])->fails()) {
            $this->error('Ongeldig e-mailadres.');

            return self::FAILURE;
        }

        Mail::to($to)->queue(new TestMail);
        $this->info('Testmail in de wachtrij gezet. Controleer de inbox en anders `php artisan queue:failed`.');

        return self::SUCCESS;
    }
}
