<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class QuizAttemptRequest extends FormRequest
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
            'idempotency_key' => ['sometimes', 'required', 'uuid'],
            'answers' => ['required', 'array', 'list', 'min:1'],
            'answers.*' => ['required', 'array:question_id,option_id,answer_text'],
            'answers.*.question_id' => ['required', 'integer', 'min:1', 'distinct'],
            'answers.*.option_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'answers.*.answer_text' => ['sometimes', 'nullable', 'string', 'max:255', 'not_regex:/\x00/'],
        ];
    }
}
