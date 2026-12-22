<?php

namespace Tests\Feature;

use App\Models\DailyQuizRelease;
use App\Models\Quiz;
use App\Models\User;
use App\Services\DailyQuizGenerator;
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
        config(['daily-quizzes.admin_id' => null]);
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
        $this->putJson("/api/quizzes/$id/schedule", $date)->assertUnprocessable()
            ->assertJsonPath('message', 'Для публикации нужно ровно 7 вопросов.');
        $quiz->questions()->where('position', '>=', 7)->delete();
        $this->putJson("/api/quizzes/$id/schedule", $date)->assertNoContent();
        $this->putJson("/api/quizzes/$id/schedule", $date)->assertNoContent();
        $this->getJson("/api/quizzes/$id/play")->assertNotFound();
        $this->travel(1)->second();
        $this->getJson('/api/daily-quizzes/today')->assertJsonPath('data.community.quiz_id', $id);
        $this->getJson("/api/quizzes/$id/play")->assertOk();
        $quiz->attempts()->create(['user_id' => $other->id, 'score' => 1, 'total' => 7, 'duration_ms' => 185000, 'created_at' => now()]);
        $this->getJson('/api/daily-quizzes/today')->assertJsonPath('data.community.has_result', false);
        $this->actingAs($other)->getJson('/api/daily-quizzes/today')->assertJsonPath('data.community.has_result', true);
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

    public function test_daily_draft_question_limit_is_seven(): void
    {
        $author = User::factory()->create();
        config(['daily-quizzes.admin_id' => $author->id, 'services.deezer.enabled' => true]);
        $date = DailyQuizRelease::today()->addDay()->toDateString();
        $id = $this->actingAs($author)->postJson('/api/daily-quizzes/reservations', ['date' => $date])->assertOk()->json('quiz_id');
        $questions = array_map(fn ($trackId) => [
            'text' => 'Угадайте исполнителя',
            'deezer_track' => ['id' => $trackId, 'artist' => "Исполнитель $trackId", 'title' => "Песня $trackId"],
            'options' => [['text' => 'Верно', 'is_correct' => true], ['text' => 'Неверно', 'is_correct' => false]],
        ], range(1, 8));

        $this->putJson("/api/quizzes/$id", ['title' => 'Квиз дня', 'questions' => $questions])
            ->assertUnprocessable()->assertJsonValidationErrors('questions');
        $this->assertSame(0, Quiz::findOrFail($id)->questions()->count());

        $this->putJson("/api/quizzes/$id", ['title' => 'Квиз дня', 'questions' => array_slice($questions, 0, 7)])
            ->assertOk()->assertJsonCount(7, 'data.questions');
        $this->assertSame(7, Quiz::findOrFail($id)->questions()->count());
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
            'api.deezer.com/genre' => Http::response(['data' => [['id' => 132, 'name' => 'Pop'], ['id' => 95, 'name' => 'Barn']]]),
            'api.deezer.com/chart/132/tracks*' => Http::response(['data' => array_map(fn ($id) => ['id' => $id], range(1, 29))]),
            'api.deezer.com/track/*' => function (Request $request) {
                $id = (int) Str::afterLast($request->url(), '/');

                return Http::response([
                    'id' => $id, 'title' => $id === 4 ? ['invalid'] : 'Песня '.($id === 10 ? 3 : $id),
                    'artist' => ['name' => 'Исполнитель '.(match ($id) {
                        6 => 5, 10 => 3, default => $id
                    })],
                    'preview' => $id === 1 ? '' : "https://preview.dzcdn.net/$id.mp3",
                    'contributors' => $id === 3 ? [['name' => 'Соисполнитель', 'role' => 'Main']] : [],
                ]);
            },
            'preview.dzcdn.net/2.mp3' => Http::response('', 404),
            'preview.dzcdn.net/*' => Http::response(),
        ]);

        $this->artisan('daily-quizzes:generate')->assertSuccessful();
        $this->assertDatabaseCount('daily_quiz_releases', 3);
        $this->getJson('/api/daily-quizzes/today')->assertJsonPath('data.automatic.title', 'Поп');
        $quiz = DailyQuizRelease::query()->where('date', '2027-01-03')->sole()->quiz;
        $this->assertSame('text', $quiz->answer_mode);
        $this->assertCount(7, $quiz->questions->pluck('deezer_track.artist')->unique());
        $this->assertSame([3, 5, 7, 8, 9, 11, 12], $quiz->questions->pluck('deezer_track.id')->all());
        $this->assertSame(['Исполнитель 3', 'Соисполнитель'], $quiz->questions->first()->deezer_track['artists']);
        $requests = Http::recorded()->count();
        $this->artisan('daily-quizzes:generate')->assertSuccessful();
        Http::assertSentCount($requests);
        $this->assertDatabaseCount('quizzes', 3);

        $futureRelease = DailyQuizRelease::query()->where('date', '2027-01-04')->sole();
        $future = $futureRelease->quiz;
        $this->assertSame([6, 13, 14, 15, 16, 17, 18], $future->questions->pluck('deezer_track.id')->all());
        $future->questions()->where('position', '>=', 5)->delete();
        $this->artisan('daily-quizzes:generate')->assertSuccessful();
        $this->assertSame(7, $future->questions()->count());
        $futureRelease->update(['theme_key' => null]);
        $future->update(['title' => 'Выпуск из старой заготовки']);
        $nicheRelease = DailyQuizRelease::query()->where('date', '2027-01-05')->sole();
        $nicheRelease->update(['theme_key' => 'genre:95']);
        $quiz->questions()->where('position', '>=', 3)->delete();
        $this->artisan('daily-quizzes:generate')->assertSuccessful();
        $this->assertTrue($future->refresh()->is_published);
        $this->assertSame('Поп', $future->title);
        $this->assertSame('genre:132', $nicheRelease->refresh()->theme_key);
        $this->assertSame(3, $quiz->questions()->count());
        $this->assertDatabaseCount('quizzes', 3);
    }

    public function test_generator_searches_for_holiday_tracks_by_release_date_and_falls_back_when_they_run_out(): void
    {
        $owner = User::factory()->create();
        $this->travelTo(Carbon::parse('2026-12-29T21:00:00Z'));
        config(['services.deezer.enabled' => true]);
        $songs = [
            1 => ['Новый год', 90],
            2 => ['С Новым Годом! Новый год', 82],
            3 => ['Ещё один новый год', 65],
            4 => ['Año Nuevo', 99],
            5 => ['Feliz Año Nuevo', 87],
            6 => ['New Year', 85],
            7 => ['Песня без праздничной темы', 100],
            13 => ['New Year’s Day', 60],
            14 => ['Feliz Año Nuevo otra vez', 55],
        ];

        Http::preventStrayRequests();
        Http::fake([
            'api.deezer.com/search*' => function (Request $request) use ($songs) {
                parse_str(parse_url($request->url(), PHP_URL_QUERY) ?? '', $query);
                if ($query['q'] === 'nouvel an') {
                    return Http::response(null, 503);
                }

                $ids = match ($query['q']) {
                    'новый год' => [3, 1, 7, 2],
                    'año nuevo' => [5, 4, 14],
                    'new year' => [6, 13],
                    default => [],
                };

                return Http::response(['data' => array_map(fn ($id) => [
                    'id' => $id, 'title' => $songs[$id][0], 'rank' => $songs[$id][1],
                ], $ids)]);
            },
            'api.deezer.com/genre' => Http::response(['data' => []]),
            'api.deezer.com/chart/0/tracks*' => Http::response(['data' => array_map(fn ($id) => ['id' => $id], [1, 8, 9, 10, 11, 12, 15, 16])]),
            'api.deezer.com/track/*' => function (Request $request) use ($songs) {
                $id = (int) Str::afterLast($request->url(), '/');

                return Http::response([
                    'id' => $id, 'title' => $songs[$id][0] ?? "Песня $id", 'artist' => ['name' => "Исполнитель $id"],
                    'preview' => "https://preview.dzcdn.net/$id.mp3",
                ]);
            },
            'preview.dzcdn.net/*' => Http::response(),
        ]);

        $generator = app(DailyQuizGenerator::class);
        $generator->generate('2026-12-31', $owner);
        $holiday = DailyQuizRelease::query()->where('date', '2026-12-31')->sole()->quiz;
        $this->assertSame('Новогодние песни', $holiday->title);
        $this->assertSame([4, 1, 5, 6, 2, 3, 13], $holiday->questions->pluck('deezer_track.id')->all());

        $generator->generate('2027-01-01', $owner);
        $fallback = DailyQuizRelease::query()->where('date', '2027-01-01')->sole()->quiz;
        $this->assertSame('Популярное сейчас', $fallback->title);
        $this->assertSame([8, 9, 10, 11, 12, 15, 16], $fallback->questions->pluck('deezer_track.id')->all());
        $this->assertDatabaseCount('quizzes', 2);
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
