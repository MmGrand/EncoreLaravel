<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class DailyQuizSubmission extends Model
{
    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }

    public function release(): HasOne
    {
        return $this->hasOne(DailyQuizRelease::class, 'submission_id');
    }

    /** @return array{status: 'pending'|'scheduled'|'rejected', date: string|null} */
    public function summary(): array
    {
        return [
            'status' => $this->release !== null ? 'scheduled' : ($this->rejected_at === null ? 'pending' : 'rejected'),
            'date' => $this->release?->date->toDateString(),
        ];
    }

    protected function casts(): array
    {
        return ['rejected_at' => 'datetime'];
    }
}
