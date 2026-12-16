<?php

namespace App\Domains\Push;

/**
 * One notification as the phone shows it: a title, a short text and the screen of the app it opens (a path below
 * /pwa/). `tag` makes a newer notification of the same thing replace the older one on the phone.
 */
final readonly class PushMessage
{
    public const int MAX_TITLE = 80;

    public const int MAX_BODY = 200;

    public function __construct(
        public PushTopic $topic,
        public string $title,
        public string $body,
        public string $url,
        public string $tag,
    ) {}

    /** What goes (encrypted) to the phone; sw.js reads it. */
    public function payload(): string
    {
        $url = str_starts_with($this->url, '/') && ! str_starts_with($this->url, '//') ? $this->url : '/';

        return (string) json_encode([
            'title' => mb_substr($this->title, 0, self::MAX_TITLE),
            'body' => mb_substr($this->body, 0, self::MAX_BODY),
            'url' => $url,
            'tag' => mb_substr($this->tag, 0, 64),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
