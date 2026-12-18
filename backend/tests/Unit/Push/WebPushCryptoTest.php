<?php

namespace Tests\Unit\Push;

use App\Domains\Push\PushDevices;
use App\Domains\Push\WebPushCrypto;
use PHPUnit\Framework\TestCase;

/**
 * The own Web Push cryptography (Melding: TAK-0146, ADR 0153) against the test vector of RFC 8291 appendix A, the VAPID
 * signature against openssl itself, and the list of push services the server may call.
 */
final class WebPushCryptoTest extends TestCase
{
    private static function decoded(string $text): string
    {
        $bytes = WebPushCrypto::base64UrlDecode($text);
        self::assertIsString($bytes);

        return $bytes;
    }

    public function test_the_message_is_encrypted_exactly_as_rfc_8291_appendix_a(): void
    {
        $body = WebPushCrypto::encrypt(
            'When I grow up, I want to be a watermelon',
            self::decoded('BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4'),
            self::decoded('BTBZMqHH6r4Tts7J_aSIgg'),
            self::decoded('DGv6ra1nlYgDCS1FRnbzlw'),
            [
                'private' => self::decoded('yfWPiYE-n46HLnH0KqZOF1fJJU3MYrct3AELtAQ-oRw'),
                'public' => self::decoded('BP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A8'),
            ],
        );

        $this->assertSame(
            'DGv6ra1nlYgDCS1FRnbzlwAAEABBBP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A_yl95bQpu6cVPTpK4Mqgkf1CXztLVBSt2Ks3oZwbuwXPXLWyouBWLVWGNWQexSgSxsj_Qulcy4a-fN',
            WebPushCrypto::base64UrlEncode($body),
        );
    }

    public function test_every_message_gets_a_new_salt_and_server_key(): void
    {
        $phone = WebPushCrypto::newKeyPair();
        $first = WebPushCrypto::encrypt('{}', $phone['public'], random_bytes(16));
        $second = WebPushCrypto::encrypt('{}', $phone['public'], random_bytes(16));

        $this->assertNotSame(substr($first, 0, 16), substr($second, 0, 16));
        $this->assertNotSame(substr($first, 21, 65), substr($second, 21, 65));
        $this->assertSame(65, ord($first[20]));
    }

    public function test_invalid_phone_keys_are_refused(): void
    {
        $this->expectException(\RuntimeException::class);
        WebPushCrypto::encrypt('{}', str_repeat("\x04", 10), random_bytes(16));
    }

    public function test_the_vapid_token_is_a_valid_es256_jwt(): void
    {
        $keys = WebPushCrypto::newKeyPair();
        $token = WebPushCrypto::vapidToken('https://fcm.googleapis.com', 'https://example.nl', 1_900_000_000, $keys);
        [$header, $claims, $signature] = explode('.', $token);

        $this->assertSame(['typ' => 'JWT', 'alg' => 'ES256'], json_decode(self::decoded($header), true));
        $this->assertSame(['aud' => 'https://fcm.googleapis.com', 'exp' => 1_900_000_000, 'sub' => 'https://example.nl'], json_decode(self::decoded($claims), true));
        $raw = self::decoded($signature);
        $this->assertSame(64, strlen($raw));

        $integer = static function (string $bytes): string {
            $bytes = ltrim($bytes, "\x00");
            if (ord($bytes[0]) & 0x80) {
                $bytes = "\x00".$bytes;
            }

            return "\x02".pack('C', strlen($bytes)).$bytes;
        };
        $sequence = $integer(substr($raw, 0, 32)).$integer(substr($raw, 32));
        $der = "\x30".pack('C', strlen($sequence)).$sequence;
        $this->assertSame(1, openssl_verify($header.'.'.$claims, $der, WebPushCrypto::publicKey($keys['public']), OPENSSL_ALGO_SHA256));
    }

    public function test_only_the_push_services_of_the_big_browsers_are_called(): void
    {
        foreach ([
            'https://fcm.googleapis.com/fcm/send/abc',
            'https://updates.push.services.mozilla.com/wpush/v2/abc',
            'https://web.push.apple.com/QGx',
            'https://wns2-par02p.notify.windows.com/w/?token=abc',
        ] as $allowed) {
            $this->assertTrue(PushDevices::allowedEndpoint($allowed), $allowed);
        }
        foreach ([
            'http://fcm.googleapis.com/fcm/send/abc',
            'https://fcm.googleapis.com:8443/fcm/send/abc',
            'https://user:pass@fcm.googleapis.com/x',
            'https://fcm.googleapis.com.evil.nl/x',
            'https://evilpush.apple.com.nl/x',
            'https://push.apple.com/x',
            'https://127.0.0.1/x',
            'https://localhost/x',
            'https://fcm.googleapis.com/'.str_repeat('a', 1000),
        ] as $refused) {
            $this->assertFalse(PushDevices::allowedEndpoint($refused), $refused);
        }
    }
}
