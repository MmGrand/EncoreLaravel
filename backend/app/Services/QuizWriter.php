<?php

namespace App\Services;

use App\Models\Question;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class QuizWriter
{
    public function __construct(private QuizAudio $audio) {}

    /**
     * @param  array{title: string, description?: string|null, answer_mode?: string, questions: list<array>}  $data
     */
    public function create(User $user, array $data): Quiz
    {
        $reservations = $this->reserveAudio($data['questions']);

        return DB::transaction(function () use ($user, $data, $reservations) {
            $quiz = $user->quizzes()->create([
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'answer_mode' => $data['answer_mode'] ?? 'choice',
            ]);
            $this->sync($quiz, $data['questions'], $reservations, $user->id);

            return $quiz;
        });
    }

    /**
     * @param  array{title: string, description?: string|null, answer_mode?: string, questions: list<array>}  $data
     */
    public function update(User $user, Quiz $quiz, array $data): Quiz
    {
        $reservations = $quiz->questions_locked_at === null ? $this->reserveAudio($data['questions']) : [];

        return DB::transaction(function () use ($user, $quiz, $data, $reservations) {
            $quiz = $user->quizzes()->lockForUpdate()->findOrFail($quiz->getKey());
            abort_if($quiz->dailyRelease()->exists() && $quiz->reserved_until !== null, 409, 'Выпуск уже запланирован.');
            abort_if($quiz->is_published && count($data['questions']) !== 10 && count($data['questions']) !== $quiz->questions()->count(), 422, 'Для публикации нужно ровно 10 вопросов.');
            $answerMode = $data['answer_mode'] ?? 'choice';
            if ($quiz->questions_locked_at !== null) {
                if ($answerMode !== $quiz->answer_mode) {
                    throw ValidationException::withMessages(['answer_mode' => 'Формат ответа нельзя изменить после начала рейтингового прохождения.']);
                }
                $this->ensureQuestionsUnchanged($quiz, $data['questions']);
                DB::table('audio_deletions')->whereIn('object_key', $reservations)->delete();
                $quiz->update(['title' => $data['title'], 'description' => $data['description'] ?? null]);

                return $quiz;
            }
            $quiz->update([
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'answer_mode' => $answerMode,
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
            $options = $input['options'] ?? [];
            $unchanged = isset($input['id']) && (int) $input['id'] === $question->id
                && $input['text'] === $question->text && ($input['audio_path'] ?? null) === $question->audio_path
                && $this->trackWithSavedArtists($input['deezer_track'] ?? null, $question) == $question->deezer_track
                && $this->textAnswer($input) === $this->textAnswer(['text_answer' => $question->text_answer])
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
            abort_if($quiz->dailyRelease()->exists(), 409, 'Выпуск уже запланирован.');
            foreach ($quiz->questions->whereNull('deezer_track') as $question) {
                $this->audio->scheduleDeletion($question->audio_path);
            }
            $quiz->delete();
        });
    }

    private function reserveAudio(array $questions): array
    {
        $reservations = [];
        foreach ($questions as $i => $item) {
            if (! isset($item['deezer_track'])) {
                $reservations[$i] = $this->audio->reserve();
            }
        }

        return $reservations;
    }

    private function textAnswer(array $question): ?array
    {
        $answer = $question['text_answer'] ?? null;
        if ($answer === null) {
            return null;
        }

        return [
            'artist' => $answer['artist'],
            'song_title' => $answer['song_title'],
            'alternatives' => $answer['alternatives'] ?? [],
            'excluded' => $answer['excluded'] ?? [],
        ];
    }

    private function trackWithSavedArtists(?array $track, ?Question $question): ?array
    {
        $saved = $question?->deezer_track;
        if ($track !== null && isset($saved['artists']) && (int) $track['id'] === (int) $saved['id']) {
            $track['artists'] ??= $saved['artists'];
        }

        return $track;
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
            foreach ($item['options'] ?? [] as $j => $option) {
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
            $track = $this->trackWithSavedArtists($item['deezer_track'] ?? null, $question);
            if ($track !== null) {
                abort_unless(config('services.deezer.enabled'), 422, 'Интеграция Deezer отключена.');
                if (isset($item['audio_path']) && $item['audio_path'] !== $question?->audio_path) {
                    throw ValidationException::withMessages(["questions.{$i}.audio_path" => 'Некорректный источник превью.']);
                }
                $path = $question?->deezer_track ? $question->audio_path : 'preview/'.Str::uuid();
                $duration = 30000;
            } elseif ($question && ! $question->deezer_track && $item['audio_path'] === $question->audio_path) {
                $path = $question->audio_path;
                $duration = $question->audio_duration_ms;
                DB::table('audio_deletions')->where('object_key', $reservations[$i])->delete();
            } else {
                $path = $reservations[$i];
                $duration = $this->audio->attach($userId, $item['audio_path'], $path, "questions.{$i}.audio_path");
            }
            if ($question && ! $question->deezer_track && $question->audio_path !== $path) {
                $this->audio->scheduleDeletion($question->audio_path);
            }
            $values = ['text' => $item['text'], 'position' => $i, 'audio_path' => $path, 'deezer_track' => $track, 'audio_duration_ms' => $duration, 'text_answer' => $this->textAnswer($item)];
            if ($question) {
                $question->update($values);
            } else {
                $question = $quiz->questions()->create($values);
            }
            $keepQuestions[] = $question->id;
            $inputOptions = $item['options'] ?? [];
            if ($inputOptions === []) {
                $question->options()->delete();

                continue;
            }
            $options = $question->options()->get()->keyBy('id');
            if ($options->isNotEmpty()) {
                $offset = $options->max('position') + count($inputOptions) + 1;
                $question->options()->update(['position' => DB::raw('position + '.(int) $offset)]);
            }
            $keepOptions = [];
            foreach ($inputOptions as $j => $option) {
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
                if (! $question->deezer_track) {
                    $this->audio->scheduleDeletion($question->audio_path);
                }
                $question->delete();
            }
        }
    }
}
