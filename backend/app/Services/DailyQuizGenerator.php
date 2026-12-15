<?php

namespace App\Services;

use App\Models\DailyQuizRelease;
use App\Models\Quiz;
use App\Models\User;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class DailyQuizGenerator
{
    public function __construct(private Deezer $deezer, private QuizWriter $writer) {}

    public function generate(string $date, User $owner): void
    {
        $release = $this->releaseFor($date)->first();
        if ($release !== null && ! $this->needsUpdate($release, $release->quiz)) {
            return;
        }

        $themes = collect($this->deezer->genres())->shuffle();
        $previousTheme = DailyQuizRelease::query()->where('slot', DailyQuizRelease::AUTOMATIC)
            ->where('date', '<', $date)->orderByDesc('date')->first()?->quiz->title;
        $themes = $themes->sortBy(fn (array $theme) => $theme['name'] === $previousTheme);

        foreach ($themes as $theme) {
            $questions = $this->questions($this->deezer->genreTracks($theme['id']));
            if (count($questions) < DailyQuizRelease::QUESTION_COUNT) {
                continue;
            }

            try {
                DB::transaction(function () use ($date, $owner, $theme, $questions): void {
                    $data = [
                        'title' => $theme['name'],
                        'answer_mode' => 'text',
                        'questions' => $questions,
                    ];
                    $release = $this->releaseFor($date)->lockForUpdate()->first();
                    if ($release !== null) {
                        $quiz = $release->quiz()->lockForUpdate()->firstOrFail();
                        if ($this->needsUpdate($release, $quiz)) {
                            $quiz->forceFill(['questions_locked_at' => null])->saveOrFail();
                            $this->writer->update($quiz->user, $quiz, $data)
                                ->forceFill(['questions_locked_at' => now()])->saveOrFail();
                        }

                        return;
                    }

                    $quiz = $this->writer->create($owner, $data);
                    $quiz->forceFill([
                        'is_published' => true,
                        'publication_mode' => Quiz::PUBLICATION_RANKED,
                        'questions_locked_at' => now(),
                    ])->saveOrFail();
                    DailyQuizRelease::query()->create([
                        'quiz_id' => $quiz->id,
                        'date' => $date,
                        'slot' => DailyQuizRelease::AUTOMATIC,
                    ]);
                });
            } catch (UniqueConstraintViolationException $exception) {
                if (! $this->releaseFor($date)->exists()) {
                    throw $exception;
                }
            }

            return;
        }

        throw new DomainException('Ни в одной теме нет '.DailyQuizRelease::QUESTION_COUNT.' доступных превью разных исполнителей.');
    }

    /** @param list<int> $trackIds */
    private function questions(array $trackIds): array
    {
        $questions = [];
        $artists = [];
        foreach (collect($trackIds)->unique()->shuffle() as $id) {
            try {
                $track = $this->deezer->readyTrack($id);
            } catch (HttpExceptionInterface $exception) {
                if (in_array($exception->getStatusCode(), [422, 503], true)) {
                    continue;
                }

                throw $exception;
            }

            if (! is_string($track['artist']) || ! is_string($track['title'])) {
                continue;
            }

            $artist = trim($track['artist']);
            $title = trim($track['title']);
            $artistKey = Str::lower(Str::squish($artist));
            if ($artist === '' || $title === '' || isset($artists[$artistKey])) {
                continue;
            }

            $artists[$artistKey] = true;
            $questions[] = [
                'text' => 'Угадайте исполнителя',
                'deezer_track' => ['id' => $track['id'], 'artist' => $artist, 'title' => $title],
                'text_answer' => ['artist' => $artist, 'song_title' => $title],
            ];
            if (count($questions) === DailyQuizRelease::QUESTION_COUNT) {
                break;
            }
        }

        return $questions;
    }

    private function needsUpdate(DailyQuizRelease $release, Quiz $quiz): bool
    {
        return ! $release->isOpen() && $quiz->questions()->count() < DailyQuizRelease::QUESTION_COUNT;
    }

    /** @return Builder<DailyQuizRelease> */
    private function releaseFor(string $date): Builder
    {
        return DailyQuizRelease::query()->where('slot', DailyQuizRelease::AUTOMATIC)->where('date', $date);
    }
}
