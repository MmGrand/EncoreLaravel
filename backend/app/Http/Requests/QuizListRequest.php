<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class QuizListRequest extends FormRequest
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
            'search' => ['nullable', 'string', 'max:255'],
            'sort' => ['sometimes', 'required', 'in:newest,oldest,title_asc,title_desc'],
            'page' => ['sometimes', 'required', 'integer', 'min:1'],
        ];
    }
}
