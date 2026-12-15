<?php

namespace Tests\Feature;

use App\Models\AudioUploadIntent;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class QuizTest extends TestCase
{
    use RefreshDatabase;

    private function upload(User $user, string $key, int $frames = 240000): void
    {
        $data = str_repeat("\0", $frames * 2);
        $wav = 'RIFF'.pack('V', 36 + strlen($data)).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16).'data'.pack('V', strlen($data)).$data;
        Storage::disk('s3')->put($key, $wav);
        AudioUploadIntent::create([
            'user_id' => $user->id, 'object_key' => $key, 'mime_type' => 'audio/wav',
            'size_bytes' => strlen($wav), 'expires_at' => now()->addDay(),
        ]);
    }

    private function payload(string $key): array
    {
        return [
            'title' => 'Quiz',
            'description' => 'Description',
            'questions' => [[
                'text' => 'Question', 'audio_path' => $key,
                'options' => [
                    ['text' => 'Yes', 'is_correct' => true],
                    ['text' => 'No', 'is_correct' => false],
                ],
            ]],
        ];
    }

    private function audioDisk(string $mime = 'audio/wav'): void
    {
        $fake = Storage::fake('s3');
        $disk = Mockery::mock();
        foreach (['put', 'exists', 'copy', 'size', 'get', 'delete'] as $method) {
            $disk->shouldReceive($method)->andReturnUsing(fn (...$args) => $fake->$method(...$args));
        }
        $disk->shouldReceive('mimeType')->andReturn($mime);
        Storage::shouldReceive('disk')->with('s3')->andReturn($disk);
    }

    public function test_text_quiz_can_change_format_before_lock_and_hide_answer_data_during_practice(): void
    {
        $this->audioDisk();
        $owner = User::factory()->create();
        $this->upload($owner, 'audio/text.wav');
        $this->actingAs($owner);
        $choicePayload = $this->payload('audio/text.wav');
        $payload = $choicePayload;
        $payload['answer_mode'] = 'text';
        unset($payload['questions'][0]['options']);
        $this->postJson('/api/quizzes', $payload)->assertUnprocessable()
            ->assertJsonValidationErrors(['questions.0.text_answer.artist', 'questions.0.text_answer.song_title']);
        $payload['questions'][0]['text_answer'] = [
            'artist' => 'Ёлка', 'song_title' => 'Прованс',
            'alternatives' => ['Forest'], 'excluded' => ['Forast'],
        ];
        $quiz = $this->postJson('/api/quizzes', $payload)->assertCreated()
            ->assertJsonPath('data.answer_mode', 'text')
            ->assertJsonPath('data.questions.0.text_answer.excluded', ['Forast'])->json('data');
        $id = $quiz['id'];
        $question = $quiz['questions'][0];
        $questionId = $question['id'];

        $choicePayload['questions'][0]['id'] = $questionId;
        $choicePayload['questions'][0]['audio_path'] = $question['audio_path'];
        $this->putJson("/api/quizzes/$id", $choicePayload)->assertOk()
            ->assertJsonPath('data.answer_mode', 'choice')
            ->assertJsonMissingPath('data.questions.0.text_answer');
        $payload['questions'][0]['id'] = $questionId;
        $payload['questions'][0]['audio_path'] = $question['audio_path'];
        $this->putJson("/api/quizzes/$id", $payload)->assertOk()->assertJsonCount(0, 'data.questions.0.options');

        $this->getJson("/api/quizzes/$id/play")->assertOk()
            ->assertJsonPath('data.questions.0.answer_mode', 'text')
            ->assertJsonMissingPath('data.questions.0.text_answer');
        $answerUrl = "/api/quizzes/$id/questions/$questionId/answer";
        $this->postJson($answerUrl, ['answer_text' => 'Forest', 'option_id' => null])->assertUnprocessable()
            ->assertJsonValidationErrors('option_id');
        $this->postJson($answerUrl, ['answer_text' => 'Forast'])->assertOk()
            ->assertExactJson(['correct_artist' => 'Ёлка', 'is_correct' => false]);
        $attempt = ['idempotency_key' => (string) Str::uuid(), 'answers' => [
            ['question_id' => $questionId, 'answer_text' => 'Forets'],
        ]];
        $result = $this->postJson("/api/quizzes/$id/attempts", $attempt)->assertOk()
            ->assertJsonPath('score', 1)
            ->assertJsonPath('details.0.answer_text', 'Forets')
            ->assertJsonPath('details.0.song_title', 'Прованс')->json();
        $this->postJson("/api/quizzes/$id/attempts", $attempt)->assertOk()->assertExactJson($result);
        $attempt['answers'][0]['answer_text'] = 'Forest';
        $this->postJson("/api/quizzes/$id/attempts", $attempt)->assertOk()
            ->assertJsonPath('details.0.answer_text', 'Forest')
            ->assertJsonPath('is_saved', false);
        $this->assertDatabaseCount('quiz_attempts', 0);
    }

    public function test_quiz_list_search_sort_and_pagination_are_scoped_to_owner(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $this->travelTo(now()->startOfSecond());
        for ($i = 0; $i < 12; $i++) {
            $owner->quizzes()->create(['title' => sprintf('Track %02d', $i)]);
        }
        $owner->quizzes()->create(['title' => 'Музыка 100%_!']);
        $other->quizzes()->create(['title' => 'Музыка чужая']);
        $this->actingAs($owner);

        $this->getJson('/api/quizzes')->assertOk()->assertJsonCount(10, 'data')
            ->assertJsonPath('meta.total', 13)->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('data.0.title', 'Музыка 100%_!');
        $this->getJson('/api/quizzes?sort=oldest&page=2')->assertOk()->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.title', 'Track 10');
        $filtered = $this->getJson('/api/quizzes?sort=title_asc&search=TRACK')->assertOk()
            ->assertJsonPath('data.0.title', 'Track 00')->assertJsonPath('meta.total', 12);
        $this->assertStringContainsString('sort=title_asc', $filtered->json('links.next'));
        $this->assertStringContainsString('search=TRACK', $filtered->json('links.next'));
        $this->getJson('/api/quizzes?sort=title_desc&search=track')->assertOk()
            ->assertJsonPath('data.0.title', 'Track 11');
        $this->getJson('/api/quizzes?search='.urlencode('мУЗЫКА'))->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Музыка 100%_!');
        $this->getJson('/api/quizzes?search='.urlencode('%_!'))->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/quizzes?search='.urlencode('100_'))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/quizzes?sort=invalid&page=0')->assertUnprocessable()
            ->assertJsonValidationErrors(['sort', 'page']);
    }

    public function test_statistics_only_include_owned_quizzes_and_their_saved_attempts(): void
    {
        $this->getJson('/api/statistics')->assertUnauthorized();
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $first = $owner->quizzes()->create(['title' => 'Первый']);
        $second = $owner->quizzes()->create(['title' => 'Второй']);
        $foreign = $other->quizzes()->create(['title' => 'Чужой']);
        $this->actingAs($owner)->getJson('/api/statistics')->assertOk()
            ->assertJsonPath('quiz_count', 2)->assertJsonPath('attempt_count', 0)
            ->assertJsonPath('correct_percentage', null)->assertJsonCount(0, 'recent_attempts');

        $this->travelTo(now()->startOfSecond());
        $first->attempts()->create(['score' => 1, 'total' => 2, 'created_at' => now()]);
        for ($i = 0; $i < 5; $i++) {
            $second->attempts()->create(['score' => 1, 'total' => 4, 'created_at' => now()]);
        }

        $foreign->attempts()->create(['score' => 1, 'total' => 1, 'created_at' => now()]);
        $second->update(['title' => 'Переименован']);
        $this->getJson('/api/statistics')->assertOk()
            ->assertJsonPath('quiz_count', 2)->assertJsonPath('attempt_count', 6)
            ->assertJsonPath('correct_percentage', 27)->assertJsonCount(5, 'recent_attempts')
            ->assertJsonPath('recent_attempts.0.quiz_title', 'Переименован')
            ->assertJsonMissingPath('recent_attempts.0.result_snapshot')
            ->assertJsonMissingPath('recent_attempts.0.answers_hash');

        $second->delete();
        $this->getJson('/api/statistics')->assertOk()->assertJsonPath('quiz_count', 1)
            ->assertJsonPath('attempt_count', 1)->assertJsonPath('correct_percentage', 50);
    }

    public function test_equal_quiz_titles_are_sorted_stably_and_invalid_search_is_rejected(): void
    {
        $user = User::factory()->create();
        $first = $user->quizzes()->create(['title' => 'Повтор']);
        $second = $user->quizzes()->create(['title' => 'Повтор']);
        $this->actingAs($user);

        $this->getJson('/api/quizzes?sort=title_asc')->assertOk()
            ->assertJsonPath('data.0.id', $first->id)->assertJsonPath('data.1.id', $second->id);
        $this->getJson('/api/quizzes?sort=title_desc')->assertOk()
            ->assertJsonPath('data.0.id', $second->id)->assertJsonPath('data.1.id', $first->id);
        $this->getJson('/api/quizzes?search[]=invalid')->assertUnprocessable()
            ->assertJsonValidationErrors('search');
    }

    public function test_create_update_reorder_delete_and_owner_access(): void
    {
        $this->audioDisk();
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $this->upload($owner, 'audio/first.wav');
        $this->upload($owner, 'audio/second.wav');
        $data = $this->payload('audio/first.wav');
        $data['questions'][] = $this->payload('audio/second.wav')['questions'][0];
        $created = $this->actingAs($owner)->postJson('/api/quizzes', $data)->assertCreated()->json('data');
        $this->assertSame(30000, $created['questions'][0]['audio_duration_ms']);
        $this->assertNotSame('audio/first.wav', $created['questions'][0]['audio_path']);
        $this->actingAs($other)->getJson('/api/quizzes/'.$created['id'])->assertNotFound();

        $data['questions'] = array_reverse($created['questions']);
        foreach ($data['questions'] as &$question) {
            $question['options'] = array_reverse($question['options']);
        }
        unset($question);
        $updated = $this->actingAs($owner)->putJson('/api/quizzes/'.$created['id'], $data)->assertOk()->json('data');
        $this->assertSame($created['questions'][1]['id'], $updated['questions'][0]['id']);
        $this->assertSame($created['questions'][1]['options'][1]['id'], $updated['questions'][0]['options'][0]['id']);
        $this->actingAs($owner)->deleteJson('/api/quizzes/'.$created['id'])->assertNoContent();
        $this->assertDatabaseCount('quizzes', 0);
        $this->assertDatabaseHas('audio_deletions', ['object_key' => $created['questions'][0]['audio_path']]);
    }

    public function test_rejects_foreign_audio_and_invalid_answers_without_partial_writes(): void
    {
        $this->audioDisk();
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $this->upload($other, 'audio/foreign.wav');
        $this->actingAs($owner)->postJson('/api/quizzes', $this->payload('audio/foreign.wav'))->assertUnprocessable();
        $this->assertDatabaseCount('quizzes', 0);
        $data = $this->payload('audio/foreign.wav');
        $data['questions'][0]['options'][1]['is_correct'] = true;
        $this->actingAs($owner)->postJson('/api/quizzes', $data)->assertUnprocessable();
        $this->assertDatabaseCount('quizzes', 0);
    }

    public function test_rejects_foreign_nested_ids_and_rolls_back_title(): void
    {
        $this->audioDisk();
        $owner = User::factory()->create();
        $this->upload($owner, 'audio/one.wav');
        $this->upload($owner, 'audio/two.wav');
        $first = $this->actingAs($owner)->postJson('/api/quizzes', $this->payload('audio/one.wav'))->assertCreated()->json('data');
        $second = $this->actingAs($owner)->postJson('/api/quizzes', $this->payload('audio/two.wav'))->assertCreated()->json('data');
        $payload = $first;
        $payload['title'] = 'Changed';
        $payload['questions'][0]['options'][0]['id'] = $second['questions'][0]['options'][0]['id'];
        $this->putJson('/api/quizzes/'.$first['id'], $payload)->assertUnprocessable();
        $this->assertSame('Quiz', DB::table('quizzes')->where('id', $first['id'])->value('title'));
    }

    public function test_rejects_reuse_and_expired_or_corrupted_uploads(): void
    {
        $this->audioDisk();
        $owner = User::factory()->create();
        $this->upload($owner, 'audio/used.wav');
        $this->actingAs($owner)->postJson('/api/quizzes', $this->payload('audio/used.wav'))->assertCreated();
        $this->postJson('/api/quizzes', $this->payload('audio/used.wav'))->assertUnprocessable();
        $this->upload($owner, 'audio/expired.wav');
        AudioUploadIntent::where('object_key', 'audio/expired.wav')->update(['expires_at' => now()->subSecond()]);
        $this->postJson('/api/quizzes', $this->payload('audio/expired.wav'))->assertUnprocessable();
        $this->upload($owner, 'audio/corrupt.wav');
        Storage::disk('s3')->put('audio/corrupt.wav', str_repeat('x', 480044));
        $this->postJson('/api/quizzes', $this->payload('audio/corrupt.wav'))->assertUnprocessable();
        $this->assertDatabaseCount('quizzes', 1);
    }

    public function test_playback_is_available_to_owner_and_published_quiz_players(): void
    {
        $this->audioDisk();
        $publicDisk = Mockery::mock();
        $publicDisk->shouldReceive('temporaryUrl')->twice()->andReturn('https://storage.example/signed');
        Storage::shouldReceive('disk')->with('s3_upload')->andReturn($publicDisk);
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $this->upload($owner, 'audio/preview.wav');
        $created = $this->actingAs($owner)->postJson('/api/quizzes', $this->payload('audio/preview.wav'))->assertCreated()->json('data');
        $key = $created['questions'][0]['audio_path'];
        $this->postJson('/api/audio/playback-url', ['object_key' => $key])
            ->assertOk()->assertJsonPath('playback_url', 'https://storage.example/signed');
        $this->actingAs($other)->postJson('/api/audio/playback-url', ['object_key' => $key])->assertNotFound();
        Quiz::findOrFail($created['id'])->forceFill(['legacy_publication' => true, 'publication_mode' => 'ranked'])->save();
        $this->actingAs($owner)->putJson('/api/quizzes/'.$created['id'].'/publication', ['published' => true])->assertOk();
        $this->actingAs($other)->postJson('/api/audio/playback-url', ['object_key' => $key])->assertNotFound();
        $this->postJson('/api/quizzes/'.$created['id'].'/ranked-play/questions')->assertOk();
        $this->actingAs($other)->postJson('/api/audio/playback-url', ['object_key' => $key])
            ->assertOk()->assertJsonPath('playback_url', 'https://storage.example/signed');
        $this->actingAs($owner)->postJson('/api/audio/playback-url', ['object_key' => 'audio/preview.wav'])->assertNotFound();
    }

    public function test_only_published_quizzes_are_listed_and_playable_by_other_users(): void
    {
        $this->getJson('/api/catalog/quizzes')->assertOk();
        $owner = User::factory()->create();
        $player = User::factory()->create();
        $private = $owner->quizzes()->create(['title' => 'Черновик']);
        $published = $owner->quizzes()->create(['title' => 'Опубликованный']);
        $question = $published->questions()->create([
            'text' => 'Вопрос',
            'audio_path' => 'quiz-audio/catalog.wav',
            'audio_duration_ms' => 30000,
            'position' => 0,
        ]);
        $options = $question->options()->createMany([
            ['text' => 'Верно', 'is_correct' => true, 'position' => 0],
            ['text' => 'Неверно', 'is_correct' => false, 'position' => 1],
        ]);

        $published->forceFill(['legacy_publication' => true, 'publication_mode' => 'ranked'])->save();
        $this->actingAs($owner)->putJson('/api/quizzes/'.$published->id.'/publication', ['published' => 'yes'])
            ->assertUnprocessable()->assertJsonValidationErrors('published');
        $this->actingAs($owner)->putJson('/api/quizzes/'.$published->id.'/publication', ['published' => true])
            ->assertOk()->assertJsonPath('data.is_published', true);
        $this->actingAs($player)->getJson('/api/catalog/quizzes')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $published->id)
            ->assertJsonPath('data.0.creator_name', $owner->name);
        $this->actingAs($player)->getJson('/api/quizzes/'.$published->id.'/play')
            ->assertOk()->assertJsonCount(0, 'data.questions')->assertJsonPath('data.ranked', true)
            ->assertJsonPath('data.is_owner', false)
            ->assertJsonMissingPath('data.questions.0.options.0.is_correct');
        $this->actingAs($owner)->getJson('/api/quizzes/'.$published->id.'/play')
            ->assertOk()->assertJsonPath('data.is_owner', true);
        $this->actingAs($player)->postJson('/api/quizzes/'.$published->id.'/questions/'.$question->id.'/answer', [
            'option_id' => $options[1]->id,
        ])->assertForbidden();
        $this->postJson('/api/quizzes/'.$published->id.'/ranked-play/questions')->assertOk()
            ->assertJsonPath('question.text', 'Вопрос');
        $this->postJson('/api/quizzes/'.$published->id.'/ranked-play/questions/'.$question->id.'/answer', [
            'option_id' => $options[1]->id,
        ])->assertOk()->assertJsonPath('result.score', 0);
        $this->getJson('/api/quizzes/'.$private->id.'/play')->assertNotFound();
        $this->putJson('/api/quizzes/'.$published->id.'/publication', ['published' => false])->assertNotFound();

        $this->actingAs($owner)->putJson('/api/quizzes/'.$published->id.'/publication', ['published' => false])
            ->assertOk()->assertJsonPath('data.is_published', false);
        $this->actingAs($player)->getJson('/api/catalog/quizzes')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/quizzes/'.$published->id.'/play')->assertNotFound();
        $this->postJson('/api/quizzes/'.$published->id.'/attempts', [
            'answers' => [['question_id' => $question->id, 'option_id' => $options[0]->id]],
        ])->assertNotFound();
    }

    public function test_play_is_available_to_owner_for_private_quiz_without_exposing_correct_options(): void
    {
        $this->audioDisk();
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $this->upload($owner, 'audio/play.wav');
        $quiz = $this->actingAs($owner)
            ->postJson('/api/quizzes', $this->payload('audio/play.wav'))
            ->assertCreated()
            ->json('data');

        $this->getJson('/api/quizzes/'.$quiz['id'].'/play')
            ->assertOk()
            ->assertJsonPath('data.id', $quiz['id'])
            ->assertJsonPath('data.questions.0.text', 'Question')
            ->assertJsonMissingPath('data.questions.0.options.0.is_correct');

        $this->actingAs($other)->getJson('/api/quizzes/'.$quiz['id'].'/play')->assertNotFound();
    }

    public function test_answer_reveals_only_the_requested_owned_question(): void
    {
        $this->audioDisk();
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $this->upload($owner, 'audio/timeout.wav');
        $this->upload($owner, 'audio/timeout-other.wav');
        $quiz = $this->actingAs($owner)->postJson('/api/quizzes', $this->payload('audio/timeout.wav'))->assertCreated()->json('data');
        $otherQuiz = $this->postJson('/api/quizzes', $this->payload('audio/timeout-other.wav'))->assertCreated()->json('data');
        $question = $quiz['questions'][0];
        $url = '/api/quizzes/'.$quiz['id'].'/questions/'.$question['id'].'/answer';

        $this->postJson($url, ['option_id' => $question['options'][1]['id']])->assertOk()
            ->assertExactJson(['correct_option_id' => $question['options'][0]['id']]);
        $this->postJson($url, ['option_id' => null])->assertOk()
            ->assertExactJson(['correct_option_id' => $question['options'][0]['id']]);
        $this->postJson($url, [])->assertUnprocessable()->assertJsonValidationErrors('option_id');
        $this->postJson($url, ['option_id' => $otherQuiz['questions'][0]['options'][0]['id']])
            ->assertUnprocessable()->assertJsonValidationErrors('option_id');
        $this->postJson('/api/quizzes/'.$quiz['id'].'/questions/'.$otherQuiz['questions'][0]['id'].'/answer', ['option_id' => null])->assertNotFound();
        $this->actingAs($other)->postJson($url, ['option_id' => null])->assertNotFound();
    }

    public function test_attempt_requires_exact_answers_and_calculates_score_on_the_server(): void
    {
        $this->audioDisk();
        $owner = User::factory()->create();
        $this->upload($owner, 'audio/attempt-one.wav');
        $this->upload($owner, 'audio/attempt-two.wav');
        $this->upload($owner, 'audio/other-quiz.wav');

        $payload = $this->payload('audio/attempt-one.wav');
        $payload['questions'][] = $this->payload('audio/attempt-two.wav')['questions'][0];
        $quiz = $this->actingAs($owner)->postJson('/api/quizzes', $payload)->assertCreated()->json('data');
        $otherQuiz = $this->postJson('/api/quizzes', $this->payload('audio/other-quiz.wav'))->assertCreated()->json('data');
        $first = $quiz['questions'][0];
        $second = $quiz['questions'][1];
        $foreignQuestion = $otherQuiz['questions'][0];
        $answers = [
            ['question_id' => $first['id'], 'option_id' => $first['options'][0]['id']],
            ['question_id' => $second['id'], 'option_id' => $second['options'][1]['id']],
        ];

        $this->postJson('/api/quizzes/'.$quiz['id'].'/attempts', [
            'answers' => [$answers[0]],
        ])->assertUnprocessable();
        $this->postJson('/api/quizzes/'.$quiz['id'].'/attempts', [
            'answers' => [$answers[0], $answers[0]],
        ])->assertUnprocessable();
        $this->postJson('/api/quizzes/'.$quiz['id'].'/attempts', [
            'answers' => [
                $answers[0],
                ['question_id' => $foreignQuestion['id'], 'option_id' => $foreignQuestion['options'][0]['id']],
            ],
        ])->assertUnprocessable();
        $this->postJson('/api/quizzes/'.$quiz['id'].'/attempts', [
            'answers' => [
                $answers[0],
                ['question_id' => $second['id'], 'option_id' => $first['options'][0]['id']],
            ],
        ])->assertUnprocessable();
        $this->assertDatabaseCount('quiz_attempts', 0);

        $this->postJson('/api/quizzes/'.$quiz['id'].'/attempts', [
            'answers' => [
                $answers[0],
                ['question_id' => $second['id'], 'option_id' => null],
            ],
        ])->assertOk()
            ->assertJsonPath('score', 1)
            ->assertJsonPath('is_saved', false)
            ->assertJsonPath('details.1.chosen_option_id', null)
            ->assertJsonPath('details.1.is_correct', false);

        $this->postJson('/api/quizzes/'.$quiz['id'].'/attempts', ['answers' => $answers])
            ->assertOk()
            ->assertJsonPath('score', 1)
            ->assertJsonPath('is_saved', false)
            ->assertJsonPath('total', 2)
            ->assertJsonPath('details.0.question_id', $first['id'])
            ->assertJsonPath('details.0.correct_option_id', $first['options'][0]['id'])
            ->assertJsonPath('details.0.chosen_option_id', $first['options'][0]['id'])
            ->assertJsonPath('details.0.is_correct', true)
            ->assertJsonPath('details.1.is_correct', false);
        $this->assertDatabaseCount('quiz_attempts', 0);

        $this->actingAs(User::factory()->create())
            ->postJson('/api/quizzes/'.$quiz['id'].'/attempts', ['answers' => $answers])
            ->assertNotFound();
    }

    public function test_legacy_player_attempt_retry_is_idempotent_after_quiz_changes_and_history_is_deleted_with_quiz(): void
    {
        $this->audioDisk();
        $owner = User::factory()->create();
        $this->upload($owner, 'audio/history.wav');
        $quiz = $this->actingAs($owner)->postJson('/api/quizzes', $this->payload('audio/history.wav'))->assertCreated()->json('data');
        $question = $quiz['questions'][0];
        $url = '/api/quizzes/'.$quiz['id'].'/attempts';
        $request = [
            'idempotency_key' => 'f0506d6c-c35a-49e1-9ae3-e67ef6885405',
            'answers' => [['question_id' => $question['id'], 'option_id' => $question['options'][0]['id']]],
        ];
        $original = $this->postJson($url, $request)->assertOk()->assertJsonPath('score', 1)->assertJsonPath('is_saved', false)->json();
        $original['is_saved'] = true;
        $player = User::factory()->create();
        $model = $owner->quizzes()->findOrFail($quiz['id']);
        $model->forceFill(['is_published' => true])->save();
        $model->attempts()->create([
            'user_id' => $player->id,
            'score' => 1,
            'total' => 1,
            'idempotency_key' => $request['idempotency_key'],
            'answers_hash' => hash('sha256', json_encode($request['answers'], JSON_THROW_ON_ERROR)),
            'result_snapshot' => $original,
            'created_at' => now(),
        ]);
        $this->actingAs($player)->postJson($url, $request)->assertOk()->assertExactJson($original);
        $this->assertDatabaseCount('quiz_attempts', 1);

        $update = ['title' => 'Changed', 'questions' => $quiz['questions']];
        $update['questions'][0]['options'][0]['is_correct'] = false;
        $update['questions'][0]['options'][1]['is_correct'] = true;
        $this->actingAs($owner)->putJson('/api/quizzes/'.$quiz['id'], $update)->assertOk();
        $this->actingAs($player)->postJson($url, $request)->assertOk()->assertExactJson($original);
        $changed = $request;
        $changed['answers'][0]['option_id'] = $question['options'][1]['id'];
        $this->postJson($url, $changed)->assertStatus(409);
        $this->assertDatabaseCount('quiz_attempts', 1);

        $changed['idempotency_key'] = '8fc15c50-73fd-48ef-9ca4-397ced1fda23';
        $this->postJson($url, $changed)->assertOk()
            ->assertJsonPath('score', 1)->assertJsonPath('is_saved', false)
            ->assertJsonPath('details.0.is_correct', true);
        unset($request['idempotency_key']);
        $this->postJson($url, $request)->assertOk()
            ->assertJsonPath('score', 0)->assertJsonPath('is_saved', false);
        $this->assertDatabaseCount('quiz_attempts', 1);
        $this->actingAs($owner)->getJson($url)->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.score', 1)->assertJsonMissingPath('data.0.result_snapshot');

        $this->deleteJson('/api/quizzes/'.$quiz['id'])->assertNoContent();
        $this->assertDatabaseCount('quiz_attempts', 0);
    }

    public function test_published_attempts_are_attributed_to_each_player_and_have_private_player_history(): void
    {
        $owner = User::factory()->create();
        $firstPlayer = User::factory()->create();
        $secondPlayer = User::factory()->create();
        $quiz = $owner->quizzes()->create(['title' => 'Общий квиз']);
        $quiz->is_published = true;
        $quiz->save();
        $question = $quiz->questions()->create([
            'text' => 'Вопрос',
            'audio_path' => 'quiz-audio/shared.wav',
            'audio_duration_ms' => 30000,
            'position' => 0,
        ]);
        $options = $question->options()->createMany([
            ['text' => 'Верно', 'is_correct' => true, 'position' => 0],
            ['text' => 'Неверно', 'is_correct' => false, 'position' => 1],
        ]);
        $request = [
            'idempotency_key' => '4b2fcd3f-c5e2-44ad-8456-efc6f71f82fb',
            'answers' => [['question_id' => $question->id, 'option_id' => $options[0]->id]],
        ];
        $url = '/api/quizzes/'.$quiz->id.'/attempts';

        $this->actingAs($firstPlayer)->postJson($url, $request)->assertForbidden();
        $this->postJson('/api/quizzes/'.$quiz->id.'/ranked-play/questions')->assertOk();
        $this->postJson('/api/quizzes/'.$quiz->id.'/ranked-play/questions/'.$question->id.'/answer', ['option_id' => $options[0]->id])
            ->assertOk()->assertJsonPath('result.score', 1)->assertJsonPath('result.is_saved', true);
        $this->postJson($url, $request)->assertOk()
            ->assertJsonPath('score', 1)->assertJsonPath('is_saved', false);

        $secondAttempt = $request;
        $secondAttempt['idempotency_key'] = '88421e5d-ec66-42fb-8d28-b0c6d99f034c';
        $secondAttempt['answers'][0]['option_id'] = $options[1]->id;
        $this->postJson($url, $secondAttempt)->assertOk()
            ->assertJsonPath('score', 0)->assertJsonPath('is_saved', false);

        $this->actingAs($secondPlayer)->postJson('/api/quizzes/'.$quiz->id.'/ranked-play/questions')->assertOk();
        $this->postJson('/api/quizzes/'.$quiz->id.'/ranked-play/questions/'.$question->id.'/answer', ['option_id' => $options[0]->id])
            ->assertOk()->assertJsonPath('result.score', 1)->assertJsonPath('result.is_saved', true);
        $this->assertDatabaseCount('quiz_attempts', 2);
        $this->assertDatabaseHas('quiz_attempts', ['quiz_id' => $quiz->id, 'user_id' => $firstPlayer->id]);
        $this->assertDatabaseHas('quiz_attempts', ['quiz_id' => $quiz->id, 'user_id' => $secondPlayer->id]);

        $legacy = $quiz->attempts()->create([
            'user_id' => $owner->id, 'score' => 0, 'total' => 1, 'duration_ms' => 100, 'created_at' => now()->addMinute(),
        ]);
        $this->actingAs($owner)->getJson('/api/quizzes/'.$quiz->id.'/attempts')
            ->assertOk()->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.user_name', $secondPlayer->name)
            ->assertJsonPath('data.1.user_name', $firstPlayer->name);
        $this->getJson('/api/statistics')->assertOk()
            ->assertJsonPath('attempt_count', 2)
            ->assertJsonPath('correct_percentage', 100)
            ->assertJsonPath('recent_attempts.0.user_name', $secondPlayer->name);
        $this->getJson('/api/quizzes/'.$quiz->id.'/leaderboard')->assertOk()
            ->assertJsonPath('meta.total', 2);
        $this->getJson('/api/profile')->assertOk()
            ->assertJsonPath('data.statistics.ranked_game_count', 0)
            ->assertJsonPath('data.statistics.correct_percentage', null);
        $this->actingAs($secondPlayer)->getJson('/api/my/attempts')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.quiz_id', $quiz->id)
            ->assertJsonPath('data.0.quiz_title', 'Общий квиз');
        $this->actingAs($firstPlayer)->getJson('/api/my/attempts')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($owner)->getJson('/api/my/attempts')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.total', 0);
        $this->assertDatabaseHas('quiz_attempts', ['id' => $legacy->id]);
    }

    public function test_attempt_history_is_private_paginated_and_ordered(): void
    {
        $this->getJson('/api/quizzes/1/attempts')->assertUnauthorized();
        $this->audioDisk();
        $owner = User::factory()->create();
        $this->upload($owner, 'audio/history-list.wav');
        $quiz = $this->actingAs($owner)->postJson('/api/quizzes', $this->payload('audio/history-list.wav'))->assertCreated()->json('data');
        $url = '/api/quizzes/'.$quiz['id'].'/attempts';
        $this->getJson($url)->assertOk()->assertJsonCount(0, 'data');

        $model = $owner->quizzes()->findOrFail($quiz['id']);
        for ($i = 0; $i < 21; $i++) {
            $model->attempts()->create(['score' => 1, 'total' => 1, 'created_at' => now()]);
        }
        $latest = $model->attempts()->orderByDesc('id')->firstOrFail();
        $oldest = $model->attempts()->orderBy('id')->firstOrFail();
        $this->getJson($url)->assertOk()->assertJsonCount(20, 'data')
            ->assertJsonPath('data.0.id', $latest->id)->assertJsonPath('meta.last_page', 2)
            ->assertJsonMissingPath('data.0.answers_hash');
        $this->getJson($url.'?page=2')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $oldest->id);
        $this->actingAs(User::factory()->create())->getJson($url)->assertNotFound();
    }

    public function test_failed_attempt_persistence_does_not_return_success(): void
    {
        $this->audioDisk();
        $owner = User::factory()->create();
        $this->upload($owner, 'audio/history-failure.wav');
        $quiz = $this->actingAs($owner)->postJson('/api/quizzes', $this->payload('audio/history-failure.wav'))->assertCreated()->json('data');
        $question = $quiz['questions'][0];
        Quiz::findOrFail($quiz['id'])->forceFill(['legacy_publication' => true, 'publication_mode' => 'ranked'])->save();
        $this->putJson('/api/quizzes/'.$quiz['id'].'/publication', ['published' => true])->assertOk();
        $rankedUrl = '/api/quizzes/'.$quiz['id'].'/ranked-play/questions';
        $this->actingAs(User::factory()->create())->postJson($rankedUrl)->assertOk();
        QuizAttempt::creating(fn () => throw new \RuntimeException('Simulated persistence failure'));

        try {
            $this->postJson($rankedUrl.'/'.$question['id'].'/answer', [
                'option_id' => $question['options'][0]['id'],
            ])->assertInternalServerError();
            $this->assertDatabaseCount('quiz_attempts', 0);
        } finally {
            QuizAttempt::flushEventListeners();
        }
    }

    public function test_replacement_schedules_old_audio_for_cleanup(): void
    {
        $this->audioDisk();
        $owner = User::factory()->create();
        $this->upload($owner, 'audio/old.wav');
        $this->upload($owner, 'audio/new.wav');
        $quiz = $this->actingAs($owner)->postJson('/api/quizzes', $this->payload('audio/old.wav'))->assertCreated()->json('data');
        $old = $quiz['questions'][0]['audio_path'];
        $quiz['questions'][0]['audio_path'] = 'audio/new.wav';
        $this->putJson('/api/quizzes/'.$quiz['id'], $quiz)->assertOk();
        $this->assertDatabaseHas('audio_deletions', ['object_key' => $old]);
        $this->artisan('audio:cleanup')->assertSuccessful();
        $this->assertDatabaseMissing('audio_deletions', ['object_key' => $old]);
        $this->assertFalse(Storage::disk('s3')->exists($old));
    }

    public function test_wav_fragment_must_be_exactly_twenty_seconds(): void
    {
        $this->audioDisk();
        $owner = User::factory()->create();
        $this->upload($owner, 'audio/exact.wav', 240000);
        $this->upload($owner, 'audio/short.wav', 239999);
        $this->upload($owner, 'audio/long.wav', 160001);
        $this->actingAs($owner)->postJson('/api/quizzes', $this->payload('audio/exact.wav'))
            ->assertCreated()->assertJsonPath('data.questions.0.audio_duration_ms', 30000);
        $this->postJson('/api/quizzes', $this->payload('audio/short.wav'))->assertUnprocessable()
            ->assertJsonValidationErrors('questions.0.audio_path');
        $this->postJson('/api/quizzes', $this->payload('audio/long.wav'))->assertUnprocessable()
            ->assertJsonValidationErrors('questions.0.audio_path');
        $this->assertDatabaseCount('quizzes', 1);
    }

    public function test_edit_keeps_previously_attached_short_audio(): void
    {
        $this->audioDisk();
        $owner = User::factory()->create();
        $this->upload($owner, 'audio/existing.wav');
        $quiz = $this->actingAs($owner)->postJson('/api/quizzes', $this->payload('audio/existing.wav'))
            ->assertCreated()->json('data');
        $this->upload($owner, 'audio/legacy.wav', 800);
        Storage::disk('s3')->copy('audio/legacy.wav', $quiz['questions'][0]['audio_path']);
        DB::table('questions')->where('id', $quiz['questions'][0]['id'])->update(['audio_duration_ms' => 100]);
        $quiz['title'] = 'Updated';

        $this->putJson('/api/quizzes/'.$quiz['id'], $quiz)
            ->assertOk()->assertJsonPath('data.questions.0.audio_duration_ms', 100);
    }

    public function test_cleanup_retries_failed_deletions(): void
    {
        DB::table('audio_deletions')->insert([
            'object_key' => 'quiz-audio/pending.wav',
            'available_at' => now()->subMinute(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $disk = Mockery::mock();
        $disk->shouldReceive('delete')->twice()->with('quiz-audio/pending.wav')->andReturn(false, true);
        Storage::shouldReceive('disk')->with('s3')->twice()->andReturn($disk);
        try {
            $this->artisan('audio:cleanup')->run();
            $this->fail('Deletion failure must be reported.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('Failed to delete audio object', $exception->getMessage());
        }
        $this->assertDatabaseHas('audio_deletions', ['object_key' => 'quiz-audio/pending.wav']);
        $this->artisan('audio:cleanup')->assertSuccessful();
        $this->assertDatabaseMissing('audio_deletions', ['object_key' => 'quiz-audio/pending.wav']);
    }

    public function test_quiz_routes_require_authentication(): void
    {
        $this->getJson('/api/quizzes')->assertUnauthorized();
        $this->postJson('/api/quizzes', $this->payload('audio/unused.wav'))->assertUnauthorized();
        $this->putJson('/api/quizzes/1', $this->payload('audio/unused.wav'))->assertUnauthorized();
        $this->deleteJson('/api/quizzes/1')->assertUnauthorized();
        $this->getJson('/api/quizzes/1/play')->assertUnauthorized();
        $this->postJson('/api/quizzes/1/attempts', ['answers' => []])->assertUnauthorized();
        $this->postJson('/api/quizzes/1/questions/1/answer', ['option_id' => null])->assertUnauthorized();
    }

    public function test_requires_valid_question_and_option_counts(): void
    {
        $user = User::factory()->create();
        $data = $this->payload('audio/unused.wav');
        $data['questions'] = [];
        $this->actingAs($user)->postJson('/api/quizzes', $data)->assertUnprocessable();
        $data = $this->payload('audio/unused.wav');
        $data['questions'][0]['options'] = [['text' => 'Only', 'is_correct' => true]];
        $this->postJson('/api/quizzes', $data)->assertUnprocessable();
        $data['questions'][0]['options'] = array_fill(0, 7, ['text' => 'Answer', 'is_correct' => false]);
        $data['questions'][0]['options'][0]['is_correct'] = true;
        $this->postJson('/api/quizzes', $data)->assertUnprocessable();
        $this->assertDatabaseCount('quizzes', 0);
    }

    public function test_audio_metadata_must_match_upload_intent(): void
    {
        $this->audioDisk('audio/mpeg');
        $owner = User::factory()->create();
        $this->upload($owner, 'audio/wrong-type.wav');
        $this->actingAs($owner)->postJson('/api/quizzes', $this->payload('audio/wrong-type.wav'))->assertUnprocessable();
        $this->assertDatabaseCount('quizzes', 0);
    }

    public function test_failed_update_keeps_old_audio_and_cleans_up_new_copy_later(): void
    {
        $this->audioDisk();
        $owner = User::factory()->create();
        $this->upload($owner, 'audio/original.wav');
        $this->upload($owner, 'audio/replacement.wav');
        $quiz = $this->actingAs($owner)->postJson('/api/quizzes', $this->payload('audio/original.wav'))->assertCreated()->json('data');
        $original = $quiz['questions'][0]['audio_path'];
        $quiz['questions'][0]['audio_path'] = 'audio/replacement.wav';
        $quiz['questions'][] = $this->payload('audio/missing.wav')['questions'][0];
        $this->putJson('/api/quizzes/'.$quiz['id'], $quiz)->assertUnprocessable();
        $this->assertDatabaseHas('questions', ['id' => $quiz['questions'][0]['id'], 'audio_path' => $original]);
        $this->assertNull(AudioUploadIntent::where('object_key', 'audio/replacement.wav')->firstOrFail()->attached_at);
        $this->assertTrue(Storage::disk('s3')->exists($original));
        $this->travel(25)->hours();
        $this->artisan('audio:cleanup')->assertSuccessful();
        $this->assertTrue(Storage::disk('s3')->exists($original));
        $this->assertDatabaseCount('audio_deletions', 0);
    }

    public function test_database_rejects_negative_question_and_option_values(): void
    {
        $quizId = DB::table('quizzes')->insertGetId([
            'user_id' => User::factory()->create()->id,
            'title' => 'Quiz',
        ]);
        $questionId = DB::table('questions')->insertGetId([
            'quiz_id' => $quizId,
            'text' => 'Question',
            'audio_path' => 'test.wav',
            'audio_duration_ms' => 0,
            'position' => 0,
        ]);

        foreach ([
            ['questions', ['quiz_id' => $quizId, 'text' => 'Question', 'audio_path' => 'one.wav', 'audio_duration_ms' => -1, 'position' => 1]],
            ['questions', ['quiz_id' => $quizId, 'text' => 'Question', 'audio_path' => 'two.wav', 'audio_duration_ms' => 0, 'position' => -1]],
            ['options', ['question_id' => $questionId, 'text' => 'Option', 'position' => -1]],
        ] as [$table, $values]) {
            try {
                DB::transaction(fn () => DB::table($table)->insert($values));
                $this->fail('A negative value must violate the PostgreSQL check constraint.');
            } catch (QueryException $exception) {
                $this->assertSame('23514', $exception->errorInfo[0]);
            }
        }
    }
}
