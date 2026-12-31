<?php

namespace App\Domains\Inquiries\Lessons;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One sentence learned from an aanvraag, with the question it is about (ADR 0194). Never holds anything about a customer
 * (LessonText), because it stays when the aanvraag is deleted. `uses` counts the aanvragen it was for, deleted ones too.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $site
 * @property string $kind
 * @property string $question
 * @property string $lesson
 * @property int $uses
 */
final class InquiryLesson extends Model
{
    use BelongsToTenant, HasUuids;

    /** @var list<string> */
    protected $fillable = [];

    /** @return array{id: string, site: string, question: string, lesson: string, uses: int} */
    public function describe(): array
    {
        return ['id' => $this->id, 'site' => $this->site, 'question' => $this->question, 'lesson' => $this->lesson, 'uses' => $this->uses];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['uses' => 'integer', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }
}
