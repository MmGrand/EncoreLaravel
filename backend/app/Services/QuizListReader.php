<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;

class QuizListReader
{
    /**
     * @param  array{search?: string|null, sort?: string, page?: int|string}  $data
     */
    public function paginate(User $user, array $data): LengthAwarePaginator
    {
        $query = $user->quizzes();
        $search = trim($data['search'] ?? '');
        if ($search !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);
            $query->whereRaw("title ILIKE ? ESCAPE '!'", ["%{$escaped}%"]);
        }

        [$column, $direction] = match ($data['sort'] ?? 'newest') {
            'oldest' => ['created_at', 'asc'],
            'title_asc' => ['title', 'asc'],
            'title_desc' => ['title', 'desc'],
            default => ['created_at', 'desc'],
        };

        return $query->orderBy($column, $direction)->orderBy('id', $direction)->paginate(10);
    }
}
