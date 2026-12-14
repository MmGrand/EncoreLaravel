<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DailyQuizRelease;
use App\Models\Quiz;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class DailyQuizController extends Controller
{
    public function today(): JsonResponse
    {
        $today = DailyQuizRelease::today();
        $releases = DailyQuizRelease::query()
            ->where('date', $today->toDateString())
            ->with('quiz.user:id,name')
            ->get()
            ->keyBy('slot');
        $community = $releases->get(DailyQuizRelease::COMMUNITY)?->quiz;
        $automatic = $releases->get(DailyQuizRelease::AUTOMATIC)?->quiz;

        return response()->json(['data' => [
            'date' => $today->toDateString(),
            'next_release_at' => $today->copy()->addDay()->toIso8601String(),
            'community' => $community === null ? null : [
                'quiz_id' => $community->id,
                'title' => $community->title,
                'author' => $community->user->name,
            ],
            'automatic' => $automatic === null ? null : [
                'quiz_id' => $automatic->id,
                'title' => $automatic->title,
            ],
        ]])->header('Cache-Control', 'no-store');
    }

    public function submit(Request $request, int $id): JsonResponse
    {
        $submission = DB::transaction(function () use ($request, $id) {
            /** @var Quiz $quiz */
            $quiz = $request->user()->quizzes()->whereDoesntHave('dailyRelease')->lockForUpdate()->findOrFail($id);
            Gate::authorize('update', $quiz);
            $existing = $quiz->dailySubmission()->first();
            if ($existing !== null) {
                return $existing;
            }
            abort_unless($quiz->questions()->count() === DailyQuizRelease::QUESTION_COUNT, 422,
                'Для квиза дня нужно ровно '.DailyQuizRelease::QUESTION_COUNT.' вопросов.');

            return $quiz->dailySubmission()->create();
        });

        return response()->json(['data' => $submission->summary()], $submission->wasRecentlyCreated ? 201 : 200);
    }
}
