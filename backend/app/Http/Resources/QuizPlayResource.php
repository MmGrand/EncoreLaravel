<?php

namespace App\Http\Resources;

use App\Models\Question;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class QuizPlayResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $ranked = $this->user_id !== $request->user()?->id
            && ! $this->attempts()->where('user_id', $request->user()?->id)->exists();

        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'is_published' => $this->is_published,
            'is_owner' => $this->user_id === $request->user()?->id,
            'ranked' => $ranked,
            'questions' => $ranked ? [] : $this->whenLoaded('questions', fn () => $this->questions->map(self::question(...))),
        ];
    }

    public static function question(Question $question): array
    {
        return [
            'id' => $question->id,
            'text' => $question->text,
            'audio_path' => $question->audio_path,
            'audio_duration_ms' => $question->audio_duration_ms,
            'position' => $question->position,
            ...($question->text_answer === null ? [] : ['answer_mode' => 'text']),
            'options' => $question->options->map(fn ($option) => [
                'id' => $option->id,
                'text' => $option->text,
                'position' => $option->position,
            ])->values(),
        ];
    }
}
