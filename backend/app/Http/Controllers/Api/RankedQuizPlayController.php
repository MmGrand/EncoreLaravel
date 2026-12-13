<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\QuizQuestionAnswerRequest;
use App\Models\Quiz;
use App\Services\RankedQuizPlay;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class RankedQuizPlayController extends Controller
{
    public function show(Request $request, int $id, RankedQuizPlay $play): JsonResponse
    {
        return response()->json($play->state($request->user(), $id));
    }

    public function start(Request $request, int $id, RankedQuizPlay $play): JsonResponse
    {
        return response()->json($play->startQuestion($request->user(), $id));
    }

    public function answer(QuizQuestionAnswerRequest $request, int $id, int $questionId, RankedQuizPlay $play): JsonResponse
    {
        return response()->json($play->answer($request->user(), $id, $questionId, $request->validated()));
    }

    public function leaderboard(Request $request, int $id): JsonResponse
    {
        $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);
        $quiz = Quiz::query()->findOrFail($id);
        abort_unless($quiz->publication_mode !== Quiz::PUBLICATION_GUEST && Gate::forUser($request->user())->allows('play', $quiz), 404);
        $ranked = DB::table('quiz_attempts')
            ->where('quiz_id', $quiz->id)
            ->whereNotNull('duration_ms')
            ->whereNotNull('user_id')
            ->where('user_id', '!=', $quiz->user_id)
            ->select(['id', 'user_id', 'score', 'total', 'duration_ms', 'created_at'])
            ->selectRaw('RANK() OVER (ORDER BY score DESC, duration_ms ASC) AS place');
        $results = DB::query()->fromSub($ranked, 'ranked')
            ->join('users', 'users.id', '=', 'ranked.user_id')
            ->select('ranked.id', 'ranked.place', 'users.name as user_name', 'users.is_profile_public', 'users.id as profile_id', 'ranked.score', 'ranked.total', 'ranked.duration_ms', 'ranked.created_at')
            ->orderBy('ranked.place')->orderBy('ranked.created_at')->orderBy('ranked.id')
            ->paginate(20);

        return response()->json([
            'data' => collect($results->items())->map(fn ($entry) => [
                'id' => (int) $entry->id,
                'place' => (int) $entry->place,
                'user_name' => $entry->user_name,
                'profile_id' => $entry->is_profile_public ? (int) $entry->profile_id : null,
                'score' => (int) $entry->score,
                'total' => (int) $entry->total,
                'duration_ms' => (int) $entry->duration_ms,
                'created_at' => Carbon::parse($entry->created_at)->toISOString(),
            ])->all(),
            'meta' => [
                'quiz_title' => $quiz->title,
                'current_page' => $results->currentPage(),
                'last_page' => $results->lastPage(),
                'total' => $results->total(),
            ],
        ]);
    }
}
