<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\QuizAttemptRequest;
use App\Http\Requests\QuizQuestionAnswerRequest;
use App\Http\Resources\QuizPlayResource;
use App\Models\Question;
use App\Models\Quiz;
use App\Services\Deezer;
use App\Services\QuizAttemptEvaluator;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;

class GuestQuizPlayController extends Controller
{
    public function show(Quiz $guestQuiz): JsonResponse
    {
        return response()->json(['data' => [
            'id' => $guestQuiz->id,
            'title' => $guestQuiz->title,
            'description' => $guestQuiz->description,
            'is_published' => true,
            'publication_mode' => Quiz::PUBLICATION_GUEST,
            'is_owner' => false,
            'ranked' => false,
            'questions' => $guestQuiz->load('questions.options')->questions
                ->map(fn (Question $question) => QuizPlayResource::question($question, includeAudioPath: false)),
        ]])->header('Cache-Control', 'no-store');
    }

    public function audio(Quiz $guestQuiz, Question $question, Deezer $deezer): JsonResponse
    {
        return response()->json([
            'playback_url' => $question->deezer_track
                ? $deezer->playback($question->deezer_track['id'])
                : Storage::disk('s3_upload')->temporaryUrl($question->audio_path, now()->addMinute()),
        ])->header('Cache-Control', 'no-store');
    }

    public function answer(QuizQuestionAnswerRequest $request, Quiz $guestQuiz, Question $question, QuizAttemptEvaluator $evaluator): JsonResponse
    {
        return response()->json($evaluator->feedback($guestQuiz, $question->load('options'), $request->validated()));
    }

    public function result(QuizAttemptRequest $request, Quiz $guestQuiz, QuizAttemptEvaluator $evaluator): JsonResponse
    {
        $result = $evaluator->evaluate($guestQuiz->load('questions.options'), $request->validated()['answers']);

        return response()->json([...$result, 'is_saved' => false]);
    }
}
