<?php

namespace App\Services;

use App\Models\Quiz;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class ProfileReader
{
    /**
     * @return array{user: User, statistics: array{published_quiz_count: int, ranked_game_count: int, correct_percentage: int|null}, quizzes: Collection<int, Quiz>}
     */
    public function get(User $user): array
    {
        $published = $user->quizzes()->where('is_published', true)->whereDoesntHave('dailyRelease');
        $totals = $user->attempts()
            ->whereNotNull('duration_ms')
            ->whereHas('quiz', fn (Builder $quiz) => $quiz->where('is_published', true)->where('user_id', '!=', $user->id))
            ->selectRaw('COUNT(*) AS games, COALESCE(SUM(score), 0) AS correct, COALESCE(SUM(total), 0) AS questions')
            ->toBase()
            ->first();
        $questions = (int) $totals->questions;

        return [
            'user' => $user,
            'statistics' => [
                'published_quiz_count' => $published->count(),
                'ranked_game_count' => (int) $totals->games,
                'correct_percentage' => $questions === 0 ? null : (int) round((int) $totals->correct * 100 / $questions),
            ],
            'quizzes' => $published->orderByDesc('created_at')->orderByDesc('id')->limit(6)->get(['id', 'title', 'publication_mode']),
        ];
    }
}
