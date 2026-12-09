<?php

namespace App\Services;

use App\Models\Quiz;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QuizWriter
{
    public function __construct(private QuizAudio $audio) {}

    /**
     * @param  array{title: string, description?: string|null, questions: list<array{id?: int|string, text: string, audio_path: string, audio_duration_ms?: int, options: list<array{id?: int|string, text: string, is_correct: bool}>}>}  $data
     */
    public function create(User $user, array $data): Quiz
    {
        $reservations = $this->reserveAudio($data['questions']);

        return DB::transaction(function () use ($user, $data, $reservations) {
            $quiz = $user->quizzes()->create([
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
            ]);
            $this->sync($quiz, $data['questions'], $reservations, $user->id);

            return $quiz;
        });
    }

    /**
     * @param  array{title: string, description?: string|null, questions: list<array{id?: int|string, text: string, audio_path: string, audio_duration_ms?: int, options: list<array{id?: int|string, text: string, is_correct: bool}>}>}  $data
     */
    public function update(User $user, Quiz $quiz, array $data): Quiz
    {
        $reservations = $quiz->questions_locked_at === null ? $this->reserveAudio($data['questions']) : [];

        return DB::transaction(function () use ($user, $quiz, $data, $reservations) {
            $quiz = $user->quizzes()->lockForUpdate()->findOrFail($quiz->getKey());
            if ($quiz->questions_locked_at !== null) {
                $this->ensureQuestionsUnchanged($quiz, $data['questions']);
                DB::table('audio_deletions')->whereIn('object_key', $reservations)->delete();
                $quiz->update(['title' => $data['title'], 'description' => $data['description'] ?? null]);

                return $quiz;
            }
            $quiz->update([
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
            ]);
            $this->sync($quiz, $data['questions'], $reservations, $user->id);

            return $quiz;
        });
    }

    private function ensureQuestionsUnchanged(Quiz $quiz, array $questions): void
    {
        $existing = $quiz->load('questions.options')->questions;
        if ($existing->count() !== count($questions)) {
            throw ValidationException::withMessages(['questions' => 'Вопросы нельзя изменить после начала рейтингового прохождения.']);
        }

        foreach ($existing as $index => $question) {
            $input = $questions[$index];
            $options = $input['options'];
            $unchanged = isset($input['id']) && (int) $input['id'] === $question->id
                && $input['text'] === $question->text && $input['audio_path'] === $question->audio_path
                && count($options) === $question->options->count();
            foreach ($question->options as $optionIndex => $option) {
                $candidate = $options[$optionIndex] ?? null;
                $unchanged = $unchanged && $candidate !== null && isset($candidate['id'])
                    && (int) $candidate['id'] === $option->id && $candidate['text'] === $option->text
                    && (bool) $candidate['is_correct'] === $option->is_correct;
            }
            if (! $unchanged) {
                throw ValidationException::withMessages(['questions' => 'Вопросы нельзя изменить после начала рейтингового прохождения.']);
            }
        }
    }

    public function delete(User $user, Quiz $quiz): void
    {
        DB::transaction(function () use ($user, $quiz): void {
            $quiz = $user->quizzes()->lockForUpdate()->findOrFail($quiz->getKey());
            foreach ($quiz->questions as $question) {
                $this->audio->scheduleDeletion($question->audio_path);
            }
            $quiz->delete();
        });
    }

    private function reserveAudio(array $questions): array
    {
        return array_map(fn () => $this->audio->reserve(), $questions);
    }

    private function sync(Quiz $quiz, array $questions, array $reservations, int $userId): void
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
                $duration = $this->audio->attach($userId, $item['audio_path'], $path, "questions.{$i}.audio_path");
                if ($question) {
                    $this->audio->scheduleDeletion($question->audio_path);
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
                $this->audio->scheduleDeletion($question->audio_path);
                $question->delete();
            }
        }
    }
}
