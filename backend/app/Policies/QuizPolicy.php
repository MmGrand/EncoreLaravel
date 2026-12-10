<?php

namespace App\Policies;

use App\Models\Quiz;
use App\Models\User;

class QuizPolicy
{
    public function view(User $user, Quiz $quiz): bool
    {
        return $quiz->user_id === $user->id;
    }

    public function play(User $user, Quiz $quiz): bool
    {
        return $this->view($user, $quiz)
            || ($quiz->is_published && $quiz->publication_mode !== Quiz::PUBLICATION_GUEST);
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
