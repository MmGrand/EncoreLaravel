<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class QuizPublicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'published' => ['required', 'boolean'],
        ];
    }
}
