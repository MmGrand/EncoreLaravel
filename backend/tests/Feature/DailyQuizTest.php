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
use Illuminate\Support\Str;
use Tests\TestCase;

class DailyQuizTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_hold_a_date_and_schedule_a_complete_quiz(): void
    {
        $this->travelTo(Carbon::parse('2027-01-02T20:59:59Z'));
        $author = User::factory()->create();
        $this->actingAs($author);
        $url = '/api/daily-quizzes/reservations';
        $date = ['date' => '2027-01-03'];
        $this->postJson($url, $date)->assertForbidden();
        config(['daily-quizzes.admin_id' => $author->id]);
        $id = $this->postJson($url, $date)->assertOk()->json('quiz_id');
        $this->postJson($url, $date)->assertJsonPath('quiz_id', $id);
        $this->getJson('/api/daily-quizzes/calendar')->assertJsonCount(30, 'days')->assertJsonPath('days.0.status', 'mine');
        $this->putJson("/api/quizzes/$id/schedule", $date)->assertUnprocessable();
        $other = User::factory()->create();
        config(['daily-quizzes.admin_id' => $other->id]);
        $this->actingAs($other)->postJson($url, $date)->assertConflict();
        $this->deleteJson("/api/quizzes/$id/reservation", $date)->assertNotFound();
        config(['daily-quizzes.admin_id' => $author->id]);
        $this->actingAs($author);
        $quiz = Quiz::findOrFail($id);
        $this->addQuestions($quiz);
        $this->putJson("/api/quizzes/$id/schedule", $date)->assertNoContent();
        $this->putJson("/api/quizzes/$id/schedule", $date)->assertNoContent();
        $this->getJson("/api/quizzes/$id/play")->assertNotFound();
        $this->travel(1)->second();
        $this->getJson('/api/daily-quizzes/today')->assertJsonPath('data.community.quiz_id', $id);
        $this->getJson("/api/quizzes/$id/play")->assertOk();
    }

    public function test_only_completed_foreign_community_quizzes_unlock_the_calendar(): void
    {
        $player = User::factory()->create();
        $author = User::factory()->create();
        $this->actingAs($player);
        foreach (range(0, 8) as $index) {
            $owner = $index === 0 ? $player : $author;
            $quiz = $owner->quizzes()->create(['title' => 'Выпуск']);
            $quiz->dailyRelease()->create([
                'date' => DailyQuizRelease::today()->subDays($index + 1),
                'slot' => $index === 1 ? DailyQuizRelease::AUTOMATIC : DailyQuizRelease::COMMUNITY,
            ]);
            $quiz->attempts()->create(['user_id' => $player->id, 'score' => 0, 'total' => 10, 'duration_ms' => 3000, 'created_at' => now()]);
            if ($index === 7) {
                $this->getJson('/api/daily-quizzes/calendar')->assertJsonPath('completed', 6)->assertJsonPath('eligible', false);
            }
        }
        $this->getJson('/api/daily-quizzes/calendar')->assertJsonPath('completed', 7)->assertJsonPath('eligible', true);
    }

    public function test_expired_reservation_preserves_the_draft_and_can_be_reclaimed(): void
    {
        $author = User::factory()->create();
        config(['daily-quizzes.admin_id' => $author->id]);
        $date = DailyQuizRelease::today()->addDays(3)->toDateString();
        $id = $this->actingAs($author)->postJson('/api/daily-quizzes/reservations', ['date' => $date])->json('quiz_id');
        $this->travel(25)->hours();
        $this->putJson("/api/quizzes/$id/schedule", ['date' => $date])->assertConflict();
        $other = User::factory()->create();
        config(['daily-quizzes.admin_id' => $other->id]);
        $this->actingAs($other)->postJson('/api/daily-quizzes/reservations', ['date' => $date])->assertOk();
        $this->assertDatabaseHas('quizzes', ['id' => $id, 'reserved_date' => null]);
    }

    public function test_generator_uses_playable_distinct_artists_and_is_repeatable(): void
    {
        $owner = User::factory()->create();
        $this->travelTo(Carbon::parse('2027-01-02T21:00:00Z'));
        config([
            'services.deezer.enabled' => true,
            'daily-quizzes.owner_id' => $owner->id,
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'api.deezer.com/genre' => Http::response(['data' => [['id' => 1, 'name' => 'Тема дня'], ['id' => 2, 'name' => 'Пустой жанр']]]),
            'api.deezer.com/chart/2/tracks*' => Http::response(['data' => []]),
            'api.deezer.com/chart/1/tracks*' => Http::response(['data' => array_map(fn ($id) => ['id' => $id], range(1, 14))]),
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
        ]);
        Http::preventStrayRequests();
        Http::fake(['api.deezer.com/genre' => Http::response(null, 429)]);
        Log::spy();
        $this->artisan('daily-quizzes:generate')->assertFailed();
        $this->assertDatabaseCount('quizzes', 0);
        $this->getJson('/api/daily-quizzes/today')->assertJsonPath('data.automatic', null);
        Log::shouldHaveReceived('warning')->once();
    }

    private function addQuestions(Quiz $quiz): void
    {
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

    }
}
