<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

#[Fillable(['date', 'slot', 'quiz_id', 'submission_id'])]
class DailyQuizRelease extends Model
{
    public const COMMUNITY = 'community';

    public const AUTOMATIC = 'automatic';

    public const TIMEZONE = 'Europe/Moscow';

    public const QUESTION_COUNT = 10;

    public static function today(): Carbon
    {
        return now(self::TIMEZONE)->startOfDay();
    }

    public function isOpen(): bool
    {
        return $this->date->toDateString() <= self::today()->toDateString();
    }

    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }

    protected function casts(): array
    {
        return ['date' => 'date'];
    }
}
