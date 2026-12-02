<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AudioPlaybackUrlRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'object_key' => ['required', 'string', 'max:1024'],
        ];
    }
}
