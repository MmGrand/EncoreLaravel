<?php

namespace App\Services;

use App\Http\Resources\QuizPlayResource;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use stdClass;

class RankedQuizPlay
{
    public function __construct(private QuizAttemptEvaluator $evaluator, private Deezer $deezer) {}

    public function canListen(User $user, Question $question): bool
    {
        $quiz = $question->quiz;
        if (! Gate::forUser($user)->allows('play', $quiz)) {
            return false;
        }
        if ($quiz->user_id === $user->id) {
            return true;
        }
        $session = DB::table('quiz_play_sessions')->where('quiz_id', $quiz->id)->where('user_id', $user->id)->first();
        if ($session === null || $session->question_started_at === null || $this->elapsed($session) >= $question->timeLimitMs()) {
            return false;
        }
        $answers = json_decode($session->answers, true, flags: JSON_THROW_ON_ERROR);

        return $quiz->questions()->skip(count($answers))->first()?->id === $question->id;
    }

    public function state(User $user, int $quizId): array
    {
        return DB::transaction(function () use ($user, $quizId): array {
            $quiz = $this->quiz($user, $quizId);
            $attempt = $quiz->attempts()->where('user_id', $user->id)->first();
            if ($attempt !== null) {
                return $this->completedState($attempt);
            }
            $session = $this->session($quiz, $user);

            if ($session === null) {
                $question = $quiz->questions->first();

                return [
                    'status' => 'ready',
                    'total' => $quiz->questions->count(),
                    'history' => [],
                    'question' => $question === null ? null : QuizPlayResource::question($question),
                ];
            }

            return $this->stateFor($quiz, $session);
        });
    }

    public function startQuestion(User $user, int $quizId): array
    {
        $quiz = Quiz::findOrFail($quizId);
        abort_unless($quiz->publication_mode !== Quiz::PUBLICATION_GUEST && Gate::forUser($user)->allows('play', $quiz), 404);
        abort_if($quiz->user_id === $user->id, 403, 'Автор может пройти квиз только в тренировочном режиме.');
        $session = DB::table('quiz_play_sessions')->where('quiz_id', $quizId)->where('user_id', $user->id)->first();
        abort_if($session === null && $quiz->attempts()->where('user_id', $user->id)->exists(), 409, 'Результат прохождения уже сохранён.');
        $track = null;
        $url = null;
        if ($session?->question_started_at === null && $session?->finished_at === null) {
            $answers = $session ? json_decode($session->answers, true, flags: JSON_THROW_ON_ERROR) : [];
            $track = $quiz->questions()->skip(count($answers))->first()?->deezer_track;
            $url = $track ? $this->deezer->readyPreview($track['id']) : null;
        }

        return DB::transaction(function () use ($user, $quizId, $track, $url): array {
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

            $current = $state['next_question'] ?? $state['question'];
            abort_if($quiz->questions->firstWhere('id', $current['id'])->deezer_track != $track, 409, 'Вопрос изменился. Обновите прохождение.');
            DB::table('quiz_play_sessions')->where('id', $session->id)->update([
                'question_started_at' => now()->format('Y-m-d H:i:s.u'),
            ]);
            $session = $this->session($quiz, $user);

            return [...$this->stateFor($quiz, $session), ...($url ? ['playback_url' => $url] : [])];
        });
    }

