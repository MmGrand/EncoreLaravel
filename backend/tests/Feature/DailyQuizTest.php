<?php

namespace Tests\Feature;

use App\Models\DailyQuizRelease;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

class DailyQuizTest extends TestCase
{
    use RefreshDatabase;

    public function test_author_submits_once_and_the_operator_can_reject(): void
    {
        $author = User::factory()->create();
        $quiz = $this->quiz($author);
        $incomplete = $author->quizzes()->create(['title' => 'Черновик']);
        $url = "/api/quizzes/{$quiz->id}/daily-submission";
        $this->postJson($url)->assertUnauthorized();
        $this->actingAs(User::factory()->create())->postJson($url)->assertNotFound();

        $this->actingAs($author)->postJson("/api/quizzes/{$incomplete->id}/daily-submission")->assertUnprocessable();
        $this->actingAs($author)->postJson($url)->assertCreated()
            ->assertJsonPath('data.status', 'pending');
        $this->postJson($url)->assertOk()->assertJsonPath('data.status', 'pending');
        $this->assertDatabaseCount('daily_quiz_submissions', 1);
        $id = $quiz->dailySubmission()->firstOrFail()->id;
        $this->artisan('daily-quizzes:submissions')->expectsOutputToContain($quiz->title)->assertSuccessful();
        $this->artisan('daily-quizzes:submissions', ['action' => 'show', 'id' => $id])
            ->expectsOutputToContain('Верно')->assertSuccessful();
        $this->artisan('daily-quizzes:submissions', ['action' => 'reject', 'id' => $id])->assertSuccessful();
        $this->postJson($url)->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->getJson('/api/quizzes?search=Квиз')->assertJsonPath('data.0.daily_submission.status', 'rejected');
    }

    public function test_community_release_opens_at_moscow_midnight_and_its_ranked_attempt_survives_source_deletion(): void
    {
        Storage::fake('s3');
        $this->travelTo(Carbon::parse('2027-01-02T20:59:59Z'));
        $author = User::factory()->create();
        $quiz = $this->quiz($author);
        $original = $quiz->questions()->firstOrFail();
        $this->putAudio($quiz);
        $this->actingAs($author)->postJson("/api/quizzes/{$quiz->id}/daily-submission")->assertCreated();
        $this->schedule($quiz)->assertSuccessful();
        $copy = DailyQuizRelease::query()->sole()->quiz;
        $question = $copy->questions()->with('options')->firstOrFail();
        $url = "/api/quizzes/{$copy->id}";

        $this->assertNotSame($original->id, $question->id);
        $this->assertNotSame($original->audio_path, $question->audio_path);
        Storage::disk('s3')->assertExists($question->audio_path);
        $this->getJson('/api/daily-quizzes/today')->assertExactJson(['data' => [
            'date' => '2027-01-02', 'next_release_at' => '2027-01-03T00:00:00+03:00', 'community' => null, 'automatic' => null,
        ]]);
        $this->getJson("$url/play")->assertNotFound();
        $this->getJson("$url/leaderboard")->assertNotFound();
        $this->postJson('/api/audio/playback-url', ['object_key' => $question->audio_path])->assertNotFound();
        $this->putJson("$url/publication", ['published' => false])->assertForbidden();
        $this->deleteJson($url)->assertForbidden();
        $this->deleteJson("/api/quizzes/{$quiz->id}")->assertNoContent();
        $this->assertDatabaseMissing('audio_deletions', ['object_key' => $question->audio_path]);

        $this->travel(1)->second();
        $this->getJson('/api/daily-quizzes/today')->assertOk()
            ->assertJsonPath('data.community.quiz_id', $copy->id)->assertJsonPath('data.community.author', $author->name);
        $this->getJson('/api/quizzes')->assertJsonCount(0, 'data');
        $this->getJson("$url/play")->assertJsonPath('data.ranked', false);
        $this->actingAs(User::factory()->create());
        $this->getJson('/api/catalog/quizzes')->assertJsonCount(0, 'data');
        $ranked = "$url/ranked-play/questions";
        $this->postJson($ranked)->assertOk();
        $this->postJson("$ranked/{$question->id}/answer", ['option_id' => $question->options[0]->id])
            ->assertOk()->assertJsonPath('answer.is_correct', true);
        foreach ($copy->questions()->skip(1)->get() as $remaining) {
            $this->postJson($ranked)->assertOk();
            $this->postJson("$ranked/{$remaining->id}/answer", ['option_id' => null])->assertOk();
        }
        $this->postJson($ranked)->assertOk()->assertJsonPath('status', 'completed');
        $this->assertDatabaseCount('quiz_attempts', 1);

        $this->travel(1)->day();
        $this->getJson('/api/daily-quizzes/today')->assertJsonPath('data.community', null);
        $this->getJson("$url/leaderboard")->assertJsonPath('data.0.score', 1);
    }

