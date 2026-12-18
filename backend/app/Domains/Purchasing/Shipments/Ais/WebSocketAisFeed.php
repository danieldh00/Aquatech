<?php

namespace App\Domains\Purchasing\Shipments\Ais;

/**
 * Reads the aisstream.io websocket (wss://stream.aisstream.io/v0/stream) with a minimal RFC 6455 client, so no
 * dependency is needed. Subscribes to ShipStaticData only (IMO, ETA and destination live there).
 */
final class WebSocketAisFeed implements AisFeed
{
    private const string HOST = 'stream.aisstream.io';

    /** The most ships one subscription may filter on. */
    public const int MAX_MMSIS = 50;

    /** @var resource|null */
    private $socket = null;

    public function listen(string $apiKey, array $mmsis, int $seconds, callable $onMessage): ?string
    {
        $error = $this->connect();
        if ($error !== null) {
            return $error;
        }
        $subscription = ['APIKey' => $apiKey, 'BoundingBoxes' => [[[-90, -180], [90, 180]]], 'FilterMessageTypes' => ['ShipStaticData']];
        if ($mmsis !== []) {
            // The caller sends at most MAX_MMSIS per round (the feed accepts 50).
            $subscription['FiltersShipMMSI'] = array_slice($mmsis, 0, self::MAX_MMSIS);
        }
        $this->send(json_encode($subscription, JSON_THROW_ON_ERROR));

        $deadline = time() + $seconds;
        try {
            while (time() < $deadline) {
                $text = $this->receive(min(5, max(1, $deadline - time())));
                if ($text === null) {
                    if ($this->socket === null) {
                        return 'De verbinding met aisstream.io is verbroken.';
                    }

                    continue;
                }
                $message = json_decode($text, true);
                if (! is_array($message)) {
                    continue;
                }
                if (isset($message['error']) && is_string($message['error'])) {
                    return $message['error'];
                }
                $typed = [];
                foreach ($message as $key => $value) {
                    if (is_string($key)) {
                        $typed[$key] = $value;
                    }
                }
                if ($onMessage($typed)) {
                    break;
                }
            }
        } finally {
            $this->close();
        }

        return null;
    }

    private function connect(): ?string
    {
        $context = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => self::HOST]]);
        $socket = @stream_socket_client('ssl://'.self::HOST.':443', $code, $message, 15, STREAM_CLIENT_CONNECT, $context);
        if ($socket === false) {
            return 'Geen verbinding met aisstream.io ('.$message.').';
        }
        $this->socket = $socket;
        $key = base64_encode(random_bytes(16));
        fwrite($socket, "GET /v0/stream HTTP/1.1\r\nHost: ".self::HOST."\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Key: {$key}\r\nSec-WebSocket-Version: 13\r\n\r\n");
        stream_set_timeout($socket, 10);
        $header = '';
        while (! str_contains($header, "\r\n\r\n")) {
            $line = fgets($socket);
            if ($line === false) {
                $this->close();

                return 'aisstream.io gaf geen antwoord op de verbinding.';
            }
            $header .= $line;
        }
        if (! str_starts_with($header, 'HTTP/1.1 101')) {
            $this->close();

            return 'aisstream.io weigerde de verbinding.';
        }

        return null;
    }

    /** Sends one masked text frame (clients must mask, RFC 6455 §5.3). */
    private function send(string $payload): void
    {
        $length = strlen($payload);
        $frame = chr(0x81);
        if ($length < 126) {
            $frame .= chr((0x80 | $length) & 0xFF);
        } elseif ($length < 65536) {
            $frame .= chr(0x80 | 126).pack('n', $length);
        } else {
            $frame .= chr(0x80 | 127).pack('J', $length);
        }
        $mask = random_bytes(4);
        $masked = '';
        for ($index = 0; $index < $length; $index++) {
            $masked .= $payload[$index] ^ $mask[$index % 4];
        }
        if ($this->socket !== null) {
            fwrite($this->socket, $frame.$mask.$masked);
        }
    }

    /**
     * Reads one frame; returns its text, or null on a timeout, a ping (answered) or a frame that is not text.
     */
    private function receive(int $timeoutSeconds): ?string
    {
        $socket = $this->socket;
        if ($socket === null) {
            return null;
        }
        stream_set_timeout($socket, $timeoutSeconds);
        $head = $this->read(2);
        if ($head === null) {
            return null;
        }
        $opcode = ord($head[0]) & 0x0F;
        $length = ord($head[1]) & 0x7F;
        if ($length === 126 || $length === 127) {
            $extra = $this->read($length === 126 ? 2 : 8);
            $unpacked = $extra === null ? false : unpack($length === 126 ? 'n' : 'J', $extra);
            $value = is_array($unpacked) ? ($unpacked[1] ?? null) : null;
            if (! is_int($value)) {
                // A frame cut in half cannot be resumed: end the round instead of reading the rest as a new frame.
                $this->close();

                return null;
            }
            $length = $value;
        }
        if ($length > 4_000_000) {
            $this->close();

            return null;
        }
        $payload = $length > 0 ? $this->read($length) : '';
        if ($payload === null) {
            $this->close();

            return null;
        }
        if ($opcode === 0x8) {
            // The server closes the connection.
            $this->close();

            return null;
        }
        if ($opcode === 0x9) {
            $this->sendControl(0xA, $payload);

            return null;
        }

        return in_array($opcode, [0x1, 0x2], true) ? $payload : null;
    }

    /** Reads exactly `$bytes` bytes, or null on a timeout or a closed connection. */
    private function read(int $bytes): ?string
    {
        $data = '';
        while (strlen($data) < $bytes && $this->socket !== null) {
            $chunk = fread($this->socket, max(1, $bytes - strlen($data)));
            if ($chunk === false || $chunk === '') {
                if ($data !== '' || feof($this->socket)) {
                    // Part of a frame arrived before the timeout: the stream is out of step, so end it.
                    $this->close();
                }

                return null;
            }
            $data .= $chunk;
        }

        return $data;
    }

    private function sendControl(int $opcode, string $payload): void
    {
        $mask = random_bytes(4);
        $masked = '';
        for ($index = 0; $index < strlen($payload); $index++) {
            $masked .= $payload[$index] ^ $mask[$index % 4];
        }
        if ($this->socket !== null && strlen($payload) < 126) {
            fwrite($this->socket, chr((0x80 | $opcode) & 0xFF).chr((0x80 | strlen($payload)) & 0xFF).$mask.$masked);
        }
    }

    private function close(): void
    {
        if ($this->socket !== null) {
            fclose($this->socket);
            $this->socket = null;
        }
    }
}
