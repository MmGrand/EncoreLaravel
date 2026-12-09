<?php

namespace Tests\Support;

use App\Models\User;
use Tests\TestCase;

class RankedQuizWorkerTest extends TestCase
{
    public function test_returns_the_saved_ranked_answer(): void
    {
        $fixture = getenv('RANKED_QUIZ_WORKER_DATA');
        if ($fixture === false) {
            $this->markTestSkipped('This worker is started by QuizAttemptConcurrencyTest.');
        }
        $data = json_decode($fixture, true, flags: JSON_THROW_ON_ERROR);

        $this->actingAs(User::findOrFail($data['user_id']))
            ->postJson('/api/quizzes/'.$data['quiz_id'].'/ranked-play/questions/'.$data['question_id'].'/answer', [
                'option_id' => $data['option_id'],
            ])->assertOk()->assertJsonPath('status', 'completed')->assertJsonPath('result.score', 1);
    }
}
