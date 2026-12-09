<?php

namespace App\Services;

use App\Models\Question;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use stdClass;

class RankedQuizPlay
{
    private const QUESTION_TIME_MS = 20000;

    public function canListen(User $user, Question $question): bool
    {
        $quiz = $question->quiz;
        if (! Gate::forUser($user)->allows('play', $quiz)) {
            return false;
        }
        if ($quiz->user_id === $user->id || $quiz->attempts()->where('user_id', $user->id)->exists()) {
            return true;
        }
        $session = DB::table('quiz_play_sessions')->where('quiz_id', $quiz->id)->where('user_id', $user->id)->first();
        if ($session === null || $session->question_started_at === null || $this->elapsed($session) >= self::QUESTION_TIME_MS) {
            return false;
        }
        $answers = json_decode($session->answers, true, flags: JSON_THROW_ON_ERROR);

        return $quiz->questions()->skip(count($answers))->first()?->id === $question->id;
    }

    public function state(User $user, int $quizId): array
    {
        return DB::transaction(function () use ($user, $quizId): array {
            $quiz = $this->quiz($user, $quizId);
            $session = $this->session($quiz, $user);

            if ($session === null) {
                $question = $quiz->questions->first();

                return [
                    'status' => 'ready',
                    'total' => $quiz->questions->count(),
                    'question' => $question === null ? null : $this->questionData($question),
                ];
            }

            return $this->stateFor($quiz, $session);
        });
    }

    public function startQuestion(User $user, int $quizId): array
    {
        return DB::transaction(function () use ($user, $quizId): array {
            $quiz = $this->quiz($user, $quizId);
            abort_if($quiz->user_id === $user->id, 403, 'Автор может пройти квиз только в тренировочном режиме.');
            $session = $this->session($quiz, $user);

            if ($session === null) {
                abort_if($quiz->attempts()->where('user_id', $user->id)->exists(), 409, 'Результат прохождения уже сохранён.');
                abort_if($quiz->questions->isEmpty(), 422, 'В квизе нет вопросов.');
                DB::table('quizzes')->where('id', $quiz->id)->update(['questions_locked_at' => $quiz->questions_locked_at ?? now()]);
                DB::table('quiz_play_sessions')->insert([
                    'quiz_id' => $quiz->id,
                    'user_id' => $user->id,
                    'answers' => '[]',
                ]);
                $session = $this->session($quiz, $user);
            }

            $wasStarted = $session->question_started_at !== null;
            $state = $this->stateFor($quiz, $session);
            if ($wasStarted || $state['status'] === 'completed') {
                return $state;
            }

            DB::table('quiz_play_sessions')->where('id', $session->id)->update([
                'question_started_at' => now()->format('Y-m-d H:i:s.u'),
            ]);
            $session = $this->session($quiz, $user);

            return $this->stateFor($quiz, $session);
        });
    }

    public function answer(User $user, int $quizId, int $questionId, ?int $optionId): array
    {
        return DB::transaction(function () use ($user, $quizId, $questionId, $optionId): array {
            $quiz = $this->quiz($user, $quizId);
            $session = $this->session($quiz, $user);
            abort_if($session === null, 404);
            $answers = json_decode($session->answers, true, flags: JSON_THROW_ON_ERROR);
            $previous = collect($answers)->firstWhere('question_id', $questionId);
            if ($previous !== null) {
                abort_if($previous['chosen_option_id'] !== $optionId && $previous['chosen_option_id'] !== null, 409, 'Ответ уже сохранён.');

                return $this->stateFor($quiz, $session);
            }

            $question = $quiz->questions->get(count($answers));
            abort_if($session->finished_at !== null || $session->question_started_at === null || $question?->id !== $questionId, 409, 'Вопрос недоступен для ответа.');
            if ($optionId !== null && ! $question->options->contains('id', $optionId)) {
                throw ValidationException::withMessages(['option_id' => 'Вариант ответа не принадлежит вопросу.']);
            }
            abort_if($optionId === null && $this->elapsed($session) < self::QUESTION_TIME_MS, 409, 'Время на ответ ещё не истекло.');

            $this->recordAnswer($quiz, $session, $optionId);

            return $this->stateFor($quiz, $this->session($quiz, $user));
        });
    }

