<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Вопрос квиза с аудиозаписью и вариантами ответа.
 *
 * @property int $id Идентификатор вопроса.
 * @property int $quiz_id Идентификатор квиза, которому принадлежит вопрос.
 * @property string $text Текст вопроса.
 * @property string $audio_path Ключ аудиофайла или внутренний идентификатор превью.
 * @property array{id: int, title: string, artist: string}|null $deezer_track Запись Deezer для редактора и результатов.
 * @property int $audio_duration_ms Длительность аудиофайла в миллисекундах.
 * @property int $position Порядковый номер вопроса в квизе.
 * @property array{artist: string, song_title: string, alternatives: list<string>, excluded: list<string>}|null $text_answer Данные для текстового ответа.
 * @property Carbon $created_at Время создания вопроса.
 * @property Carbon $updated_at Время последнего изменения вопроса.
 * @property-read Quiz $quiz Квиз, которому принадлежит вопрос.
 * @property-read Collection<int, Option> $options Варианты ответа, упорядоченные по позиции.
 */
#[Fillable(['text', 'audio_path', 'audio_duration_ms', 'position', 'text_answer', 'deezer_track'])]
class Question extends Model
{
    protected function casts(): array
    {
        return ['text_answer' => 'array', 'deezer_track' => 'array'];
    }

    public function timeLimitMs(): int
    {
        return $this->deezer_track ? 30000 : 20000;
    }

    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }

    public function options(): HasMany
    {
        return $this->hasMany(Option::class)->orderBy('position');
    }
}
