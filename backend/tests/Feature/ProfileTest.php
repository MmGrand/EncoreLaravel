<?php

namespace Tests\Feature;

use App\Models\Quiz;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    /**
     * A basic feature test example.
     */
    use RefreshDatabase;

    public function test_profile_endpoints_require_authentication(): void
    {
        $this->getJson('/api/profile')->assertUnauthorized();
        $this->patchJson('/api/profile', ['is_profile_public' => true])->assertUnauthorized();
        $this->getJson('/api/profiles/1')->assertUnauthorized();
    }

    public function test_profile_is_private_by_default_and_the_owner_can_open_and_close_it(): void
    {
        $owner = User::factory()->create(['name' => 'Ночной диджей']);
        $viewer = User::factory()->create();
        $path = "/api/profiles/{$owner->id}";

        $this->actingAs($owner)->getJson('/api/profile')->assertOk()->assertExactJson(['data' => [
            'id' => $owner->id,
            'name' => 'Ночной диджей',
            'bio' => null,
            'favorite_artist' => null,
            'favorite_genres' => [],
            'profile_theme' => 'violet',
            'avatar_key' => null,
            'is_profile_public' => false,
            'statistics' => ['published_quiz_count' => 0, 'ranked_game_count' => 0, 'correct_percentage' => null],
            'quizzes' => [],
        ]]);
        $this->actingAs($viewer)->getJson($path)->assertNotFound();
        $this->getJson('/api/profiles/99999999')->assertNotFound();

        $this->actingAs($owner)->patchJson('/api/profile', [
            'bio' => ' Коллекционирую винил ',
            'favorite_artist' => ' Daft Punk ',
            'favorite_genres' => ['electronic', 'jazz'],
            'profile_theme' => 'mint',
            'avatar_key' => 'vinyl',
            'is_profile_public' => true,
            'id' => $viewer->id,
            'name' => 'Подмена имени',
            'email' => $viewer->email,
        ])->assertOk()->assertJsonPath('data.bio', 'Коллекционирую винил')->assertJsonPath('data.avatar_key', 'vinyl');

        $this->actingAs($viewer)->getJson($path)->assertOk()
            ->assertJsonPath('data.id', $owner->id)
            ->assertJsonPath('data.name', 'Ночной диджей')
            ->assertJsonPath('data.favorite_artist', 'Daft Punk')
            ->assertJsonPath('data.favorite_genres', ['electronic', 'jazz'])
            ->assertJsonPath('data.profile_theme', 'mint')
            ->assertJsonPath('data.avatar_key', 'vinyl')
            ->assertJsonMissingPath('data.email');
        $this->assertDatabaseHas('users', ['id' => $owner->id, 'email' => $owner->email, 'is_profile_public' => true]);
        $this->assertDatabaseHas('users', ['id' => $viewer->id, 'is_profile_public' => false]);

        $this->actingAs($owner)->patchJson('/api/profile', [
            'is_profile_public' => false, 'bio' => '', 'favorite_artist' => null, 'favorite_genres' => [],
        ])->assertOk()->assertJsonPath('data.bio', null)->assertJsonPath('data.favorite_artist', null)
            ->assertJsonPath('data.favorite_genres', [])->assertJsonPath('data.profile_theme', 'mint')
            ->assertJsonPath('data.avatar_key', 'vinyl');
        $this->actingAs($viewer)->getJson($path)->assertNotFound();

        $this->actingAs($owner)->patchJson('/api/profile', ['avatar_key' => null])
            ->assertOk()->assertJsonPath('data.avatar_key', null);
        $this->getJson('/api/profile')->assertOk()->assertJsonPath('data.avatar_key', null);
    }

    public function test_invalid_profile_patch_returns_422_without_saving_any_fields(): void
    {
        $owner = User::factory()->create();
        app()->setLocale('ru');

        $this->actingAs($owner)->patchJson('/api/profile', [
            'bio' => str_repeat('а', 281),
            'favorite_artist' => str_repeat('я', 101),
            'favorite_genres' => ['jazz', 'jazz', 'unknown', 'pop'],
            'profile_theme' => 'unknown',
            'avatar_key' => 'unknown',
            'is_profile_public' => 'true',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['bio', 'favorite_artist', 'favorite_genres', 'favorite_genres.0', 'favorite_genres.2', 'profile_theme', 'avatar_key', 'is_profile_public'])
            ->assertJsonPath('errors.bio.0', 'Поле «о себе» не должно содержать больше 280 символов.');

        $this->assertDatabaseHas('users', ['id' => $owner->id, 'bio' => null, 'profile_theme' => 'violet', 'avatar_key' => null, 'is_profile_public' => false]);
    }

    public function test_profile_shows_only_published_quizzes_and_aggregates_ranked_games(): void
    {
        $player = User::factory()->create(['is_profile_public' => true]);
        $author = User::factory()->create();
        $draft = $this->quiz($player, 'Черновик', false);
        $published = collect(range(1, 7))->map(fn (int $number) => $this->quiz($player, "Квиз {$number}"));
        $published->last()->forceFill(['publication_mode' => Quiz::PUBLICATION_GUEST])->save();
        $firstGame = $this->quiz($author, 'Первая игра');
        $this->attempt($firstGame, $player, 1, 2, 1000);
        $this->attempt($this->quiz($author, 'Вторая игра'), $player, 1, 6, 1000);
        $this->attempt($this->quiz($author, 'Старый результат'), $player, 5, 5, null);
        $this->attempt($this->quiz($author, 'Снят с публикации', false), $player, 3, 3, 1000);
        $this->attempt($published->first(), $author, 3, 3, 1000);

        $this->actingAs($author)->getJson("/api/profiles/{$player->id}")->assertOk()
            ->assertJsonPath('data.statistics', [
                'published_quiz_count' => 7, 'ranked_game_count' => 2, 'correct_percentage' => 25,
            ])->assertJsonPath('data.quizzes', $published->reverse()->take(6)->values()->map(
                fn (Quiz $quiz) => [
                    'id' => $quiz->id,
                    'title' => $quiz->title,
                    'publication_mode' => $quiz->is($published->last()) ? 'guest' : 'ranked',
                ],
            )->all())->assertJsonMissing(['title' => $draft->title])
            ->assertJsonMissingPath('data.attempts');
    }

    public function test_catalog_and_leaderboard_link_to_profiles_only_while_open(): void
    {
        $author = User::factory()->create();
        $player = User::factory()->create(['avatar_key' => 'vinyl']);
        $quiz = $this->quiz($author, 'Музыка');
        $this->attempt($quiz, $player, 1, 1, 1000);
        $leaderboard = "/api/quizzes/{$quiz->id}/leaderboard";

        $this->actingAs($author)->getJson('/api/catalog/quizzes')->assertOk()->assertJsonPath('data.0.creator_profile_id', null);
        $this->getJson($leaderboard)->assertOk()->assertJsonPath('data.0.profile_id', null)
            ->assertJsonPath('data.0.avatar_key', null)->assertJsonPath('data.0.is_current_user', false);

        $this->patchJson('/api/profile', ['is_profile_public' => true])->assertOk();
        $this->actingAs($player)->patchJson('/api/profile', ['is_profile_public' => true])->assertOk();
        $this->getJson('/api/catalog/quizzes')->assertOk()->assertJsonPath('data.0.creator_profile_id', $author->id);
        $this->getJson($leaderboard)->assertOk()->assertJsonPath('data.0.profile_id', $player->id)
            ->assertJsonPath('data.0.avatar_key', 'vinyl')->assertJsonPath('data.0.is_current_user', true);

        $this->patchJson('/api/profile', ['is_profile_public' => false])->assertOk();
        $this->actingAs($author)->patchJson('/api/profile', ['is_profile_public' => false])->assertOk();
        $this->getJson('/api/catalog/quizzes')->assertOk()->assertJsonPath('data.0.creator_profile_id', null);
        $this->getJson($leaderboard)->assertOk()->assertJsonPath('data.0.profile_id', null)
            ->assertJsonPath('data.0.avatar_key', null)->assertJsonPath('data.0.is_current_user', false);
    }

    private function quiz(User $author, string $title, bool $published = true): Quiz
    {
        $quiz = $author->quizzes()->make(['title' => $title]);
        $quiz->is_published = $published;
        $quiz->save();

        return $quiz;
    }

    private function attempt(Quiz $quiz, User $player, int $score, int $total, ?int $duration): void
    {
        $quiz->attempts()->create([
            'user_id' => $player->id,
            'score' => $score,
            'total' => $total,
            'duration_ms' => $duration,
            'created_at' => now(),
        ]);
    }
}
