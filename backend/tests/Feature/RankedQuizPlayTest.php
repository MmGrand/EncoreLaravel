<?php

namespace Tests\Feature;

use App\Models\Quiz;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class RankedQuizPlayTest extends TestCase
{
    use RefreshDatabase;

    private function quiz(User $owner, int $count = 2): Quiz
    {
        $quiz = $owner->quizzes()->create(['title' => 'Музыка']);
        $quiz->is_published = true;
        $quiz->save();
        for ($i = 0; $i < $count; $i++) {
            $question = $quiz->questions()->create([
                'text' => "Вопрос $i",
                'audio_path' => "quiz-audio/$i.wav",
                'audio_duration_ms' => 30000,
                'position' => $i,
            ]);
            $question->options()->createMany([
                ['text' => 'Верно', 'is_correct' => true, 'position' => 0],
                ['text' => 'Неверно', 'is_correct' => false, 'position' => 1],
            ]);
        }

        return $quiz->load('questions.options');
    }

    public function test_ranked_play_records_server_time_and_timeout_and_can_resume(): void
    {
        $owner = User::factory()->create();
        $player = User::factory()->create();
        $quiz = $this->quiz($owner);
        $first = $quiz->questions[0];
        $second = $quiz->questions[1];
        $this->travelTo(now()->startOfSecond());
        $this->actingAs($player);

        $this->getJson("/api/quizzes/$quiz->id/play")->assertOk()
            ->assertJsonPath('data.ranked', true)->assertJsonCount(0, 'data.questions');
        $this->postJson("/api/quizzes/$quiz->id/questions/$first->id/answer", ['option_id' => null])->assertForbidden();
        $this->postJson("/api/quizzes/$quiz->id/ranked-play/questions")->assertOk()
            ->assertJsonPath('status', 'question')->assertJsonPath('question.id', $first->id);
        $this->getJson("/api/quizzes/$quiz->id/ranked-play")->assertJsonPath('question.id', $first->id);
        $this->postJson("/api/quizzes/$quiz->id/ranked-play/questions/$second->id/answer", ['option_id' => $second->options[0]->id])->assertStatus(409);

        $this->travel(3)->seconds();
        $this->postJson("/api/quizzes/$quiz->id/ranked-play/questions/$first->id/answer", ['option_id' => $first->options[0]->id])
            ->assertOk()->assertJsonPath('status', 'answered')->assertJsonPath('answer.duration_ms', 3000)
            ->assertJsonCount(1, 'history')->assertJsonPath('history.0.question.id', $first->id)
            ->assertJsonPath('history.0.answer.correct_option_id', $first->options[0]->id)
            ->assertJsonMissingPath('history.0.question.audio_path');
        $this->postJson("/api/quizzes/$quiz->id/ranked-play/questions/$first->id/answer", ['option_id' => $first->options[0]->id])
            ->assertOk()->assertJsonPath('status', 'answered');
        $this->postJson("/api/quizzes/$quiz->id/ranked-play/questions/$first->id/answer", ['option_id' => $first->options[1]->id])
            ->assertStatus(409);
        $this->postJson("/api/quizzes/$quiz->id/ranked-play/questions")->assertJsonPath('question.id', $second->id);
        $this->getJson("/api/quizzes/$quiz->id/ranked-play")->assertOk()
            ->assertJsonCount(1, 'history')->assertJsonPath('history.0.answer.duration_ms', 3000)
            ->assertJsonMissingPath('question.correct_option_id');
        $this->travel(31)->seconds();
        $this->getJson("/api/quizzes/$quiz->id/ranked-play")->assertOk()
            ->assertJsonPath('status', 'completed')->assertJsonPath('result.score', 1)
            ->assertJsonPath('result.duration_ms', 33000)
            ->assertJsonPath('result.details.1.chosen_option_id', null)
            ->assertJsonPath('result.questions.0.text', 'Вопрос 0');
        $this->assertDatabaseHas('quiz_attempts', ['quiz_id' => $quiz->id, 'user_id' => $player->id, 'score' => 1, 'duration_ms' => 33000]);
        $this->getJson("/api/quizzes/$quiz->id/play")->assertJsonPath('data.ranked', true)->assertJsonCount(0, 'data.questions');
        $this->getJson("/api/quizzes/$quiz->id/ranked-play")->assertJsonPath('status', 'completed')
            ->assertJsonPath('result.average_duration_ms', 3000)->assertJsonCount(2, 'result.details');
        $this->getJson('/api/catalog/quizzes')->assertJsonPath('data.0.has_result', true);
        $this->postJson('/api/audio/playback-url', ['object_key' => $first->audio_path])->assertNotFound();
    }

    public function test_ranked_text_play_reveals_song_titles_at_completion_and_locks_answer_data(): void
    {
        $owner = User::factory()->create();
        $player = User::factory()->create();
        $quiz = $this->quiz($owner);
        $quiz->update(['answer_mode' => 'text']);
        foreach ($quiz->questions as $question) {
            $question->options()->delete();
            $question->update(['text_answer' => [
                'artist' => 'Гражданская оборона', 'song_title' => "Песня {$question->position}",
                'alternatives' => ['ГрОб'], 'excluded' => [],
            ]]);
        }
        [$first, $second] = $quiz->questions->modelKeys();
        $url = "/api/quizzes/$quiz->id/ranked-play";
        $this->freezeTime();

        $this->actingAs($player)->getJson($url)->assertOk()
            ->assertJsonPath('question.answer_mode', 'text')->assertJsonMissingPath('question.text_answer');
        $this->postJson("$url/questions")->assertOk()->assertJsonMissingPath('question.text_answer');
        $this->travel(2)->seconds();
        $this->postJson("$url/questions/$first/answer", ['answer_text' => 'гроб'])->assertOk()
            ->assertJsonPath('answer.is_correct', true)->assertJsonPath('answer.correct_artist', 'Гражданская оборона')
            ->assertJsonMissingPath('answer.song_title')->assertJsonMissingPath('next_question.text_answer')
            ->assertJsonMissingPath('history.0.answer.song_title')->assertJsonMissingPath('history.0.question.text_answer');
        $this->postJson("$url/questions/$first/answer", ['answer_text' => 'гроб'])->assertOk()->assertJsonPath('status', 'answered');
        $this->postJson("$url/questions/$first/answer", ['answer_text' => 'Гражданская оборона'])->assertConflict();
        $this->getJson($url)->assertOk()->assertJsonPath('answer.answer_text', 'гроб')->assertJsonMissingPath('answer.song_title');
        $this->postJson("$url/questions")->assertOk()->assertJsonPath('question.id', $second);
        $this->travel(31)->seconds();
        $this->getJson($url)->assertOk()->assertJsonPath('status', 'completed')
            ->assertJsonPath('result.score', 1)->assertJsonPath('result.duration_ms', 32000)
            ->assertJsonPath('result.details.0.song_title', 'Песня 0')
            ->assertJsonPath('result.details.1.answer_text', null)->assertJsonPath('result.details.1.song_title', 'Песня 1');
        $this->assertDatabaseHas('quiz_attempts', ['quiz_id' => $quiz->id, 'user_id' => $player->id, 'score' => 1]);

        $quizUrl = "/api/quizzes/$quiz->id";
        $payload = $this->actingAs($owner)->getJson($quizUrl)->json('data');
        $payload['title'] = 'Новое название';
        $this->putJson($quizUrl, $payload)->assertOk()->assertJsonPath('data.title', 'Новое название');
        $payload['questions'][0]['text_answer']['song_title'] = 'Другая песня';
        $this->putJson($quizUrl, $payload)->assertUnprocessable()->assertJsonValidationErrors('questions');
        $payload['answer_mode'] = 'choice';
        foreach ($payload['questions'] as &$question) {
            unset($question['text_answer']);
            $question['options'] = [['text' => 'Да', 'is_correct' => true], ['text' => 'Нет', 'is_correct' => false]];
        }
        unset($question);
        $this->putJson($quizUrl, $payload)->assertUnprocessable()->assertJsonValidationErrors('answer_mode');
    }

    #[TestWith(['choice'])]
    #[TestWith(['text'])]
    public function test_ranked_skip_returns_the_correct_answer_and_charges_the_full_time(string $mode): void
    {
        $quiz = $this->quiz(User::factory()->create(), 1);
        $first = $quiz->questions->sole();
        $quiz->update(['answer_mode' => $mode]);
        if ($mode === 'text') {
            $first->update(['text_answer' => ['artist' => 'Eurythmics', 'song_title' => 'Sweet Dreams']]);
        }

        $this->freezeTime();
        $url = "/api/quizzes/$quiz->id/ranked-play/questions";
        $this->actingAs(User::factory()->create())->postJson($url)->assertOk();
        $this->travel(2)->seconds();
        $field = $mode === 'text' ? 'answer_text' : 'option_id';
        $answerUrl = "$url/$first->id/answer";
        $this->postJson($answerUrl, [$field => null])->assertOk()
            ->assertJsonPath('result.score', 0)
            ->assertJsonPath('result.details.0.skipped', true)
            ->assertJsonPath('result.duration_ms', 30000);
        $this->postJson($answerUrl, [$field => null])->assertOk()->assertJsonPath('status', 'completed');
        $this->postJson($answerUrl, [$field => $mode === 'text' ? 'Eurythmics' : $first->options[0]->id])->assertConflict();
    }

    public function test_ranked_result_counts_a_short_artist_name_entered_without_a_hyphen(): void
    {
        $quiz = $this->quiz(User::factory()->create(), 1);
        $question = $quiz->questions->sole();
        $quiz->update(['answer_mode' => 'text']);
        $question->update(['text_answer' => ['artist' => 'a-ha', 'song_title' => 'Take On Me']]);
        $url = "/api/quizzes/$quiz->id/ranked-play/questions";

        $this->actingAs(User::factory()->create())->postJson($url)->assertOk();
        $this->postJson("$url/$question->id/answer", ['answer_text' => 'aha'])->assertOk()
            ->assertJsonPath('result.score', 1)
            ->assertJsonPath('result.details.0.answer_text', 'aha')
            ->assertJsonPath('result.details.0.correct_artist', 'a-ha');
    }

    public function test_questions_are_visible_before_their_server_timer_starts(): void
    {
        $owner = User::factory()->create();
        $player = User::factory()->create();
        $quiz = $this->quiz($owner);
        $first = $quiz->questions[0];
        $second = $quiz->questions[1];
        $this->freezeTime();

        $this->actingAs($player)->getJson("/api/quizzes/$quiz->id/ranked-play")
            ->assertOk()->assertJsonPath('status', 'ready')
            ->assertJsonPath('question.id', $first->id)->assertJsonMissingPath('question.options.0.is_correct');
        $this->assertDatabaseCount('quiz_play_sessions', 0);
        $this->travel(30)->seconds();
        $this->postJson("/api/quizzes/$quiz->id/ranked-play/questions")->assertOk()
            ->assertJsonPath('remaining_ms', 30000);
        $this->travel(2)->seconds();
        $this->postJson("/api/quizzes/$quiz->id/ranked-play/questions/$first->id/answer", [
            'option_id' => $first->options[0]->id,
        ])->assertOk()->assertJsonPath('answer.duration_ms', 2000)
            ->assertJsonPath('next_question.id', $second->id)
            ->assertJsonMissingPath('next_question.options.0.is_correct');
        $this->travel(30)->seconds();
        $this->postJson("/api/quizzes/$quiz->id/ranked-play/questions")->assertOk()
            ->assertJsonPath('question.id', $second->id)->assertJsonPath('remaining_ms', 30000);
    }

    public function test_ranking_access_and_owner_exclusion(): void
    {
        $owner = User::factory()->create();
        $player = User::factory()->create();
        $quiz = $this->quiz($owner, 1);
        $quiz->is_published = false;
        $quiz->save();
        $this->getJson("/api/quizzes/$quiz->id/leaderboard")->assertUnauthorized();
        $this->actingAs($player)->getJson("/api/quizzes/$quiz->id/leaderboard")->assertNotFound();
        $this->actingAs($owner)->postJson("/api/quizzes/$quiz->id/ranked-play/questions")->assertForbidden();
        $this->assertDatabaseCount('quiz_play_sessions', 0);
    }

    public function test_rankings_share_places_across_pages(): void
    {
        $owner = User::factory()->create();
        $quiz = $this->quiz($owner, 1);
        for ($i = 0; $i < 21; $i++) {
            $player = User::factory()->create();
            $quiz->attempts()->create([
                'user_id' => $player->id, 'score' => 1, 'total' => 1,
                'duration_ms' => 1000, 'created_at' => now(),
            ]);
        }
        $player = User::factory()->create();
        $quiz->attempts()->create([
            'user_id' => $player->id, 'score' => 1, 'total' => 1,
            'duration_ms' => 2000, 'created_at' => now(),
        ]);
        $this->actingAs($owner)->getJson("/api/quizzes/$quiz->id/leaderboard?page=2")
            ->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.place', 1)->assertJsonPath('data.1.place', 22);
    }

    public function test_rankings_use_rounded_average_time_after_score(): void
    {
        $owner = User::factory()->create();
        $quiz = $this->quiz($owner);
        foreach ([[2, 2, 10400, []], [2, 4, 20999, [5200, 5299]], [2, 2, 10500, []], [2, 4, 30000, []], [1, 2, 1000, [500]], [0, 2, 30000, []]] as [$score, $total, $duration, $correctTimes]) {
            $quiz->attempts()->create([
                'user_id' => User::factory()->create()->id, 'score' => $score, 'total' => $total,
                'duration_ms' => $duration, 'created_at' => now(),
                'result_snapshot' => ['details' => array_map(fn (int $time) => ['is_correct' => true, 'duration_ms' => $time], $correctTimes)],
            ]);
        }

        $this->actingAs($owner)->getJson("/api/quizzes/$quiz->id/leaderboard")->assertOk()
            ->assertJsonPath('data.0.place', 1)->assertJsonPath('data.0.average_duration_ms', 5200)
            ->assertJsonPath('data.1.place', 1)->assertJsonPath('data.1.average_duration_ms', 5200)
            ->assertJsonPath('data.2.place', 3)->assertJsonPath('data.2.average_duration_ms', 5300)
            ->assertJsonPath('data.3.place', 4)->assertJsonPath('data.3.average_duration_ms', null)
            ->assertJsonPath('data.4.place', 5)->assertJsonPath('data.4.average_duration_ms', 500)
            ->assertJsonPath('data.5.place', 6)->assertJsonPath('data.5.average_duration_ms', null);
    }

    public function test_first_start_locks_questions_but_allows_title_changes(): void
    {
        $owner = User::factory()->create();
        $player = User::factory()->create();
        $quiz = $this->quiz($owner, 1);
        $payload = $this->actingAs($owner)->getJson("/api/quizzes/$quiz->id")->json('data');
        $this->actingAs($player)->postJson("/api/quizzes/$quiz->id/ranked-play/questions")->assertOk();

        $payload['title'] = 'Новое название';
        $payload['questions'][0]['text'] = 'Изменённый вопрос';
        $this->actingAs($owner)->putJson("/api/quizzes/$quiz->id", $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('questions');
        $this->assertDatabaseHas('quizzes', ['id' => $quiz->id, 'title' => 'Музыка']);
        $payload['questions'][0]['text'] = 'Вопрос 0';
        $this->putJson("/api/quizzes/$quiz->id", $payload)->assertOk()
            ->assertJsonPath('data.title', 'Новое название')->assertJsonPath('data.questions_locked', true);
    }

    public function test_other_player_cannot_access_an_active_attempt_or_future_audio(): void
    {
        $owner = User::factory()->create();
        $player = User::factory()->create();
        $other = User::factory()->create();
        $quiz = $this->quiz($owner);
        $question = $quiz->questions[0];
        $this->actingAs($player)->postJson("/api/quizzes/$quiz->id/ranked-play/questions")->assertOk();
        $this->postJson('/api/audio/playback-url', ['object_key' => $quiz->questions[1]->audio_path])->assertNotFound();

        $this->actingAs($other)->postJson("/api/quizzes/$quiz->id/ranked-play/questions/$question->id/answer", [
            'option_id' => $question->options[0]->id,
        ])->assertNotFound();
        $this->postJson('/api/audio/playback-url', ['object_key' => $question->audio_path])->assertNotFound();
        $this->assertDatabaseCount('quiz_attempts', 0);
        $this->travel(31)->seconds();
        $this->actingAs($player)->postJson('/api/audio/playback-url', ['object_key' => $question->audio_path])->assertNotFound();
    }

    #[TestWith([1, 2])]
    #[TestWith([5, 9])]
    public function test_audio_is_available_only_for_the_current_ranked_question(int $secondPosition, int $thirdPosition): void
    {
        $owner = User::factory()->create();
        $player = User::factory()->create();
        $quiz = $this->quiz($owner, 3);
        $first = $quiz->questions[0];
        $second = $quiz->questions[1];
        $third = $quiz->questions[2];
        $second->update(['position' => $secondPosition]);
        $third->update(['position' => $thirdPosition]);
        $this->freezeTime();

        $disk = \Mockery::mock();
        $disk->shouldReceive('temporaryUrl')->twice()->andReturn('https://example.test/audio');
        Storage::shouldReceive('disk')->twice()->with('s3_upload')->andReturn($disk);

        $this->actingAs($player)->postJson("/api/quizzes/$quiz->id/ranked-play/questions")->assertOk()
            ->assertJsonPath('question.id', $first->id);
        $this->postJson('/api/audio/playback-url', ['object_key' => $first->audio_path])->assertOk();
        $this->postJson('/api/audio/playback-url', ['object_key' => $second->audio_path])->assertNotFound();
        $this->postJson("/api/quizzes/$quiz->id/ranked-play/questions/$first->id/answer", [
            'option_id' => $first->options[0]->id,
        ])->assertOk();
        $this->postJson("/api/quizzes/$quiz->id/ranked-play/questions")->assertOk()
            ->assertJsonPath('question.id', $second->id);
        $this->postJson('/api/audio/playback-url', ['object_key' => $second->audio_path])->assertOk()
            ->assertJsonPath('playback_url', 'https://example.test/audio');
        $this->postJson('/api/audio/playback-url', ['object_key' => $first->audio_path])->assertNotFound();
        $this->postJson('/api/audio/playback-url', ['object_key' => $third->audio_path])->assertNotFound();
    }

    public function test_average_time_excludes_incorrect_answers(): void
    {
        $owner = User::factory()->create();
        $player = User::factory()->create();
        $quiz = $this->quiz($owner);
        $first = $quiz->questions[0];
        $second = $quiz->questions[1];
        $this->travelTo(now()->startOfSecond());
        $this->actingAs($player)->postJson("/api/quizzes/$quiz->id/ranked-play/questions")->assertOk();
        $this->travel(2)->seconds();
        $this->postJson("/api/quizzes/$quiz->id/ranked-play/questions/$first->id/answer", [
            'option_id' => $first->options[1]->id,
        ])->assertOk()->assertJsonPath('answer.duration_ms', 2000);
        $this->postJson("/api/quizzes/$quiz->id/ranked-play/questions")->assertOk();
        $this->travel(5)->seconds();
        $this->postJson("/api/quizzes/$quiz->id/ranked-play/questions/$second->id/answer", [
            'option_id' => $second->options[0]->id,
        ])->assertOk()->assertJsonPath('result.score', 1)->assertJsonPath('result.duration_ms', 7000)
            ->assertJsonPath('result.average_duration_ms', 5000);
        $this->getJson("/api/quizzes/$quiz->id/leaderboard")->assertJsonPath('data.0.average_duration_ms', 5000);
    }

    public function test_existing_result_without_time_prevents_another_ranked_attempt(): void
    {
        $owner = User::factory()->create();
        $player = User::factory()->create();
        $quiz = $this->quiz($owner, 1);
        $question = $quiz->questions[0];
        $quiz->attempts()->create([
            'user_id' => $player->id, 'score' => 1, 'total' => 1, 'created_at' => now(),
        ]);
        $this->actingAs($player)->getJson("/api/quizzes/$quiz->id/play")->assertJsonPath('data.ranked', true)->assertJsonCount(0, 'data.questions');
        $this->getJson("/api/quizzes/$quiz->id/ranked-play")->assertOk()->assertJsonPath('status', 'completed')
            ->assertJsonPath('result.score', 1)->assertJsonPath('result.average_duration_ms', null)->assertJsonCount(0, 'result.details');
        $this->postJson("/api/quizzes/$quiz->id/ranked-play/questions")->assertConflict();
        $this->postJson("/api/quizzes/$quiz->id/questions/$question->id/answer", [
            'option_id' => $question->options[0]->id,
        ])->assertForbidden();
        $this->getJson("/api/quizzes/$quiz->id/leaderboard")->assertOk()->assertJsonCount(0, 'data');
        $this->assertDatabaseCount('quiz_attempts', 1);
    }

    public function test_database_rejects_a_second_result_for_the_same_quiz_and_player(): void
    {
        $owner = User::factory()->create();
        $player = User::factory()->create();
        $quiz = $this->quiz($owner, 1);
        $quiz->attempts()->create([
            'user_id' => $player->id, 'score' => 1, 'total' => 1,
            'duration_ms' => 1000, 'created_at' => now(),
        ]);

        $this->expectException(QueryException::class);
        $quiz->attempts()->create([
            'user_id' => $player->id, 'score' => 1, 'total' => 1, 'created_at' => now(),
        ]);
    }
}
