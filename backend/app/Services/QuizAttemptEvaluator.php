<?php

namespace App\Services;

use App\Models\Question;
use App\Models\Quiz;
use Illuminate\Validation\ValidationException;
use Normalizer;

class QuizAttemptEvaluator
{
    /**
     * @param  list<array{question_id: int|string, option_id?: int|string|null, answer_text?: string|null}>  $answers
     * @return array{score: int, total: int, details: list<array>}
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
        $answerIndices = array_flip($providedQuestionIds);

        foreach ($quiz->questions as $question) {
            $answer = $answersByQuestion->get($question->id);
            $prefix = "answers.{$answerIndices[$question->id]}.";
            $value = $this->answerValue($quiz->answer_mode, $answer, $prefix);
            $detail = $this->evaluateQuestion($question, $value, $prefix);
            if ($detail['is_correct']) {
                $score++;
            }

            $details[] = $this->resultDetail($question, $detail);
        }

        return [
            'score' => $score,
            'total' => count($questionIds),
            'details' => $details,
        ];
    }

    public function answerValue(string $mode, array $answer, string $prefix = ''): int|string|null
    {
        $field = $mode === 'text' ? 'answer_text' : 'option_id';
        $otherField = $mode === 'text' ? 'option_id' : 'answer_text';
        if (array_key_exists($otherField, $answer)) {
            throw ValidationException::withMessages([$prefix.$otherField => 'Поле не соответствует формату ответа квиза.']);
        }
        if (! array_key_exists($field, $answer)) {
            throw ValidationException::withMessages([$prefix.$field => 'Укажите ответ или передайте пустое значение при пропуске.']);
        }

        return $mode === 'choice' && $answer[$field] !== null ? (int) $answer[$field] : $answer[$field];
    }

    public function evaluateQuestion(Question $question, int|string|null $value, string $prefix = ''): array
    {
        $answer = $question->text_answer;
        if ($answer !== null) {
            $providerArtist = $question->deezer_track['artist'] ?? null;
            $usesProviderArtist = $providerArtist !== null
                && $this->normalizeArtist($answer['artist']) === $this->normalizeArtist($providerArtist);
            $creditedArtists = $usesProviderArtist ? ($question->deezer_track['artists'] ?? []) : [];
            $excluded = array_map($this->normalizeArtist(...), $answer['excluded'] ?? []);
            $creditedArtists = array_filter($creditedArtists, fn (string $name) => ! in_array($this->normalizeArtist($name), $excluded, true));

            return [
                'question_id' => $question->id,
                'answer_text' => $value,
                'correct_artist' => $creditedArtists === [] ? $answer['artist'] : implode(', ', $creditedArtists),
                'is_correct' => $value !== null && $this->matchesArtist((string) $value, $answer, $usesProviderArtist, $creditedArtists, $excluded),
            ];
        }

        $chosen = $value === null ? null : $question->options->firstWhere('id', $value);
        if ($value !== null && $chosen === null) {
            throw ValidationException::withMessages([$prefix.'option_id' => 'Вариант ответа не принадлежит вопросу.']);
        }

        return [
            'question_id' => $question->id,
            'correct_option_id' => $question->options->firstWhere('is_correct', true)->id,
            'chosen_option_id' => $chosen?->id,
            'is_correct' => $chosen?->is_correct ?? false,
        ];
    }

    public function resultDetail(Question $question, array $detail): array
    {
        if ($question->text_answer !== null) {
            $detail['song_title'] = $question->text_answer['song_title'];
        }

        if ($question->deezer_track !== null) {
            $detail['deezer_track'] = $question->deezer_track;
        }

        return $detail;
    }

    /**
     * @return array{correct_artist: string, is_correct: bool}|array{correct_option_id: int}
     */
    public function feedback(Quiz $quiz, Question $question, array $answer): array
    {
        $detail = $this->evaluateQuestion($question, $this->answerValue($quiz->answer_mode, $answer));

        return $quiz->answer_mode === 'text'
            ? ['correct_artist' => $detail['correct_artist'], 'is_correct' => $detail['is_correct']]
            : ['correct_option_id' => $detail['correct_option_id']];
    }

    private function matchesArtist(string $input, array $answer, bool $usesProviderArtist, array $creditedArtists, array $excluded): bool
    {
        $input = $this->normalizeArtist($input);
        if ($input === '' || in_array($input, $excluded, true)) {
            return false;
        }

        $artist = $this->normalizeArtist($answer['artist']);
        $alternatives = [...($answer['alternatives'] ?? []), ...$creditedArtists];
        if (! $usesProviderArtist) {
            $alternatives = [...$alternatives, ...explode(',', $answer['artist'])];
        }
        $names = array_unique([$artist, ...array_map($this->normalizeArtist(...), $alternatives)]);
        foreach ($names as $name) {
            if ($input === $name || (preg_match_all('/[\p{L}\p{N}]/u', $name) >= 5 && $this->hasSingleLetterTypo($input, $name))) {
                return true;
            }
        }

        return false;
    }

    private function normalizeArtist(string $value): string
    {
        $value = mb_convert_case((string) Normalizer::normalize($value, Normalizer::FORM_KD), MB_CASE_FOLD, 'UTF-8');
        $value = preg_replace('/(?<=\p{Latin})\p{M}+/u', '', $value);
        $value = strtr((string) Normalizer::normalize($value, Normalizer::FORM_C), [
            'ё' => 'е', 'ø' => 'o', 'ł' => 'l', 'æ' => 'ae', 'œ' => 'oe',
        ]);

        $value = preg_replace('~[\s\p{Z}\p{Pd}\p{Pi}\p{Pf}.,/\'"ʼ·・−\x{00AD}\x{200B}\x{FEFF}]+~u', '', $value);

        return preg_match('/[\p{L}\p{N}]/u', $value) ? str_replace(['!', '?'], '', $value) : $value;
    }

    private function hasSingleLetterTypo(string $input, string $name): bool
    {
        $first = mb_str_split($input);
        $second = mb_str_split($name);
        if (count($first) > count($second)) {
            [$first, $second] = [$second, $first];
        }
        if (count($second) - count($first) > 1) {
            return false;
        }

        $index = 0;
        while (isset($first[$index]) && $first[$index] === $second[$index]) {
            $index++;
        }
        if (count($first) !== count($second)) {
            [$extra] = array_splice($second, $index, 1);

            return $first === $second && preg_match('/^\p{L}$/u', $extra) === 1;
        }
        if ($index === count($first)) {
            return false;
        }
        if (array_slice($first, $index + 1) === array_slice($second, $index + 1)) {
            return preg_match('/^\p{L}{2}$/u', $first[$index].$second[$index]) === 1;
        }

        $last = count($first) - 1;
        while ($first[$last] === $second[$last]) {
            $last--;
        }

        return $first[$index] === $second[$last] && $first[$last] === $second[$index]
            && preg_match('/^\p{L}{2}$/u', $first[$index].$first[$last]) === 1
            && array_slice($first, $index + 1, $last - $index - 1) === array_slice($second, $index + 1, $last - $index - 1);
    }
}
