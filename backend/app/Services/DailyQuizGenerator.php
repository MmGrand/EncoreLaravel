<?php

namespace App\Services;

use App\Models\DailyQuizRelease;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\User;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class DailyQuizGenerator
{
    private const TRACK_HISTORY_DAYS = 90;

    private const POPULAR_GENRES = [
        132 => 'Поп',
        116 => 'Рэп и хип-хоп',
        152 => 'Рок',
        113 => 'Танцевальные хиты',
        165 => 'R&B',
        106 => 'Электронная музыка',
        169 => 'Соул и фанк',
        197 => 'Латиноамериканские хиты',
        75 => 'Бразильские хиты',
        81 => 'Индийские хиты',
    ];

    public function __construct(private Deezer $deezer, private QuizWriter $writer) {}

    public function generate(string $date, User $owner): void
    {
        $release = $this->releaseFor($date)->first();
        if ($release !== null && ! $this->needsUpdate($release, $release->quiz)) {
            return;
        }

        $day = Carbon::parse($date, DailyQuizRelease::TIMEZONE);
        $usedTracks = $this->usedTracks($day);
        foreach ($this->themes($day) as $themeKey => [$title, $trackIds]) {
            $questions = $this->questions($trackIds, $usedTracks);
            if (count($questions) < DailyQuizRelease::AUTOMATIC_QUESTION_COUNT) {
                continue;
            }

            try {
                DB::transaction(function () use ($date, $owner, $themeKey, $title, $questions): void {
                    $data = [
                        'title' => $title,
                        'answer_mode' => 'text',
                        'questions' => $questions,
                    ];
                    $release = $this->releaseFor($date)->lockForUpdate()->first();
                    if ($release !== null) {
                        $quiz = $release->quiz()->lockForUpdate()->firstOrFail();
                        if ($this->needsUpdate($release, $quiz)) {
                            $quiz->forceFill(['is_published' => false, 'questions_locked_at' => null])->saveOrFail();
                            $this->writer->update($quiz->user, $quiz, $data)
                                ->forceFill(['is_published' => true, 'questions_locked_at' => now()])->saveOrFail();
                            $release->update(['theme_key' => $themeKey]);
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
                        'theme_key' => $themeKey,
                    ]);
                });
            } catch (UniqueConstraintViolationException $exception) {
                if (! $this->releaseFor($date)->exists()) {
                    throw $exception;
                }
            }

            return;
        }

        throw new DomainException('Ни в одной теме нет '.DailyQuizRelease::AUTOMATIC_QUESTION_COUNT.' доступных превью разных исполнителей.');
    }

    /** @return iterable<string, array{string, list<int>}> */
    private function themes(Carbon $day): iterable
    {
        $holidays = File::json(resource_path('data/daily-quiz-holidays.json'), JSON_THROW_ON_ERROR);
        foreach ($holidays as $key => $holiday) {
            if (in_array($day->format('m-d'), $holiday['dates'], true)) {
                yield "holiday:$key" => [$holiday['title'], $this->holidayTracks($holiday['keywords'])];
                break;
            }
        }

        $lastUsed = $this->recentReleases($day)->whereNotNull('theme_key')
            ->orderBy('date')->pluck('date', 'theme_key');
        $genres = collect($this->deezer->genres())
            ->filter(fn (array $genre) => isset(self::POPULAR_GENRES[$genre['id']]))
            ->shuffle()->sortBy(fn (array $genre) => $lastUsed->get('genre:'.$genre['id'])?->toDateString() ?? '');
        foreach ($genres as $genre) {
            $id = (int) $genre['id'];
            yield "genre:$id" => [self::POPULAR_GENRES[$id], $this->deezer->genreTracks($id)];
        }

        yield 'chart' => ['Популярное сейчас', $this->deezer->genreTracks(0)];
    }

    /**
     * @param  list<string>  $keywords
     * @return list<int>
     */
    private function holidayTracks(array $keywords): array
    {
        $tracks = [];
        foreach ($keywords as $keyword) {
            try {
                array_push($tracks, ...$this->deezer->themeTracks($keyword));
            } catch (HttpExceptionInterface $exception) {
                if (! in_array($exception->getStatusCode(), [422, 503], true)) {
                    throw $exception;
                }
            }
        }

        return collect($tracks)->sortByDesc('rank')->pluck('id')->unique()->values()->all();
    }

    /** @return array{ids: array<int, true>, songs: array<string, true>} */
    private function usedTracks(Carbon $day): array
    {
        $used = ['ids' => [], 'songs' => []];
        $tracks = Question::query()->whereIn('quiz_id', $this->recentReleases($day)->select('quiz_id'))
            ->whereNotNull('deezer_track')->pluck('deezer_track');
        foreach ($tracks as $track) {
            $used['ids'][$track['id']] = true;
            $used['songs'][$this->songKey($track['artist'], $track['title'])] = true;
        }

        return $used;
    }

    private function songKey(string $artist, string $title): string
    {
        return Str::lower(Str::squish($artist)).'|'.Str::lower(Str::squish($title));
    }

    /**
     * @param  list<int>  $trackIds
     * @param  array{ids: array<int, true>, songs: array<string, true>}  $usedTracks
     */
    private function questions(array $trackIds, array $usedTracks): array
    {
        $questions = [];
        $artists = [];
        foreach ($trackIds as $id) {
            if (isset($usedTracks['ids'][$id])) {
                continue;
            }
            $usedTracks['ids'][$id] = true;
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
            if ($artist === '' || $title === '' || isset($artists[$artistKey])
                || isset($usedTracks['songs'][$this->songKey($artist, $title)])) {
                continue;
            }

            $artists[$artistKey] = true;
            $questions[] = [
                'text' => 'Угадайте исполнителя',
                'deezer_track' => ['id' => $track['id'], 'artist' => $artist, 'artists' => $track['artists'], 'title' => $title],
                'text_answer' => ['artist' => $artist, 'song_title' => $title],
            ];
            if (count($questions) === DailyQuizRelease::AUTOMATIC_QUESTION_COUNT) {
                break;
            }
        }

        return $questions;
    }

    private function needsUpdate(DailyQuizRelease $release, Quiz $quiz): bool
    {
        $theme = $release->theme_key;

        return ! $release->isOpen()
            && ($theme === null
                || (str_starts_with($theme, 'genre:') && ! isset(self::POPULAR_GENRES[(int) Str::after($theme, ':')]))
                || $quiz->questions()->count() !== DailyQuizRelease::AUTOMATIC_QUESTION_COUNT);
    }

    /** @return Builder<DailyQuizRelease> */
    private function recentReleases(Carbon $day): Builder
    {
        return DailyQuizRelease::query()->where('slot', DailyQuizRelease::AUTOMATIC)
            ->whereBetween('date', [
                $day->copy()->subDays(self::TRACK_HISTORY_DAYS)->toDateString(),
                $day->copy()->addDays(2)->toDateString(),
            ])->where('date', '!=', $day->toDateString());
    }

    /** @return Builder<DailyQuizRelease> */
    private function releaseFor(string $date): Builder
    {
        return DailyQuizRelease::query()->where('slot', DailyQuizRelease::AUTOMATIC)->where('date', $date);
    }
}
