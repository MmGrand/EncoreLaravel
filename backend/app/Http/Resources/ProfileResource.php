<?php

namespace App\Http\Resources;

use App\Models\Quiz;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProfileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $this->resource['user'];

        return [
            'id' => $user->id,
            'name' => $user->name,
            'bio' => $user->bio,
            'favorite_artist' => $user->favorite_artist,
            'favorite_genres' => $user->favorite_genres ?? [],
            'profile_theme' => $user->profile_theme,
            'avatar_key' => $user->avatar_key,
            'is_profile_public' => $user->is_profile_public,
            'statistics' => $this->resource['statistics'],
            'quizzes' => $this->resource['quizzes']->map(fn (Quiz $quiz): array => [
                'id' => $quiz->id,
                'title' => $quiz->title,
                'publication_mode' => $quiz->publication_mode ?? Quiz::PUBLICATION_RANKED,
            ]),
        ];
    }

    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->headers->set('Cache-Control', 'private, no-store');
    }
}
