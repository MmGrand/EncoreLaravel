<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'bio' => ['sometimes', 'nullable', 'string', 'max:280'],
            'favorite_artist' => ['sometimes', 'nullable', 'string', 'max:100'],
            'favorite_genres' => ['sometimes', 'array', 'list', 'max:3'],
            'favorite_genres.*' => ['required', 'string', 'distinct', Rule::in([
                'pop', 'rock', 'hip-hop', 'electronic', 'indie', 'jazz', 'classical', 'metal', 'folk', 'soundtracks',
            ])],
            'profile_theme' => ['sometimes', 'required', 'string', Rule::in(['violet', 'mint', 'sunset', 'blue'])],
            'avatar_key' => ['sometimes', 'nullable', 'string', Rule::in(['vinyl', 'cassette', 'headphones', 'microphone', 'synth', 'speaker'])],
            'is_profile_public' => ['sometimes', 'boolean:strict'],
        ];
    }
}
