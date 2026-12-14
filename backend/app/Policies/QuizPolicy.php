<?php

namespace App\Policies;

use App\Models\Quiz;
use App\Models\User;

class QuizPolicy
{
    public function view(User $user, Quiz $quiz): bool
    {
        return $quiz->user_id === $user->id && $quiz->dailyRelease === null;
    }

    public function play(User $user, Quiz $quiz): bool
    {
        if ($quiz->dailyRelease !== null) {
            return $quiz->dailyRelease->isOpen();
        }

        return $quiz->user_id === $user->id
            || ($quiz->is_published && $quiz->publication_mode !== Quiz::PUBLICATION_GUEST);
    }

    public function viewAttempts(User $user, Quiz $quiz): bool
    {
        return $quiz->user_id === $user->id && $this->play($user, $quiz);
    }

    public function update(User $user, Quiz $quiz): bool
    {
        return $this->view($user, $quiz);
    }

    public function delete(User $user, Quiz $quiz): bool
    {
        return $this->view($user, $quiz);
    }
}
