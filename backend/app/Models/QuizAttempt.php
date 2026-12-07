<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuizAttempt extends Model
{
    public $timestamps = false;

    protected $fillable = ['score', 'total', 'idempotency_key', 'answers_hash', 'result_snapshot', 'created_at'];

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
}
