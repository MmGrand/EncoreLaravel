<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class QuizQuestionAnswerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'option_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'answer_text' => ['sometimes', 'nullable', 'string', 'max:255', 'not_regex:/\x00/'],
        ];
    }
}
