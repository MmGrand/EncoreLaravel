<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AudioUploadUrlRequest extends FormRequest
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
            'size' => ['required', 'integer', 'min:1', 'max:15728640'],
            'mime_type' => ['required', 'string', 'in:audio/wav'],
        ];
    }
}
