<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DailyQuizRelease;
use App\Models\QuizAttempt;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DailyQuizController extends Controller
{
    public function today(Request $request): JsonResponse
    {
        $today = DailyQuizRelease::today();
        $releases = DailyQuizRelease::query()
            ->where('date', $today->toDateString())
            ->with('quiz.user:id,name')
            ->get()
            ->keyBy('slot');
        $community = $releases->get(DailyQuizRelease::COMMUNITY)?->quiz;
        $automatic = $releases->get(DailyQuizRelease::AUTOMATIC)?->quiz;
        $viewer = $request->user('sanctum');
        $completed = $viewer === null ? collect() : QuizAttempt::query()
            ->where('user_id', $viewer->id)->whereIn('quiz_id', $releases->pluck('quiz_id'))->pluck('quiz_id');

        return response()->json(['data' => [
            'date' => $today->toDateString(),
            'next_release_at' => $today->copy()->addDay()->toIso8601String(),
            'community' => $community === null ? null : [
                'quiz_id' => $community->id,
                'title' => $community->title,
                'author' => $community->user->name,
                'has_result' => $completed->contains($community->id),
            ],
            'automatic' => $automatic === null ? null : [
                'quiz_id' => $automatic->id,
                'title' => $automatic->title,
                'has_result' => $completed->contains($automatic->id),
            ],
        ]])->header('Cache-Control', 'no-store');
    }
}
