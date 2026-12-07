<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\QuizStatisticsReader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StatisticsController extends Controller
{
    public function show(Request $request, QuizStatisticsReader $reader): JsonResponse
    {
        return response()->json($reader->get($request->user()));
    }
}
