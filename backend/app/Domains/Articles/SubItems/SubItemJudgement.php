<?php

namespace App\Domains\Articles\SubItems;

use App\Domains\Articles\Article;

/** What saving does with one row of the Subartikelen list, and what the column "Melding" says about it (Melding: TAK-0643). */
final readonly class SubItemJudgement
{
    /** The number of an existing sub-article is saved. */
    public const string SAVE = 'save';

    public const string CREATE = 'create';

    /** An existing loose article comes under this main product. */
    public const string LINK = 'link';

    /** The user has to choose: link the article that looks like it, or make a new one. */
    public const string ASK = 'ask';

    /** A new row that misses a code or an option value. */
    public const string INCOMPLETE = 'incomplete';

    public const string REFUSE = 'refuse';

    public function __construct(
        public string $action,
        public string $message = '',
        public ?Article $article = null,
        /** The code of the new article. */
        public string $code = '',
        /** Whether the article of a doubtful row can come under this main product. */
        public bool $linkable = false,
    ) {}

    public function saves(): bool
    {
        return in_array($this->action, [self::SAVE, self::CREATE, self::LINK], true);
    }

    /**
     * @return array{action: string, message: string, linkable: bool, article: array{id: string, code: string, name: string}|null}
     */
    public function toArray(): array
    {
        return [
            'action' => $this->action,
            'message' => $this->message,
            'linkable' => $this->linkable,
            'article' => $this->article === null ? null : ['id' => $this->article->id, 'code' => $this->article->code, 'name' => $this->article->name],
        ];
    }
}
