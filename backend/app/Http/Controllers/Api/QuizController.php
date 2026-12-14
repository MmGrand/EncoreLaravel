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
use App\Services\QuizAttemptEvaluator;
use App\Services\QuizAttemptWriter;
use App\Services\QuizListReader;
use App\Services\QuizWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class QuizController extends Controller
{
    public function play(Request $request, int $id): QuizPlayResource
    {
        $quiz = Quiz::query()->with('questions.options')->findOrFail($id);
        abort_unless(Gate::forUser($request->user())->allows('play', $quiz), 404);

        return new QuizPlayResource($quiz);
    }

    public function answer(QuizQuestionAnswerRequest $request, int $id, int $questionId, QuizAttemptEvaluator $evaluator): JsonResponse
    {
        $quiz = Quiz::query()->findOrFail($id);
        abort_unless(Gate::forUser($request->user())->allows('play', $quiz), 404);
        abort_unless($quiz->user_id === $request->user()->id || $quiz->attempts()->where('user_id', $request->user()->id)->exists(), 403, 'Сначала завершите рейтинговое прохождение.');
        $question = $quiz->questions()->with('options')->findOrFail($questionId);

        return response()->json($evaluator->feedback($quiz, $question, $request->validated()));
    }

    public function attempt(QuizAttemptRequest $request, int $id, QuizAttemptWriter $writer): JsonResponse
    {
        return response()->json($writer->submit($request->user(), $id, $request->validated()));
    }

    public function attempts(Request $request, int $id): JsonResponse
    {
        $quiz = $request->user()->quizzes()->findOrFail($id);
        Gate::authorize('viewAttempts', $quiz);
        $attempts = $quiz->attempts()->with('user:id,name')
            ->where(fn ($attempts) => $attempts->whereNull('user_id')->orWhere('user_id', '!=', $quiz->user_id))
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
