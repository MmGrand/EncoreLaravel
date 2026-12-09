<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\QuizAttemptRequest;
use App\Http\Requests\QuizListRequest;
use App\Http\Requests\QuizQuestionAnswerRequest;
use App\Http\Requests\QuizRequest;
use App\Http\Resources\QuizPlayResource;
use App\Http\Resources\QuizResource;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Services\QuizAttemptWriter;
use App\Services\QuizListReader;
use App\Services\QuizWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class QuizController extends Controller
{
    public function play(Request $request, int $id): QuizPlayResource
    {
        $quiz = Quiz::query()->with('questions.options')->findOrFail($id);
        abort_unless(Gate::forUser($request->user())->allows('play', $quiz), 404);

        return new QuizPlayResource($quiz);
    }

    public function answer(QuizQuestionAnswerRequest $request, int $id, int $questionId): JsonResponse
    {
        $quiz = Quiz::query()->findOrFail($id);
        abort_unless(Gate::forUser($request->user())->allows('play', $quiz), 404);
        abort_unless($quiz->user_id === $request->user()->id || $quiz->attempts()->where('user_id', $request->user()->id)->exists(), 403, 'Сначала завершите рейтинговое прохождение.');
        $question = $quiz->questions()->findOrFail($questionId);
        $optionId = $request->validated()['option_id'];
        if ($optionId !== null && ! $question->options()->whereKey($optionId)->exists()) {
            throw ValidationException::withMessages([
                'option_id' => 'Вариант ответа не принадлежит вопросу.',
            ]);
        }

        $correctOption = $question->options()->where('is_correct', true)->firstOrFail();

        return response()->json(['correct_option_id' => $correctOption->id]);
    }

    public function attempt(QuizAttemptRequest $request, int $id, QuizAttemptWriter $writer): JsonResponse
    {
        return response()->json($writer->submit($request->user(), $id, $request->validated()));
    }

    public function attempts(Request $request, int $id): JsonResponse
    {
        $quiz = $request->user()->quizzes()->findOrFail($id);
        Gate::authorize('view', $quiz);
        $attempts = $quiz->attempts()->with('user:id,name')
            ->select(['id', 'user_id', 'score', 'total', 'created_at'])
            ->orderByDesc('created_at')->orderByDesc('id')->paginate(20);

        return response()->json([
            'data' => collect($attempts->items())->map(fn (QuizAttempt $attempt): array => [
                'id' => $attempt->id,
                'user_name' => $attempt->user?->name,
                'score' => $attempt->score,
                'total' => $attempt->total,
                'created_at' => $attempt->created_at,
            ])->values(),
            'meta' => [
                'quiz_title' => $quiz->title,
                'current_page' => $attempts->currentPage(),
                'last_page' => $attempts->lastPage(),
                'total' => $attempts->total(),
            ],
        ]);
    }

    public function index(QuizListRequest $request, QuizListReader $reader): AnonymousResourceCollection
    {
        return QuizResource::collection($reader->paginate($request->user(), $request->validated())->withQueryString());
    }

    public function show(Request $request, int $id): QuizResource
    {
        $quiz = $request->user()->quizzes()->findOrFail($id);
        Gate::authorize('view', $quiz);

        return new QuizResource($quiz->load('questions.options'));
    }

    public function store(QuizRequest $request, QuizWriter $writer): JsonResponse
    {
        $quiz = $writer->create($request->user(), $request->validated());

        return (new QuizResource($quiz->load('questions.options')))->response()->setStatusCode(201);
    }

    public function update(QuizRequest $request, int $id, QuizWriter $writer): QuizResource
    {
        $quiz = $request->user()->quizzes()->findOrFail($id);
        Gate::authorize('update', $quiz);
        $quiz = $writer->update($request->user(), $quiz, $request->validated());

        return new QuizResource($quiz->load('questions.options'));
    }

    public function destroy(Request $request, int $id, QuizWriter $writer): JsonResponse
    {
        $quiz = $request->user()->quizzes()->findOrFail($id);
        Gate::authorize('delete', $quiz);
        $writer->delete($request->user(), $quiz);

        return response()->json(null, 204);
    }
}
