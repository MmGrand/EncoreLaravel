<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Вариант ответа на вопрос квиза.
 *
 * @property int $id Идентификатор варианта.
 * @property int $question_id Идентификатор вопроса, к которому относится вариант.
 * @property string $text Текст варианта ответа.
 * @property bool $is_correct Признак правильного ответа.
 * @property int $position Порядковый номер варианта в вопросе.
 * @property Carbon $created_at Время создания варианта.
 * @property Carbon $updated_at Время последнего изменения варианта.
 * @property-read Question $question Вопрос, к которому относится вариант.
 */
#[Fillable(['text', 'is_correct', 'position'])]
class Option extends Model
{
    protected function casts(): array
    {
        return ['is_correct' => 'boolean'];
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }
}