    public function test_failed_audio_copy_leaves_slot_available_for_retry_and_a_second_submission_cannot_take_it(): void
    {
        Storage::fake('s3');
        $this->travelTo(Carbon::parse('2027-01-02T20:59:59Z'));
        $author = User::factory()->create();
        $quiz = $this->quiz($author);
        $this->actingAs($author)->postJson("/api/quizzes/{$quiz->id}/daily-submission")->assertCreated();

        $this->schedule($quiz)->assertFailed();
        $this->assertDatabaseCount('daily_quiz_releases', 0);
        $this->assertDatabaseCount('quizzes', 1);
        $this->assertDatabaseCount('audio_deletions', 10);
        $this->postJson("/api/quizzes/{$quiz->id}/daily-submission")->assertJsonPath('data.status', 'pending');

        $this->putAudio($quiz);
        $this->schedule($quiz)->assertSuccessful();
        $this->postJson("/api/quizzes/{$quiz->id}/daily-submission")->assertJsonPath('data.date', '2027-01-03');
        $second = $this->quiz($author);
        $this->postJson("/api/quizzes/{$second->id}/daily-submission")->assertCreated();
        $this->schedule($second)->assertFailed();
        $this->assertDatabaseCount('daily_quiz_releases', 1);
    }

    public function test_generator_uses_playable_distinct_artists_and_is_repeatable(): void
    {
        $owner = User::factory()->create();
        $this->travelTo(Carbon::parse('2027-01-02T21:00:00Z'));
        config([
            'services.deezer.enabled' => true,
            'daily-quizzes.owner_id' => $owner->id,
            'daily-quizzes.themes' => [
                ['title' => 'Неполная тема', 'tracks' => [1, 2]],
                ['title' => 'Тема дня', 'tracks' => [...range(1, 14), 14]],
            ],
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'api.deezer.com/track/*' => function (Request $request) {
                $id = (int) Str::afterLast($request->url(), '/');

                return Http::response([
                    'id' => $id, 'title' => $id === 9 ? ['invalid'] : "Песня $id",
                    'artist' => ['name' => 'Исполнитель '.min($id, 13)],
                    'preview' => $id === 1 ? '' : "https://preview.dzcdn.net/$id.mp3",
                ]);
            },
            'preview.dzcdn.net/2.mp3' => Http::response('', 404),
            'preview.dzcdn.net/*' => Http::response(),
        ]);

        $this->artisan('daily-quizzes:generate')->assertSuccessful();
        $this->assertDatabaseCount('daily_quiz_releases', 3);
        $this->getJson('/api/daily-quizzes/today')->assertJsonPath('data.automatic.title', 'Тема дня');
        $quiz = DailyQuizRelease::query()->where('date', '2027-01-03')->sole()->quiz;
        $this->assertSame('text', $quiz->answer_mode);
        $this->assertCount(10, $quiz->questions->pluck('deezer_track.artist')->unique());
        $this->assertEmpty($quiz->questions->pluck('deezer_track.id')->intersect([1, 2, 9]));
        $requests = Http::recorded()->count();
        $this->artisan('daily-quizzes:generate')->assertSuccessful();
        Http::assertSentCount($requests);
        $this->assertDatabaseCount('quizzes', 3);

        $future = DailyQuizRelease::query()->where('date', '2027-01-04')->sole()->quiz;
        $future->questions()->where('position', '>=', 5)->delete();
        $quiz->questions()->where('position', '>=', 5)->delete();
        $this->artisan('daily-quizzes:generate')->assertSuccessful();
        $this->assertSame(10, $future->questions()->count());
        $this->assertSame(5, $quiz->questions()->count());
        $this->assertDatabaseCount('quizzes', 3);
    }

    public function test_generator_reports_an_unavailable_slot_without_writing_a_partial_quiz(): void
    {
        config([
            'services.deezer.enabled' => true,
            'daily-quizzes.owner_id' => User::factory()->create()->id,
            'daily-quizzes.themes' => [['title' => 'Тема', 'tracks' => [1, 2, 3, 4, 5]]],
        ]);
        Http::preventStrayRequests();
        Http::fake(['api.deezer.com/track/*' => Http::response(null, 429)]);
        Log::spy();
        $this->artisan('daily-quizzes:generate')->assertFailed();
        $this->assertDatabaseCount('quizzes', 0);
        $this->getJson('/api/daily-quizzes/today')->assertJsonPath('data.automatic', null);
        Log::shouldHaveReceived('warning')->once();
    }

    private function quiz(User $owner): Quiz
    {
        $quiz = $owner->quizzes()->create(['title' => 'Квиз автора']);
        for ($position = 0; $position < 10; $position++) {
            $question = $quiz->questions()->create([
                'text' => 'Угадайте песню',
                'audio_path' => 'quiz-audio/'.Str::uuid().'.wav',
                'audio_duration_ms' => 30000,
                'position' => $position,
            ]);
            $question->options()->createMany([
                ['text' => 'Верно', 'is_correct' => true, 'position' => 0],
                ['text' => 'Неверно', 'is_correct' => false, 'position' => 1],
            ]);
        }

        return $quiz;
    }

    private function putAudio(Quiz $quiz): void
    {
        foreach ($quiz->questions()->pluck('audio_path') as $path) {
            Storage::disk('s3')->put($path, 'audio data');
        }
    }

    private function schedule(Quiz $quiz): PendingCommand
    {
        return $this->artisan('daily-quizzes:submissions', [
            'action' => 'schedule',
            'id' => $quiz->dailySubmission()->sole()->id,
            'date' => '2027-01-03',
        ]);
    }
}
