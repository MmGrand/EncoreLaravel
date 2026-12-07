<?php

namespace Tests\Support;

use App\Models\User;
use Tests\TestCase;

class QuizAttemptWorkerTest extends TestCase
{
    public function test_returns_expected_attempt_result(): void
    {
        $fixture = getenv('QUIZ_ATTEMPT_WORKER_DATA');
        if ($fixture === false) {
            $this->markTestSkipped('This worker is started by QuizAttemptConcurrencyTest.');
        }
        $data = json_decode($fixture, true, flags: JSON_THROW_ON_ERROR);

        $this->actingAs(User::findOrFail($data['user_id']))
            ->postJson('/api/quizzes/'.$data['quiz_id'].'/attempts', $data['payload'])
            ->assertOk()
            ->assertExactJson($data['expected']);
    }
}
