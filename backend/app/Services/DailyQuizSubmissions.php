<?php

namespace App\Services;

use App\Models\DailyQuizRelease;
use App\Models\DailyQuizSubmission;
use App\Models\Quiz;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DailyQuizSubmissions
{
    public function __construct(private QuizAudio $audio) {}

    public function schedule(DailyQuizSubmission $submission, string $date): DailyQuizRelease
    {
        $source = $submission->quiz;
        $this->ensurePending($submission);
        $this->ensureSlotAvailable($date);

        $reservations = [];
        foreach ($source->questions->whereNull('deezer_track') as $question) {
            $reservations[$question->id] = $this->audio->reserve();
        }

        return DB::transaction(function () use ($submission, $source, $date, $reservations): DailyQuizRelease {
            $source = Quiz::query()->lockForUpdate()->findOrFail($source->id);
            $submission = DailyQuizSubmission::query()->lockForUpdate()->findOrFail($submission->id);
            $this->ensurePending($submission);
            $this->ensureSlotAvailable($date);
            $source->load('questions.options');
            if ($source->questions->count() !== DailyQuizRelease::QUESTION_COUNT) {
                throw new DomainException('Для квиза дня нужно ровно '.DailyQuizRelease::QUESTION_COUNT.' вопросов.');
            }

            $quiz = $source->replicate()->setRelations([]);
            $quiz->forceFill([
                'is_published' => true,
                'publication_mode' => Quiz::PUBLICATION_RANKED,
                'questions_locked_at' => now(),
            ])->saveOrFail();

            $disk = Storage::disk('s3');
            $copied = [];
            foreach ($source->questions as $question) {
                $path = 'preview/'.Str::uuid();
                if ($question->deezer_track === null) {
                    $path = $reservations[$question->id] ?? throw new DomainException('Аудио изменилось. Повторите назначение выпуска.');
                    DB::table('audio_deletions')->where('object_key', $path)->lockForUpdate()->firstOrFail();
                    if (! $disk->copy($question->audio_path, $path)) {
                        throw new DomainException('Не удалось скопировать аудио. Повторите назначение выпуска.');
                    }
                    $copied[] = $path;
                }

                $copy = $question->replicate()->setRelations([]);
                $copy->audio_path = $path;
                $quiz->questions()->save($copy);
                $copy->options()->createMany($question->options->map(
                    fn ($option) => $option->only(['text', 'is_correct', 'position'])
                ));
            }
            DB::table('audio_deletions')->whereIn('object_key', $copied)->delete();

            return DailyQuizRelease::query()->create([
                'quiz_id' => $quiz->id,
                'submission_id' => $submission->id,
                'slot' => DailyQuizRelease::COMMUNITY,
                'date' => $date,
            ]);
        });
    }

    public function reject(DailyQuizSubmission $submission): void
    {
        DB::transaction(function () use ($submission): void {
            $submission = DailyQuizSubmission::query()->lockForUpdate()->findOrFail($submission->id);
            $this->ensurePending($submission);
            $submission->rejected_at = now();
            $submission->saveOrFail();
        });
    }

    private function ensurePending(DailyQuizSubmission $submission): void
    {
        if ($submission->summary()['status'] !== 'pending') {
            throw new DomainException('Заявка уже рассмотрена.');
        }
    }

    private function ensureSlotAvailable(string $date): void
    {
        if ($date < DailyQuizRelease::today()->toDateString()) {
            throw new DomainException('Нельзя назначить выпуск на прошедшую дату.');
        }
        if (DailyQuizRelease::query()->where('slot', DailyQuizRelease::COMMUNITY)->where('date', $date)->exists()) {
            throw new DomainException('На эту дату уже назначен выпуск сообщества.');
        }
    }
}
