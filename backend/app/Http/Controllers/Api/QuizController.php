<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\QuizAttemptRequest;
use App\Http\Requests\QuizQuestionAnswerRequest;
use App\Http\Requests\QuizRequest;
use App\Http\Resources\QuizPlayResource;
use App\Http\Resources\QuizResource;
use App\Models\Quiz;
use App\Services\QuizAudio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class QuizController extends Controller
{
    public function play(Request $request, int $id): QuizPlayResource
    {
        $quiz = $request->user()->quizzes()->with('questions.options')->findOrFail($id);
        Gate::authorize('view', $quiz);

        return new QuizPlayResource($quiz);
    }

    public function answer(QuizQuestionAnswerRequest $request, int $id, int $questionId): JsonResponse
    {
        $quiz = $request->user()->quizzes()->findOrFail($id);
        Gate::authorize('view', $quiz);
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

    public function attempt(QuizAttemptRequest $request, int $id): JsonResponse
    {
        $quiz = $request->user()->quizzes()->with('questions.options')->findOrFail($id);
        Gate::authorize('view', $quiz);

        $answers = $request->validated()['answers'];
        $providedQuestionIds = array_map(
            fn (array $answer): int => (int) $answer['question_id'],
            $answers
        );
        $questionIds = $quiz->questions->modelKeys();

        if (count($providedQuestionIds) !== count($questionIds)
            || array_diff($questionIds, $providedQuestionIds) !== []
            || array_diff($providedQuestionIds, $questionIds) !== []) {
            throw ValidationException::withMessages([
                'answers' => 'Нужно ответить на каждый вопрос квиза ровно один раз.',
            ]);
        }

        $answersByQuestion = collect($answers)->keyBy(fn (array $answer) => (int) $answer['question_id']);
        $details = [];
        $score = 0;

        foreach ($quiz->questions as $question) {
            $answer = $answersByQuestion->get($question->id);
            $chosenOption = $answer['option_id'] === null
                ? null
                : $question->options->firstWhere('id', (int) $answer['option_id']);

            if ($answer['option_id'] !== null && $chosenOption === null) {
                $answerIndex = array_search($question->id, $providedQuestionIds, true);
                throw ValidationException::withMessages([
                    "answers.{$answerIndex}.option_id" => 'Вариант ответа не принадлежит вопросу.',
                ]);
            }

            $correctOption = $question->options->firstWhere('is_correct', true);
            $isCorrect = $chosenOption?->is_correct ?? false;
            if ($isCorrect) {
                $score++;
            }

            $details[] = [
                'question_id' => $question->id,
                'correct_option_id' => $correctOption->id,
                'chosen_option_id' => $chosenOption?->id,
                'is_correct' => $isCorrect,
            ];
        }

        return response()->json([
            'score' => $score,
            'total' => count($questionIds),
            'details' => $details,
        ]);
    }

    public function index(Request $request)
    {
        return QuizResource::collection($request->user()->quizzes()->latest()->get());
    }

    public function show(Request $request, int $id): QuizResource
    {
        $quiz = $request->user()->quizzes()->findOrFail($id);
        Gate::authorize('view', $quiz);

        return new QuizResource($quiz->load('questions.options'));
    }

    public function store(QuizRequest $request, QuizAudio $audio): JsonResponse
    {
        $data = $request->validated();
        $reservations = $this->reserveAudio($data['questions'], $audio);
        $quiz = DB::transaction(function () use ($request, $data, $reservations, $audio) {
            $quiz = $request->user()->quizzes()->create([
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
            ]);
            $this->sync($quiz, $data['questions'], $reservations, $audio, $request->user()->id);

            return $quiz;
        });

        return (new QuizResource($quiz->load('questions.options')))->response()->setStatusCode(201);
    }

    public function update(QuizRequest $request, int $id, QuizAudio $audio): QuizResource
    {
        $quiz = $request->user()->quizzes()->findOrFail($id);
        Gate::authorize('update', $quiz);
        $data = $request->validated();
        $reservations = $this->reserveAudio($data['questions'], $audio);
        $quiz = DB::transaction(function () use ($request, $id, $data, $reservations, $audio) {
            $quiz = $request->user()->quizzes()->lockForUpdate()->findOrFail($id);
            $quiz->update(['title' => $data['title'], 'description' => $data['description'] ?? null]);
            $this->sync($quiz, $data['questions'], $reservations, $audio, $request->user()->id);

            return $quiz;
        });

        return new QuizResource($quiz->load('questions.options'));
    }

    public function destroy(Request $request, int $id, QuizAudio $audio): JsonResponse
    {
        DB::transaction(function () use ($request, $id, $audio) {
            $quiz = $request->user()->quizzes()->lockForUpdate()->findOrFail($id);
            Gate::authorize('delete', $quiz);
            foreach ($quiz->questions as $question) {
                $audio->scheduleDeletion($question->audio_path);
            }
            $quiz->delete();
        });

        return response()->json(null, 204);
    }

    private function reserveAudio(array $questions, QuizAudio $audio): array
    {
        return array_map(fn () => $audio->reserve(), $questions);
    }

    private function sync(Quiz $quiz, array $questions, array $reservations, QuizAudio $audio, int $userId): void
    {
        $existing = $quiz->questions()->with('options')->get()->keyBy('id');
        foreach ($questions as $i => $item) {
            $question = isset($item['id']) ? $existing->get($item['id']) : null;
            if (isset($item['id']) && $question === null) {
                throw ValidationException::withMessages(["questions.{$i}.id" => 'Вопрос не принадлежит квизу.']);
            }
            $optionIds = $question?->options->modelKeys() ?? [];
            foreach ($item['options'] as $j => $option) {
                if (isset($option['id']) && ! in_array((int) $option['id'], $optionIds, true)) {
                    throw ValidationException::withMessages(["questions.{$i}.options.{$j}.id" => 'Вариант не принадлежит вопросу.']);
                }
            }
        }

        if ($existing->isNotEmpty()) {
            $offset = $existing->max('position') + count($questions) + 1;
            $quiz->questions()->update(['position' => DB::raw('position + '.(int) $offset)]);
        }
        $keepQuestions = [];
        foreach ($questions as $i => $item) {
            $question = isset($item['id']) ? $existing->get($item['id']) : null;
            if ($question && $item['audio_path'] === $question->audio_path) {
                $path = $question->audio_path;
                $duration = $question->audio_duration_ms;
                DB::table('audio_deletions')->where('object_key', $reservations[$i])->delete();
            } else {
                $path = $reservations[$i];
                $duration = $audio->attach($userId, $item['audio_path'], $path, "questions.{$i}.audio_path");
                if ($question) {
                    $audio->scheduleDeletion($question->audio_path);
                }
            }
            $values = ['text' => $item['text'], 'position' => $i, 'audio_path' => $path, 'audio_duration_ms' => $duration];
            if ($question) {
                $question->update($values);
            } else {
                $question = $quiz->questions()->create($values);
            }
            $keepQuestions[] = $question->id;
            $options = $question->options()->get()->keyBy('id');
            if ($options->isNotEmpty()) {
                $offset = $options->max('position') + count($item['options']) + 1;
                $question->options()->update(['position' => DB::raw('position + '.(int) $offset)]);
            }
            $keepOptions = [];
            foreach ($item['options'] as $j => $option) {
                $values = ['text' => $option['text'], 'is_correct' => $option['is_correct'], 'position' => $j];
                $record = isset($option['id']) ? $options->get($option['id']) : null;
                if ($record) {
                    $record->update($values);
                } else {
                    $record = $question->options()->create($values);
                }
                $keepOptions[] = $record->id;
            }
            $question->options()->whereNotIn('id', $keepOptions)->delete();
        }
        foreach ($existing as $question) {
            if (! in_array($question->id, $keepQuestions, true)) {
                $audio->scheduleDeletion($question->audio_path);
                $question->delete();
            }
        }
    }
}
