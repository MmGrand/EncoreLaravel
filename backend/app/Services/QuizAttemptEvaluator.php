<?php

namespace App\Services;

use App\Models\Quiz;
use Illuminate\Validation\ValidationException;

class QuizAttemptEvaluator
{
    /**
     * @param  array<int, array{question_id: int|string, option_id: int|string|null}>  $answers
     * @return array{score: int, total: int, details: array<int, array{question_id: int, correct_option_id: int, chosen_option_id: int|null, is_correct: bool}>}
     */
    public function evaluate(Quiz $quiz, array $answers): array
    {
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

        return [
            'score' => $score,
            'total' => count($questionIds),
            'details' => $details,
        ];
    }
}