    public function answer(User $user, int $quizId, int $questionId, array $answer): array
    {
        return DB::transaction(function () use ($user, $quizId, $questionId, $answer): array {
            $quiz = $this->quiz($user, $quizId);
            $session = $this->session($quiz, $user);
            abort_if($session === null, 404);
            $value = $this->evaluator->answerValue($quiz->answer_mode, $answer);
            $answers = json_decode($session->answers, true, flags: JSON_THROW_ON_ERROR);
            $previous = collect($answers)->firstWhere('question_id', $questionId);
            if ($previous !== null) {
                $previousValue = $previous[$quiz->answer_mode === 'text' ? 'answer_text' : 'chosen_option_id'];
                abort_if(($previousValue !== null || ($previous['skipped'] ?? false)) && $previousValue !== $value, 409, 'Ответ уже сохранён.');

                return $this->stateFor($quiz, $session);
            }

            $question = $quiz->questions->get(count($answers));
            abort_if($session->finished_at !== null || $session->question_started_at === null || $question?->id !== $questionId, 409, 'Вопрос недоступен для ответа.');

            $this->recordAnswer($quiz, $session, $value);

            return $this->stateFor($quiz, $this->session($quiz, $user));
        });
    }

    private function quiz(User $user, int $quizId): Quiz
    {
        $quiz = Quiz::query()->lockForUpdate()->findOrFail($quizId);
        abort_unless($quiz->publication_mode !== Quiz::PUBLICATION_GUEST && Gate::forUser($user)->allows('play', $quiz), 404);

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

            return $this->completedState($result);
        }

        $history = array_map(fn (array $answer, int $index) => [
            'question' => QuizPlayResource::question($quiz->questions->get($index), includeAudioPath: false),
            'answer' => $answer,
        ], $answers, array_keys($answers));

        if ($session->question_started_at !== null) {
            $elapsed = $this->elapsed($session);
            $question = $quiz->questions->get(count($answers));
            if ($elapsed >= $question->timeLimitMs()) {
                $this->recordAnswer($quiz, $session, null);
                $updated = DB::table('quiz_play_sessions')->where('id', $session->id)->first();

                return $this->stateFor($quiz, $updated);
            }

            return [
                'status' => 'question',
                'total' => $quiz->questions->count(),
                'index' => count($answers),
                'history' => $history,
                'remaining_ms' => $question->timeLimitMs() - $elapsed,
                'question' => QuizPlayResource::question($question),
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
                'question' => QuizPlayResource::question($question),
                'answer' => $last,
                'history' => $history,
                'next_question' => $nextQuestion === null ? null : QuizPlayResource::question($nextQuestion),
            ];
        }

        $question = $quiz->questions->first();

        return [
            'status' => 'ready',
            'total' => $quiz->questions->count(),
            'history' => [],
            'question' => $question === null ? null : QuizPlayResource::question($question),
        ];
    }

    private function elapsed(stdClass $session): int
    {
        return max(0, (int) floor(Carbon::parse($session->question_started_at)->diffInMilliseconds(now(), false)));
    }

    private function completedState(QuizAttempt $attempt): array
    {
        $snapshot = $attempt->result_snapshot ?? [];

        return [
            'status' => 'completed',
            'total' => $attempt->total,
            'result' => [
                'score' => $attempt->score,
                'total' => $attempt->total,
                'duration_ms' => $attempt->duration_ms,
                'average_duration_ms' => $attempt->averageCorrectDurationMs(),
                'details' => $snapshot['details'] ?? [],
                'questions' => $snapshot['questions'] ?? [],
                'is_saved' => true,
            ],
        ];
    }

    private function recordAnswer(Quiz $quiz, stdClass $session, int|string|null $value): void
    {
        $answers = json_decode($session->answers, true, flags: JSON_THROW_ON_ERROR);
        $question = $quiz->questions->get(count($answers));
        $elapsed = $this->elapsed($session);
        $limit = $question->timeLimitMs();
        $skipped = $value === null && $elapsed < $limit;
        $detail = $this->evaluator->evaluateQuestion($question, $elapsed < $limit ? $value : null);
        $answers[] = [
            ...$detail,
            ...($skipped ? ['skipped' => true] : []),
            'duration_ms' => $skipped ? $limit : min($elapsed, $limit),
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
                'details' => $quiz->questions->map(fn (Question $question, int $index) => $this->evaluator->resultDetail($question, $answers[$index]))->all(),
                'questions' => $quiz->questions->map(QuizPlayResource::question(...))->all(),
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
}
