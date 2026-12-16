<?php

namespace Database\Seeders;

use App\Models\Quiz;
use App\Models\User;
use App\Services\QuizAudio;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class LocalDemoSeeder extends Seeder
{
    private const MELODIES = [
        'Восходящая гамма' => [60, 62, 64, 67, 69, 72, 74, 76],
        'Нисходящая гамма' => [79, 76, 74, 72, 69, 67, 64, 60],
        'Чередование нот' => [60, 67, 60, 67, 62, 69, 62, 69],
        'Восходящие скачки' => [60, 60, 65, 65, 72, 72, 77, 77],
        'Нисходящие скачки' => [79, 79, 74, 74, 67, 67, 62, 62],
        'Мелодия-арка' => [60, 64, 67, 72, 76, 72, 67, 64],
        'Движение вниз и вверх' => [76, 72, 69, 64, 60, 64, 69, 72],
        'Повтор одной ноты' => [67, 67, 67, 67, 67, 67, 67, 67],
        'Ступень вверх и назад' => [60, 62, 60, 62, 60, 62, 60, 62],
        'Повтор восходящего мотива' => [60, 62, 64, 67, 60, 62, 64, 67],
    ];

    public function run(QuizAudio $audio): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('Демо-данные можно добавить только при APP_ENV=local.');
        }

        $author = $this->user('test@mail.ru', 'author', 'Мира Ветрова', [
            'bio' => 'Собираю квизы из коротких мелодий.',
            'favorite_artist' => 'Синтезатор Encore',
            'favorite_genres' => ['pop', 'jazz'],
            'is_profile_public' => true,
        ]);
        $firstPlayer = $this->user('test2@mail.ru', 'player', 'Алексей Орлов', ['is_profile_public' => true]);
        $secondPlayer = $this->user('test3@mail.ru', 'listener', 'Софья Лебедева');
        $this->user('test4@mail.ru', 'new-player', 'Новый игрок');

        $this->createQuiz($audio, $author, '[Демо] Мелодии на слух', Quiz::PUBLICATION_RANKED, 0, [[$firstPlayer, 3, 12500], [$secondPlayer, 2, 18100]]);
        $this->createQuiz($audio, $author, '[Демо] Угадай исполнителя', Quiz::PUBLICATION_GUEST, 5);
        $this->createQuiz($audio, $author, '[Демо] Черновик на 10 вопросов', null, -5);
    }

    /**
     * @param  array<string, mixed>  $profile
     */
    private function user(string $email, string $legacyLogin, string $name, array $profile = []): User
    {
        return DB::transaction(function () use ($email, $legacyLogin, $name, $profile): User {
            $existing = User::query()->where('email', $email)->first();
            if ($existing !== null) {
                return $existing;
            }

            $legacy = User::query()->where('email', "encore-demo-$legacyLogin@example.test")->lockForUpdate()->first();
            if ($legacy !== null) {
                $legacy->update(['email' => $email, 'password' => 'sefa12331']);

                return $legacy;
            }

            return User::query()->firstOrCreate(
                ['email' => $email],
                ['name' => $name, 'password' => 'sefa12331', ...$profile],
            );
        });
    }

    /**
     * @param  list<array{User, int, int}>  $results
     */
    private function createQuiz(QuizAudio $audio, User $author, string $title, ?string $mode, int $transpose, array $results = []): void
    {
        if ($author->quizzes()->where('title', $title)->exists()) {
            return;
        }

        $paths = array_map(fn (): string => $audio->reserve(), array_values(self::MELODIES));
        DB::transaction(function () use ($author, $title, $mode, $transpose, $results, $paths): void {
            $author->newQuery()->lockForUpdate()->findOrFail($author->id);
            if ($author->quizzes()->where('title', $title)->exists()) {
                return;
            }

            $quiz = $author->quizzes()->create([
                'title' => $title,
                'description' => 'Десять сгенерированных мелодий для локальной проверки Encore.',
                'answer_mode' => $mode === Quiz::PUBLICATION_GUEST ? 'text' : 'choice',
            ]);
            $quiz->forceFill([
                'is_published' => $mode !== null,
                'publication_mode' => $mode,
                'questions_locked_at' => $results === [] ? null : now()->subDays(3),
            ])->save();
            $this->createQuestions($quiz, $paths, $transpose);

            foreach ($results as $index => [$player, $score, $duration]) {
                $quiz->attempts()->create([
                    'user_id' => $player->id,
                    'score' => $score,
                    'total' => count(self::MELODIES),
                    'duration_ms' => $duration,
                    'created_at' => now()->subDays($index + 1),
                ]);
            }
        });
    }

    /**
     * @param  list<string>  $paths
     */
    private function createQuestions(Quiz $quiz, array $paths, int $transpose): void
    {
        $disk = Storage::disk('s3');
        $labels = array_keys(self::MELODIES);
        $textMode = $quiz->answer_mode === 'text';

        foreach ($labels as $position => $label) {
            $path = $paths[$position];
            DB::table('audio_deletions')->where('object_key', $path)->lockForUpdate()->firstOrFail();
            if (! $disk->put($path, $this->wave(self::MELODIES[$label], $transpose), ['ContentType' => 'audio/wav'])) {
                throw new RuntimeException('Не удалось записать демо-аудио в локальное хранилище.');
            }

            $options = [$label, $labels[($position + 1) % count($labels)], $labels[($position + 2) % count($labels)]];
            $offset = $position % count($options);
            $options = array_merge(array_slice($options, $offset), array_slice($options, 0, $offset));
            $question = $quiz->questions()->create([
                'text' => $textMode
                    ? 'Введите имя исполнителя: «'.implode('», «', $options).'».'
                    : 'Как меняются ноты в этой мелодии?',
                'position' => $position,
                'audio_path' => $path,
                'audio_duration_ms' => QuizAudio::FRAGMENT_SECONDS * 1000,
                'text_answer' => $textMode ? [
                    'artist' => $label,
                    'song_title' => 'Этюд №'.($position + 1),
                    'alternatives' => [],
                    'excluded' => [],
                ] : null,
            ]);
            if (! $textMode) {
                foreach ($options as $index => $option) {
                    $question->options()->create([
                        'text' => $option,
                        'position' => $index,
                        'is_correct' => $option === $label,
                    ]);
                }
            }

            DB::table('audio_deletions')->where('object_key', $path)->delete();
        }
    }

    /**
     * @param  list<int>  $notes
     */
    private function wave(array $notes, int $transpose): string
    {
        $sampleRate = 16000;
        $repetitions = 5;
        $samplesPerNote = intdiv($sampleRate * QuizAudio::FRAGMENT_SECONDS, count($notes) * $repetitions);
        $phrase = '';

        foreach ($notes as $note) {
            $step = 2 * M_PI * 440 * 2 ** (($note + $transpose - 69) / 12) / $sampleRate;
            for ($sample = 0; $sample < $samplesPerNote; $sample++) {
                $envelope = min(1, $sample / 160, ($samplesPerNote - 1 - $sample) / 800);
                $phrase .= pack('v', (int) (sin($step * $sample) * 9500 * $envelope));
            }
        }

        $samples = str_repeat($phrase, $repetitions);
        $size = strlen($samples);

        return 'RIFF'.pack('V', $size + 36).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, $sampleRate, $sampleRate * 2, 2, 16)
            .'data'.pack('V', $size).$samples;
    }
}
