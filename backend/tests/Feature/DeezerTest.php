<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DeezerTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://cdn-preview.dzcdn.net/stream';

    public function test_search_returns_track_covers_and_durations_without_preview_urls(): void
    {
        config(['services.deezer.enabled' => false]);
        Http::preventStrayRequests();
        $this->getJson('/api/deezer/search?q=artist')->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson('/api/deezer/search?q=artist')->assertServiceUnavailable();
        config(['services.deezer.enabled' => true]);
        $cover = 'https://e-cdn-images.dzcdn.net/images/cover.jpg';
        Http::fake([
            'api.deezer.com/search*' => Http::sequence()->push(['data' => [
                ['id' => 7, 'title' => 'Песня', 'artist' => ['name' => 'Группа'], 'preview' => self::URL,
                    'album' => ['cover_small' => $cover], 'duration' => 185],
                ['id' => 8, 'title' => 'Другая песня', 'artist' => ['name' => 'Группа']],
            ]])->push(['error' => ['code' => 4]]),
            'api.deezer.com/track/7' => Http::response([
                'id' => 7, 'title' => 'Песня', 'artist' => ['name' => 'Группа'], 'preview' => self::URL,
                'contributors' => [
                    ['name' => 'группа', 'role' => 'Main'],
                    ['name' => 'Соисполнитель', 'role' => 'Featured'],
                    ['name' => 'Автор текста', 'role' => 'Lyricist'],
                ],
            ]),
            'api.deezer.com/track/8' => Http::response(['id' => 8, 'preview' => '']),
        ]);
        $this->getJson('/api/deezer/search?q=artist')->assertOk()->assertJsonPath('data.0.cover', $cover)
            ->assertJsonPath('data.0.duration', 185)->assertJsonMissingPath('data.0.preview')
            ->assertJsonPath('data.1.cover', null);
        Http::assertSentCount(1);
        $this->getJson('/api/deezer/tracks/7/preview')->assertOk()->assertExactJson([
            'id' => 7, 'title' => 'Песня', 'artist' => 'Группа', 'artists' => ['Группа', 'Соисполнитель'], 'playback_url' => self::URL,
        ]);
        $this->getJson('/api/deezer/tracks/8/preview')->assertUnprocessable();
        $this->getJson('/api/deezer/search?q=artist')->assertTooManyRequests();
    }

    public function test_sync_adds_credited_artists_to_an_existing_question_and_accepts_each_artist(): void
    {
        config(['services.deezer.enabled' => true]);
        Http::preventStrayRequests();
        Http::fake([
            'api.deezer.com/track/3410229851' => Http::response([
                'id' => 3410229851,
                'artist' => ['name' => 'Disco Lines'],
                'contributors' => [['name' => 'Tinashe', 'role' => 'Main']],
            ]),
        ]);
        $owner = User::factory()->create();
        $quiz = $this->actingAs($owner)->postJson('/api/quizzes', [
            'title' => 'Квиз', 'answer_mode' => 'text',
            'questions' => [[
                'text' => 'Угадайте исполнителя',
                'deezer_track' => ['id' => 3410229851, 'title' => 'No Broke Boys', 'artist' => 'Disco Lines'],
                'text_answer' => ['artist' => 'Disco Lines', 'song_title' => 'No Broke Boys'],
            ]],
        ])->assertCreated()->json('data');
        $this->artisan('deezer:sync-artists')->assertSuccessful();
        $this->artisan('deezer:sync-artists')->assertSuccessful();
        $this->putJson('/api/quizzes/'.$quiz['id'], $quiz)->assertOk()
            ->assertJsonPath('data.questions.0.deezer_track.artists', ['Disco Lines', 'Tinashe']);
        $owner->quizzes()->whereKey($quiz['id'])->update(['is_published' => true, 'publication_mode' => 'guest']);

        $url = '/api/quizzes/'.$quiz['id'].'/guest-play/questions/'.$quiz['questions'][0]['id'].'/answer';
        foreach (['Tinashe', 'Disco Lines'] as $name) {
            $this->postJson($url, ['answer_text' => $name])->assertOk()
                ->assertJsonPath('is_correct', true)->assertJsonPath('correct_artist', 'Disco Lines, Tinashe');
        }
        Http::assertSentCount(1);
    }

    public function test_preview_question_round_trips_and_failed_ranked_preflight_can_be_retried(): void
    {
        config(['services.deezer.enabled' => true]);
        Http::preventStrayRequests();
        Http::fake([
            'api.deezer.com/track/7' => Http::response(['id' => 7, 'preview' => self::URL]),
            self::URL => Http::sequence()->push('', 503)->push(''),
        ]);
        $track = ['id' => 7, 'artist' => 'Группа', 'title' => 'Песня'];
        $owner = User::factory()->create();
        $quiz = $this->actingAs($owner)->postJson('/api/quizzes', ['title' => 'Музыка', 'questions' => [[
            'text' => 'Угадайте песню', 'deezer_track' => $track,
            'options' => [['text' => 'Первый', 'is_correct' => true], ['text' => 'Второй', 'is_correct' => false]],
        ]]])->assertCreated()->assertJsonPath('data.questions.0.deezer_track.id', 7)->json('data');
        $this->putJson('/api/quizzes/'.$quiz['id'], $quiz)->assertOk();
        $this->assertDatabaseCount('audio_deletions', 0);
        $owner->quizzes()->whereKey($quiz['id'])->update(['is_published' => true, 'publication_mode' => 'guest']);
        $guest = '/api/quizzes/'.$quiz['id'].'/guest-play';
        $this->getJson($guest)->assertOk()->assertJsonMissingPath('data.questions.0.deezer_track')
            ->assertJsonMissingPath('data.questions.0.audio_path');
        $this->getJson($guest.'/questions/'.$quiz['questions'][0]['id'].'/audio')->assertOk()->assertJsonPath('playback_url', self::URL);
        $owner->quizzes()->whereKey($quiz['id'])->update(['publication_mode' => 'ranked']);
        $this->actingAs(User::factory()->create());
        $ranked = '/api/quizzes/'.$quiz['id'].'/ranked-play';
        $this->postJson('/api/audio/playback-url', ['object_key' => $quiz['questions'][0]['audio_path']])->assertNotFound();
        $this->postJson($ranked.'/questions')->assertServiceUnavailable();
        $this->getJson($ranked)->assertJsonPath('status', 'ready');
        $this->freezeTime();
        $this->postJson($ranked.'/questions')->assertOk()->assertJsonPath('remaining_ms', 30000)->assertJsonPath('playback_url', self::URL);
        $this->travel(21)->seconds();
        $this->getJson($ranked)->assertJsonPath('status', 'question')->assertJsonPath('remaining_ms', 9000);
        $this->travel(10)->seconds();
        $this->getJson($ranked)->assertJsonPath('status', 'completed')->assertJsonPath('result.duration_ms', 30000)
            ->assertJsonPath('result.details.0.deezer_track.id', 7);
    }
}
