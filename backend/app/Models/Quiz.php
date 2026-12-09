<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Музыкальный квиз, созданный пользователем.
 *
 * @property int $id Идентификатор квиза.
 * @property int $user_id Идентификатор владельца квиза.
 * @property string $title Название квиза.
 * @property string|null $description Описание квиза.
 * @property bool $is_published Признак публикации квиза.
 * @property Carbon|null $questions_locked_at Время блокировки вопросов для рейтинга.
 * @property Carbon $created_at Время создания квиза.
 * @property Carbon $updated_at Время последнего изменения квиза.
 * @property-read User $user Владелец квиза.
 * @property-read Collection<int, Question> $questions Вопросы квиза, упорядоченные по позиции.
 * @property-read Collection<int, QuizAttempt> $attempts Попытки прохождения квиза.
 */
#[Fillable(['title', 'description'])]
class Quiz extends Model
{
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class)->orderBy('position');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class);
    }

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'questions_locked_at' => 'datetime',
        ];
    }
}
