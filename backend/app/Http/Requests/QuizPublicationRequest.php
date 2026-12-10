<?php

namespace App\Http\Requests;

use App\Models\Quiz;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
            'publication_mode' => ['sometimes', 'required', Rule::in([Quiz::PUBLICATION_RANKED, Quiz::PUBLICATION_GUEST])],
        ];
    }
}
