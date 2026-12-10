<?php

namespace App\Services;

use App\Models\Quiz;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class QuizAttemptWriter
{
    public function __construct(private QuizAttemptEvaluator $evaluator) {}

    /**
     * @param  array{idempotency_key?: string, answers: list<array{question_id: int|string, option_id?: int|string|null, answer_text?: string|null}>}  $data
     * @return array{score: int, total: int, details: list<array>, is_saved: bool}
     */
    public function submit(User $user, int $id, array $data): array
    {
        $answers = array_map(function (array $answer): array {
            $normalized = ['question_id' => (int) $answer['question_id']];
            if (array_key_exists('option_id', $answer)) {
                $normalized['option_id'] = $answer['option_id'] === null ? null : (int) $answer['option_id'];
            }
            if (array_key_exists('answer_text', $answer)) {
                $normalized['answer_text'] = $answer['answer_text'];
            }

            return $normalized;
        }, $data['answers']);
        $normalized = $answers;
        usort($normalized, fn (array $a, array $b): int => $a['question_id'] <=> $b['question_id']);
        $hash = hash('sha256', json_encode($normalized, JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($user, $id, $data, $answers, $hash): array {
            $quiz = Quiz::query()->lockForUpdate()->findOrFail($id);
            abort_unless(Gate::forUser($user)->allows('play', $quiz), 404);
            if ($quiz->publication_mode === Quiz::PUBLICATION_GUEST) {
                return [...$this->evaluator->evaluate($quiz->load('questions.options'), $answers), 'is_saved' => false];
            }
            abort_unless($quiz->user_id === $user->id || $quiz->attempts()->where('user_id', $user->id)->exists(), 403, 'Сначала завершите рейтинговое прохождение.');
            $key = $data['idempotency_key'] ?? null;

            if ($key !== null) {
                $existing = $quiz->attempts()->where('user_id', $user->id)->where('idempotency_key', $key)->first();
                if ($existing !== null) {
                    abort_if($existing->answers_hash !== $hash, 409, 'Этот ключ уже использован для других ответов.');

                    return [...$existing->result_snapshot, 'is_saved' => true];
                }
            }

            $result = $this->evaluator->evaluate($quiz->load('questions.options'), $answers);
            $alreadySaved = $quiz->attempts()->where('user_id', $user->id)->exists();
            $result['is_saved'] = ! $alreadySaved;

            if ($alreadySaved) {
                return $result;
            }

            $quiz->attempts()->create([
                'user_id' => $user->id,
                'score' => $result['score'],
                'total' => $result['total'],
                'idempotency_key' => $key,
                'answers_hash' => $key === null ? null : $hash,
                'result_snapshot' => $key === null ? null : $result,
                'created_at' => now(),
            ]);

            return $result;
        });
    }
}
