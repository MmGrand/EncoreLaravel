<?php

namespace Tests\Feature;

use App\Models\Question;
use App\Models\Quiz;
use App\Models\User;
use Database\Seeders\LocalDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class LocalDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_local_demo_seed_creates_playable_fixtures_without_duplicates(): void
    {
        $disk = Storage::fake('s3');
        $existing = User::factory()->create();
        $legacy = User::factory()->create(['email' => 'encore-demo-author@example.test']);
        $this->app->instance('env', 'local');
        try {
            $this->seed(LocalDemoSeeder::class);
            $files = $disk->allFiles();
            $this->seed(LocalDemoSeeder::class);
        } finally {
            $this->app->instance('env', 'testing');
        }

        $this->assertDatabaseCount('users', 5);
        $this->assertModelExists($existing);
        $this->assertDatabaseCount('quizzes', 3);
        $this->assertDatabaseCount('questions', 30);
        $this->assertDatabaseCount('quiz_attempts', 2);
        $this->assertDatabaseCount('audio_deletions', 0);
        $this->assertEqualsCanonicalizing($files, $disk->allFiles());
        $this->assertEqualsCanonicalizing(Question::query()->pluck('audio_path')->all(), $files);
        foreach ($files as $file) {
            $wave = $disk->get($file);
            $this->assertSame('RIFF', substr($wave, 0, 4));
            $this->assertSame('WAVE', substr($wave, 8, 4));
            $this->assertSame(960044, strlen($wave));
        }

        $author = User::query()->where('email', 'test@mail.ru')->sole();
        $this->assertSame($legacy->id, $author->id);
        foreach (['test@mail.ru', 'test2@mail.ru', 'test3@mail.ru', 'test4@mail.ru'] as $email) {
            $this->assertTrue(Hash::check('sefa12331', User::query()->where('email', $email)->sole()->password));
        }
        $ranked = $author->quizzes()->where('publication_mode', Quiz::PUBLICATION_RANKED)->sole();
        $guest = $author->quizzes()->where('publication_mode', Quiz::PUBLICATION_GUEST)->sole();
        $this->assertTrue($ranked->is_published);
        $this->assertSame('choice', $ranked->answer_mode);
        $this->assertTrue($guest->is_published);
        $this->assertSame('text', $guest->answer_mode);
        $draft = $author->quizzes()->whereNull('publication_mode')->sole();
        $this->assertFalse($draft->is_published);
        $this->actingAs($author)->putJson("/api/quizzes/$draft->id/publication", ['published' => true])
            ->assertOk()->assertJsonPath('data.is_published', true);

        $this->getJson("/api/quizzes/$ranked->id/leaderboard")
            ->assertOk()->assertJsonPath('meta.total', 2);
        $this->getJson('/api/statistics')->assertOk()->assertJsonPath('attempt_count', 2);
    }

    public function test_demo_seed_only_runs_in_local_environment(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Демо-данные можно добавить только при APP_ENV=local.');

        $this->seed(LocalDemoSeeder::class);
    }

    public function test_failed_audio_write_rolls_back_the_quiz_and_keeps_cleanup_reservations(): void
    {
        $disk = Mockery::mock();
        $disk->shouldReceive('put')->twice()->andReturn(true, false);
        Storage::shouldReceive('disk')->once()->with('s3')->andReturn($disk);
        $this->app->instance('env', 'local');
        try {
            $this->seed(LocalDemoSeeder::class);
            $this->fail('Seeding must report the storage write failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Не удалось записать демо-аудио в локальное хранилище.', $exception->getMessage());
        } finally {
            $this->app->instance('env', 'testing');
        }

        $this->assertDatabaseCount('quizzes', 0);
        $this->assertDatabaseCount('questions', 0);
        $this->assertDatabaseCount('audio_deletions', 10);
    }
}
