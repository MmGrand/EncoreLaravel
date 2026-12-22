<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\QuizAttempt;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class MyQuizAttemptController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $attempts = $request->user()->attempts()
            ->whereHas('quiz', fn (Builder $quiz) => $quiz->where('user_id', '!=', $request->user()->id))
            ->with(['quiz:id,title,user_id,is_published,publication_mode', 'quiz.dailyRelease'])
            ->select(['id', 'quiz_id', 'score', 'total', 'created_at'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20);

        return response()->json([
            'data' => collect($attempts->items())->map(fn (QuizAttempt $attempt): array => [
                'id' => $attempt->id,
                'quiz_id' => $attempt->quiz_id,
                'quiz_title' => $attempt->quiz->title,
                'result_available' => Gate::forUser($request->user())->allows('play', $attempt->quiz),
                'score' => $attempt->score,
                'total' => $attempt->total,
                'created_at' => $attempt->created_at,
            ])->values(),
            'meta' => [
                'current_page' => $attempts->currentPage(),
                'last_page' => $attempts->lastPage(),
                'total' => $attempts->total(),
            ],
        ]);
    }
}
