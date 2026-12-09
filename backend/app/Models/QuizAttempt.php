<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Сохранённый результат прохождения квиза.
 *
 * @property int $id Идентификатор попытки.
 * @property int $quiz_id Идентификатор пройденного квиза.
 * @property int|null $user_id Идентификатор игрока.
 * @property int $score Количество набранных баллов.
 * @property int $total Общее количество баллов.
 * @property int|null $duration_ms Суммарное время ответов в миллисекундах.
 * @property string|null $idempotency_key Ключ для защиты повторной отправки результата.
 * @property string|null $answers_hash Хеш ответов для проверки повторного запроса.
 * @property array<string, mixed>|null $result_snapshot Снимок результата попытки.
 * @property Carbon $created_at Время прохождения квиза.
 * @property-read Quiz $quiz Квиз, результат прохождения которого сохранён.
 * @property-read User|null $user Пользователь, прошедший квиз.
 */
#[Fillable(['user_id', 'score', 'total', 'duration_ms', 'idempotency_key', 'answers_hash', 'result_snapshot', 'created_at'])]
class QuizAttempt extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'result_snapshot' => 'array',
        ];
    }

    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