    private function quiz(User $user, int $quizId): Quiz
    {
        $quiz = Quiz::query()->lockForUpdate()->findOrFail($quizId);
        abort_unless(Gate::forUser($user)->allows('play', $quiz), 404);

        return $quiz->load('questions.options');
    }

    private function session(Quiz $quiz, User $user): ?stdClass
    {
        return DB::table('quiz_play_sessions')->where('quiz_id', $quiz->id)->where('user_id', $user->id)->lockForUpdate()->first();
    }

    private function stateFor(Quiz $quiz, stdClass $session): array
    {
        $answers = json_decode($session->answers, true, flags: JSON_THROW_ON_ERROR);
        if ($session->finished_at !== null) {
            $result = $quiz->attempts()->where('user_id', $session->user_id)->firstOrFail();

            return ['status' => 'completed', 'result' => $result->result_snapshot, 'total' => $quiz->questions->count()];
        }

        if ($session->question_started_at !== null) {
            $elapsed = $this->elapsed($session);
            if ($elapsed >= self::QUESTION_TIME_MS) {
                $this->recordAnswer($quiz, $session, null);
                $updated = DB::table('quiz_play_sessions')->where('id', $session->id)->first();

                return $this->stateFor($quiz, $updated);
            }

            $question = $quiz->questions->get(count($answers));

            return [
                'status' => 'question',
                'total' => $quiz->questions->count(),
                'index' => count($answers),
                'remaining_ms' => self::QUESTION_TIME_MS - $elapsed,
                'question' => $this->questionData($question),
            ];
        }

        if ($answers !== []) {
            $last = $answers[count($answers) - 1];
            $question = $quiz->questions->get(count($answers) - 1);
            $nextQuestion = $quiz->questions->get(count($answers));

            return [
                'status' => 'answered',
                'total' => $quiz->questions->count(),
                'index' => count($answers) - 1,
                'question' => $this->questionData($question),
                'answer' => $last,
                'next_question' => $nextQuestion === null ? null : $this->questionData($nextQuestion),
            ];
        }

        $question = $quiz->questions->first();

        return [
            'status' => 'ready',
            'total' => $quiz->questions->count(),
            'question' => $question === null ? null : $this->questionData($question),
        ];
    }

    private function elapsed(stdClass $session): int
    {
        return max(0, (int) floor(Carbon::parse($session->question_started_at)->diffInMilliseconds(now(), false)));
    }

    private function recordAnswer(Quiz $quiz, stdClass $session, ?int $optionId): void
    {
        $answers = json_decode($session->answers, true, flags: JSON_THROW_ON_ERROR);
        $question = $quiz->questions->get(count($answers));
        $elapsed = $this->elapsed($session);
        if ($elapsed >= self::QUESTION_TIME_MS) {
            $optionId = null;
        }
        $correct = $question->options->firstWhere('is_correct', true);
        $answers[] = [
            'question_id' => $question->id,
            'chosen_option_id' => $optionId,
            'correct_option_id' => $correct->id,
            'is_correct' => $optionId === $correct->id,
            'duration_ms' => min($elapsed, self::QUESTION_TIME_MS),
        ];
        $finished = count($answers) === $quiz->questions->count();
        DB::table('quiz_play_sessions')->where('id', $session->id)->update([
            'answers' => json_encode($answers, JSON_THROW_ON_ERROR),
            'question_started_at' => null,
            'finished_at' => $finished ? now() : null,
        ]);
        if ($finished) {
            $result = [
                'score' => collect($answers)->where('is_correct', true)->count(),
                'total' => count($answers),
                'duration_ms' => array_sum(array_column($answers, 'duration_ms')),
                'details' => $answers,
                'questions' => $quiz->questions->map(fn (Question $question) => $this->questionData($question))->all(),
                'is_saved' => true,
            ];
            $quiz->attempts()->create([
                'user_id' => $session->user_id,
                'score' => $result['score'],
                'total' => $result['total'],
                'duration_ms' => $result['duration_ms'],
                'result_snapshot' => $result,
                'created_at' => now(),
            ]);
        }
    }

    private function questionData(Question $question): array
    {
        return [
            'id' => $question->id,
            'text' => $question->text,
            'audio_path' => $question->audio_path,
            'audio_duration_ms' => $question->audio_duration_ms,
            'position' => $question->position,
            'options' => $question->options->map(fn ($option) => [
                'id' => $option->id,
                'text' => $option->text,
                'position' => $option->position,
            ])->values(),
        ];
    }
}
