<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class QuizResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'answer_mode' => $this->answer_mode,
            'is_published' => $this->is_published,
            'publication_mode' => $this->publication_mode ?? ($this->is_published ? 'ranked' : null),
            'questions_locked' => $this->questions_locked_at !== null,
            'reserved_date' => $this->reserved_date,
            'reserved_until' => $this->reserved_until,
            'creator_name' => $this->whenLoaded('user', fn () => $this->user->name),
            'creator_profile_id' => $this->whenLoaded('user', fn () => $this->user->is_profile_public ? $this->user->id : null),
            'has_result' => $this->whenHas('has_result'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'questions' => $this->whenLoaded('questions', fn () => $this->questions->map(fn ($question) => [
                'id' => $question->id,
                'text' => $question->text,
                'audio_path' => $question->audio_path,
                ...($question->deezer_track ? ['deezer_track' => $question->deezer_track] : []),
                'audio_duration_ms' => $question->audio_duration_ms,
                'position' => $question->position,
                ...($question->text_answer === null ? [] : ['text_answer' => $question->text_answer]),
                'options' => $question->options->map(fn ($option) => [
                    'id' => $option->id,
                    'text' => $option->text,
                    'is_correct' => $option->is_correct,
                    'position' => $option->position,
                ]),
            ])),
        ];
    }
}
