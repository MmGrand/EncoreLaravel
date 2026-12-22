<?php

namespace App\Services;

use App\Models\Quiz;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class QuizListReader
{
    /**
     * @param  array{search?: string|null, sort?: string, page?: int|string}  $data
     */
    public function paginate(User $user, array $data): LengthAwarePaginator
    {
        return $this->paginateQuery(
            Quiz::query()->whereBelongsTo($user)->where(fn ($query) => $query->whereDoesntHave('dailyRelease')->orWhereNotNull('reserved_until')),
            $data
        );
    }

    /**
     * @param  array{search?: string|null, sort?: string, page?: int|string}  $data
     */
    public function paginatePublished(array $data, ?int $viewerId = null): LengthAwarePaginator
    {
        return $this->paginateQuery(
            Quiz::query()->with('user:id,name,is_profile_public')->where('is_published', true)->whereDoesntHave('dailyRelease')
                ->when($viewerId !== null, fn (Builder $query) => $query->withExists(['attempts as has_result' => fn (Builder $attempts) => $attempts->where('user_id', $viewerId)])),
            $data
        );
    }

    /**
     * @param  array{search?: string|null, sort?: string, page?: int|string}  $data
     */
    private function paginateQuery(Builder $query, array $data): LengthAwarePaginator
    {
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
