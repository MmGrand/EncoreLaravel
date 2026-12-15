<?php

namespace Tests\Feature;

use App\Models\Question;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class GuestQuizPlayTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_selects_publication_mode_once_and_can_republish(): void
    {
        $quiz = $this->quiz();
        $url = "/api/quizzes/{$quiz->id}/publication";

        $this->actingAs(User::factory()->create())->putJson($url, ['published' => true, 'publication_mode' => 'guest'])
            ->assertNotFound();
        $this->actingAs($quiz->user)->putJson($url, ['published' => true, 'publication_mode' => 'other'])
            ->assertUnprocessable()->assertJsonValidationErrors('publication_mode');
        $this->putJson($url, ['published' => true])->assertUnprocessable();
        for ($i = 0; $i < 9; $i++) {
            $this->question($quiz);
        }
        $this->putJson($url, ['published' => true])->assertUnprocessable();
        $this->question($quiz);
        $extra = $this->question($quiz);
        $this->putJson($url, ['published' => true])->assertUnprocessable();
        $extra->delete();
        $this->putJson($url, ['published' => true, 'publication_mode' => 'ranked'])->assertUnprocessable();
        $this->putJson($url, ['published' => true, 'publication_mode' => 'guest'])
            ->assertOk()->assertJsonPath('data.publication_mode', 'guest');
        $this->putJson($url, ['published' => false])->assertOk()->assertJsonPath('data.is_published', false);
        $this->putJson($url, ['published' => true, 'publication_mode' => 'ranked'])->assertConflict();
        $this->assertDatabaseHas('quizzes', ['id' => $quiz->id, 'is_published' => false, 'publication_mode' => 'guest']);
        $this->putJson($url, ['published' => true])->assertOk()->assertJsonPath('data.publication_mode', 'guest');

        $ranked = $this->quiz('ranked');
        $ranked->forceFill(['legacy_publication' => true])->save();
        $this->actingAs($ranked->user)->putJson("/api/quizzes/{$ranked->id}/publication", ['published' => true])
            ->assertOk()->assertJsonPath('data.publication_mode', 'ranked');
        $this->putJson("/api/quizzes/{$ranked->id}/publication", ['published' => true, 'publication_mode' => 'guest'])
            ->assertConflict();
    }

    public function test_guest_plays_choice_quiz_and_receives_transient_result(): void
    {
        $quiz = $this->quiz('guest');
        $question = $this->question($quiz);
        $option = $question->options()->create(['text' => 'Artist', 'position' => 0, 'is_correct' => true]);
        $url = "/api/quizzes/{$quiz->id}/guest-play";
        $this->freezeTime();
        $disk = Mockery::mock();
        $disk->shouldReceive('temporaryUrl')->once()
            ->with($question->audio_path, Mockery::on(fn ($expiresAt) => $expiresAt->equalTo(now()->addMinute())))
            ->andReturn('https://storage.example/signed');
        Storage::shouldReceive('disk')->once()->with('s3_upload')->andReturn($disk);

        $this->getJson($url)->assertOk()
            ->assertJsonPath('data.ranked', false)
            ->assertJsonPath('data.questions.0.options.0.id', $option->id)
            ->assertJsonMissingPath('data.questions.0.options.0.is_correct')
            ->assertJsonMissingPath('data.questions.0.audio_path');
        $this->getJson("$url/questions/{$question->id}/audio")->assertOk()
            ->assertJsonPath('playback_url', 'https://storage.example/signed');
        $this->postJson("$url/questions/{$question->id}/answer", ['option_id' => $option->id])
            ->assertOk()->assertExactJson(['correct_option_id' => $option->id]);
        $this->postJson("$url/result", ['answers' => [['question_id' => $question->id, 'option_id' => $option->id]]])
            ->assertOk()->assertJsonPath('score', 1)->assertJsonPath('is_saved', false);
        $this->assertDatabaseEmpty('quiz_attempts');
        $this->assertDatabaseEmpty('quiz_play_sessions');
    }

    public function test_guest_text_feedback_and_result_support_correct_answers_and_skips(): void
    {
        $quiz = $this->quiz('guest', 'text');
        $question = $this->question($quiz);
        $url = "/api/quizzes/{$quiz->id}/guest-play";

        $this->getJson($url)->assertOk()->assertJsonPath('data.questions.0.answer_mode', 'text')
            ->assertJsonMissingPath('data.questions.0.text_answer');
        $this->postJson("$url/questions/{$question->id}/answer", ['answer_text' => 'Juice j'])
            ->assertOk()->assertExactJson(['correct_artist' => 'Katy Perry, Juice J', 'is_correct' => true]);
        $this->postJson("$url/result", ['answers' => [['question_id' => $question->id, 'answer_text' => 'Juice j']]])
            ->assertOk()->assertJsonPath('score', 1)->assertJsonPath('details.0.correct_artist', 'Katy Perry, Juice J');
        $this->postJson("$url/result", ['answers' => [['question_id' => $question->id, 'answer_text' => null]]])
            ->assertOk()->assertJsonPath('score', 0)->assertJsonPath('is_saved', false)
            ->assertJsonPath('details.0.song_title', 'Dark Horse');
    }

    public function test_guest_routes_return_404_for_inaccessible_quizzes_and_cross_quiz_questions(): void
    {
        $quiz = $this->quiz('guest');
        $ranked = $this->quiz('ranked');
        $question = $this->question($ranked);
        $url = "/api/quizzes/{$quiz->id}/guest-play";
        $this->getJson("/api/quizzes/{$ranked->id}/guest-play")->assertNotFound();
        $this->getJson("$url/questions/{$question->id}/audio")->assertNotFound();
        $this->postJson("$url/questions/{$question->id}/answer", ['option_id' => null])->assertNotFound();
        $this->postJson("$url/result", ['answers' => [['question_id' => $question->id, 'option_id' => null]]])
            ->assertUnprocessable()->assertJsonValidationErrors('answers');

        $ownQuestion = $this->question($quiz);
        $this->actingAs($quiz->user)->putJson("/api/quizzes/{$quiz->id}/publication", ['published' => false])->assertOk();
        $this->getJson($url)->assertNotFound();
        $this->getJson("$url/questions/{$ownQuestion->id}/audio")->assertNotFound();
        $this->postJson("$url/questions/{$ownQuestion->id}/answer", ['option_id' => null])->assertNotFound();
        $this->postJson("$url/result", ['answers' => [['question_id' => $ownQuestion->id, 'option_id' => null]]])->assertNotFound();
    }

    public function test_guest_quiz_cannot_be_ranked_and_owner_preview_is_not_saved(): void
    {
        $quiz = $this->quiz('guest');
        $question = $this->question($quiz);
        $option = $question->options()->create(['text' => 'Artist', 'position' => 0, 'is_correct' => true]);
        $url = "/api/quizzes/{$quiz->id}";
        $payload = ['answers' => [['question_id' => $question->id, 'option_id' => $option->id]]];

        $this->actingAs(User::factory()->create())->postJson("$url/guest-play/result", $payload)
            ->assertOk()->assertJsonPath('is_saved', false);
        $this->getJson("$url/play")->assertNotFound();
        $this->postJson("$url/attempts", $payload)->assertNotFound();
        $this->getJson("$url/ranked-play")->assertNotFound();
        $this->postJson("$url/ranked-play/questions")->assertNotFound();
        $this->getJson("$url/leaderboard")->assertNotFound();
        $this->actingAs($quiz->user)->getJson("$url/play")->assertOk()->assertJsonPath('data.is_owner', true);
        $this->postJson("$url/attempts", $payload)->assertOk()->assertJsonPath('is_saved', false);
        $this->assertDatabaseEmpty('quiz_attempts');
        $this->assertDatabaseEmpty('quiz_play_sessions');
    }

    public function test_guest_requests_are_rate_limited_by_ip(): void
    {
        $this->freezeTime();
        $url = "/api/quizzes/{$this->quiz('guest')->id}/guest-play";

        for ($request = 0; $request < 120; $request++) {
            $this->getJson($url)->assertOk();
        }

        $this->getJson($url)->assertTooManyRequests();
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.2'])->getJson($url)->assertOk();
    }

    private function quiz(?string $publicationMode = null, string $answerMode = 'choice'): Quiz
    {
        $quiz = User::factory()->create()->quizzes()->make(['title' => 'Music quiz', 'answer_mode' => $answerMode]);
        $quiz->is_published = $publicationMode !== null;
        $quiz->publication_mode = $publicationMode;
        $quiz->saveOrFail();

        return $quiz;
    }

    private function question(Quiz $quiz): Question
    {
        return $quiz->questions()->create([
            'text' => 'Name the artist',
            'audio_path' => "quiz-audio/{$quiz->id}-".$quiz->questions()->count().'.wav',
            'audio_duration_ms' => 30000,
            'position' => $quiz->questions()->count(),
            'text_answer' => $quiz->answer_mode === 'text' ? [
                'artist' => 'Katy Perry, Juice J',
                'song_title' => 'Dark Horse',
                'alternatives' => [],
                'excluded' => [],
            ] : null,
        ]);
    }
}
