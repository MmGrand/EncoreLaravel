<?php

namespace App\Services;

use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

class QuizStatisticsReader
{
    /**
     * @return array{quiz_count: int, attempt_count: int, correct_percentage: int|null, recent_attempts: Collection<int, QuizAttempt>}
     */
    public function get(User $user): array
    {
        $attempts = QuizAttempt::query()
            ->join('quizzes', 'quizzes.id', '=', 'quiz_attempts.quiz_id')
            ->leftJoin('users', 'users.id', '=', 'quiz_attempts.user_id')
            ->where('quizzes.user_id', $user->id)
            ->whereRaw('quiz_attempts.user_id IS DISTINCT FROM quizzes.user_id');
        $totals = (clone $attempts)
            ->selectRaw('COUNT(*) AS attempts_count, COALESCE(SUM(score), 0) AS correct, COALESCE(SUM(total), 0) AS questions')
            ->firstOrFail();
        $recent = (clone $attempts)
            ->select('quiz_attempts.id', 'quiz_attempts.quiz_id', 'quiz_attempts.score', 'quiz_attempts.total', 'quiz_attempts.created_at', 'quizzes.title as quiz_title', 'users.name as user_name')
            ->orderByDesc('quiz_attempts.created_at')->orderByDesc('quiz_attempts.id')
            ->limit(5)->get();
        $questions = (int) $totals->questions;

        return [
            'quiz_count' => $user->quizzes()->whereDoesntHave('dailyRelease')->count(),
            'attempt_count' => (int) $totals->attempts_count,
            'correct_percentage' => $questions === 0 ? null : (int) round((int) $totals->correct * 100 / $questions),
            'recent_attempts' => $recent,
        ];
    }
}
