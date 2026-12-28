<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * A queued mail sits in the jobs table until a worker sends it. Every queued mail that carries customer data (names,
 * addresses, links with tokens, report texts) is encrypted there with ShouldBeEncrypted. A new queued mail without it
 * fails here; a mail that really carries no customer data goes on the allow-list with a reason.
 */
final class QueuedMailEncryptionTest extends TestCase
{
    /** Queued mails that carry no customer data, with the reason. */
    private const array PLAIN = [
        'News/NewsMail.php' => 'internal news to colleagues',
        'Mail/TestMail.php' => 'fixed test text to the sender',
        'Mail/RenderedMail.php' => 'layout preview with sample data to the sender',
        'Auth/WrongCodesMail.php' => 'only the time of wrong codes on the own account',
        'Auth/SecurityChangeMail.php' => 'only the kind and time of a change to the own account',
    ];

    public function test_every_queued_mail_with_customer_data_is_encrypted(): void
    {
        $root = dirname(__DIR__, 2).'/app/Domains/';
        $checked = 0;
        foreach ($this->phpFiles($root) as $path) {
            $source = (string) file_get_contents($path);
            if (! preg_match('/class \w+ extends Mailable implements ([^\n{]+)/', $source, $match) || ! str_contains($match[1], 'ShouldQueue')) {
                continue;
            }
            $checked++;
            $relative = substr($path, strlen($root));
            if (isset(self::PLAIN[$relative])) {
                continue;
            }
            $this->assertStringContainsString('ShouldBeEncrypted', $match[1], $relative.' is queued without ShouldBeEncrypted.');
        }
        $this->assertGreaterThan(20, $checked);
    }

    /**
     * All PHP files under a folder.
     *
     * @return list<string>
     */
    private function phpFiles(string $dir): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }
        sort($files);

        return $files;
    }
}
