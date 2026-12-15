<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DailyQuizRelease;
use Illuminate\Http\JsonResponse;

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
}
