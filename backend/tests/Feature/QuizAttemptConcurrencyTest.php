<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Tests\TestCase;

class QuizAttemptConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    public function test_concurrent_ranked_answers_save_only_one_result(): void
    {
        $owner = User::factory()->create();
        $player = User::factory()->create();
        $quiz = $owner->quizzes()->create(['title' => 'Concurrent ranked']);
        $quiz->is_published = true;
        $quiz->save();
        $question = $quiz->questions()->create([
            'text' => 'Question', 'audio_path' => 'quiz-audio/ranked-concurrency.wav', 'audio_duration_ms' => 20000, 'position' => 0,
        ]);
        $correct = $question->options()->create(['text' => 'Yes', 'is_correct' => true, 'position' => 0]);
        $question->options()->create(['text' => 'No', 'is_correct' => false, 'position' => 1]);
        $this->actingAs($player)->postJson('/api/quizzes/'.$quiz->id.'/ranked-play/questions')->assertOk();
        $workerData = json_encode([
            'user_id' => $player->id, 'quiz_id' => $quiz->id, 'question_id' => $question->id, 'option_id' => $correct->id,
        ], JSON_THROW_ON_ERROR);
        $prefix = 'encore-ranked-'.bin2hex(random_bytes(6));
        $processes = [];

        try {
            DB::transaction(function () use ($quiz, $workerData, $prefix, &$processes): void {
                $quiz->newQuery()->whereKey($quiz->id)->lockForUpdate()->firstOrFail();
                for ($i = 0; $i < 2; $i++) {
                    $processes[] = Process::path(base_path())->timeout(90)->env([
                        'APP_ENV' => 'testing',
                        'APP_KEY' => config('app.key'),
                        'DB_CONNECTION' => 'pgsql',
                        'DB_HOST' => config('database.connections.pgsql.host'),
                        'DB_PORT' => (string) config('database.connections.pgsql.port'),
                        'DB_DATABASE' => getenv('TEST_DB_DATABASE'),
                        'TEST_DB_DATABASE' => getenv('TEST_DB_DATABASE'),
                        'DB_USERNAME' => config('database.connections.pgsql.username'),
                        'DB_PASSWORD' => config('database.connections.pgsql.password'),
                        'DB_URL' => '',
                        'PGAPPNAME' => $prefix.'-'.$i,
                        'RANKED_QUIZ_WORKER_DATA' => $workerData,
                    ])->start([
                        PHP_BINARY, base_path('vendor/phpunit/phpunit/phpunit'), '--do-not-cache-result',
                        '--fail-on-empty-test-suite', '--fail-on-skipped', '--fail-on-incomplete',
                        base_path('tests/Support/RankedQuizWorkerTest.php'),
                    ]);
                }

                $deadline = microtime(true) + 10;
                do {
                    foreach ($processes as $process) {
                        if (! $process->running()) {
                            $this->fail('Ranked worker exited early: '.$process->errorOutput().$process->output());
                        }
                        $process->ensureNotTimedOut();
                    }
                    DB::statement('SELECT pg_stat_clear_snapshot()');
                    $waiting = DB::table('pg_stat_activity')
                        ->whereIn('application_name', [$prefix.'-0', $prefix.'-1'])
                        ->where('wait_event_type', 'Lock')->count();
                    if ($waiting === 2) {
                        break;
                    }
                    usleep(100000);
                } while (microtime(true) < $deadline);
                $this->assertSame(2, $waiting, 'Both ranked requests must wait on the quiz lock.');
            });

            foreach ($processes as $process) {
                $result = $process->wait();
                $this->assertTrue($result->successful(), $result->errorOutput().$result->output());
            }
            $this->assertDatabaseCount('quiz_attempts', 1);
            $this->assertDatabaseHas('quiz_attempts', ['quiz_id' => $quiz->id, 'user_id' => $player->id, 'score' => 1]);
        } finally {
            foreach ($processes as $process) {
                if ($process->running()) {
                    $process->stop();
                }
            }
        }
    }

    public function test_concurrent_retries_save_one_attempt_and_reject_different_answers(): void
    {
        $user = User::factory()->create();
        $quiz = $user->quizzes()->create(['title' => 'Concurrent']);
        $question = $quiz->questions()->create([
            'text' => 'Question', 'audio_path' => 'quiz-audio/concurrency.wav', 'audio_duration_ms' => 1000, 'position' => 0,
        ]);
        $correct = $question->options()->create(['text' => 'Yes', 'is_correct' => true, 'position' => 0]);
        $wrong = $question->options()->create(['text' => 'No', 'is_correct' => false, 'position' => 1]);
        $payload = [
            'idempotency_key' => (string) Str::uuid(),
            'answers' => [['question_id' => $question->id, 'option_id' => $correct->id]],
        ];
        $expected = [
            'score' => 1,
            'total' => 1,
            'details' => [[
                'question_id' => $question->id,
                'correct_option_id' => $correct->id,
                'chosen_option_id' => $correct->id,
                'is_correct' => true,
            ]],
            'is_saved' => true,
        ];
        $workerData = json_encode([
            'user_id' => $user->id, 'quiz_id' => $quiz->id, 'payload' => $payload, 'expected' => $expected,
        ], JSON_THROW_ON_ERROR);
        $prefix = 'encore-concurrency-'.bin2hex(random_bytes(6));
        $processes = [];

        try {
            DB::transaction(function () use ($quiz, $workerData, $prefix, &$processes): void {
                $quiz->newQuery()->whereKey($quiz->id)->lockForUpdate()->firstOrFail();
                for ($i = 0; $i < 2; $i++) {
                    $processes[] = Process::path(base_path())->timeout(90)->env([
                        'APP_ENV' => 'testing',
                        'APP_KEY' => config('app.key'),
                        'DB_CONNECTION' => 'pgsql',
                        'DB_HOST' => config('database.connections.pgsql.host'),
                        'DB_PORT' => (string) config('database.connections.pgsql.port'),
                        'DB_DATABASE' => getenv('TEST_DB_DATABASE'),
                        'TEST_DB_DATABASE' => getenv('TEST_DB_DATABASE'),
                        'DB_USERNAME' => config('database.connections.pgsql.username'),
                        'DB_PASSWORD' => config('database.connections.pgsql.password'),
                        'DB_URL' => '',
                        'PGAPPNAME' => $prefix.'-'.$i,
                        'QUIZ_ATTEMPT_WORKER_DATA' => $workerData,
                    ])->start([
                        PHP_BINARY, base_path('vendor/phpunit/phpunit/phpunit'), '--do-not-cache-result',
                        '--fail-on-empty-test-suite', '--fail-on-skipped', '--fail-on-incomplete',
                        base_path('tests/Support/QuizAttemptWorkerTest.php'),
                    ]);
                }

                $deadline = microtime(true) + 45;
                do {
                    foreach ($processes as $process) {
                        if (! $process->running()) {
                            $this->fail('Attempt worker exited early: '.$process->errorOutput().$process->output());
                        }
                        $process->ensureNotTimedOut();
                    }
                    // PostgreSQL caches activity statistics for the duration of a transaction.
                    DB::statement('SELECT pg_stat_clear_snapshot()');
                    $waiting = DB::table('pg_stat_activity')
                        ->whereIn('application_name', [$prefix.'-0', $prefix.'-1'])
                        ->where('wait_event_type', 'Lock')->count();
                    if ($waiting === 2) {
                        break;
                    }
                    usleep(100000);
                } while (microtime(true) < $deadline);
                $activity = DB::table('pg_stat_activity')->whereRaw('datname = current_database()')
                    ->get(['application_name', 'state', 'wait_event_type', 'wait_event']);
                $this->assertSame(2, $waiting, 'Both transactions must be blocked before releasing the quiz lock: '.$activity->toJson());
            });

            foreach ($processes as $process) {
                $result = $process->wait();
                $this->assertTrue($result->successful(), $result->errorOutput().$result->output());
            }
            $this->assertDatabaseCount('quiz_attempts', 1);
            $this->assertSame($expected, $quiz->attempts()->sole()->result_snapshot);

            $payload['answers'][0]['option_id'] = $wrong->id;
            $this->actingAs($user)->postJson('/api/quizzes/'.$quiz->id.'/attempts', $payload)->assertConflict();
            $this->assertDatabaseCount('quiz_attempts', 1);
        } finally {
            foreach ($processes as $process) {
                if ($process->running()) {
                    $process->stop();
                }
            }
        }
    }
}
