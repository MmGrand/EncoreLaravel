<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class QuizRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'questions' => ['required', 'array', 'min:1', 'list'],
            'questions.*.id' => ['sometimes', 'integer', 'min:1', 'distinct'],
            'questions.*.text' => ['required', 'string'],
            'questions.*.audio_path' => ['required', 'string', 'max:255', 'distinct'],
            'questions.*.audio_duration_ms' => ['sometimes', 'integer', 'min:0'],
            'questions.*.options' => ['required', 'array', 'list', 'min:2', 'max:6'],
            'questions.*.options.*.id' => ['sometimes', 'integer', 'min:1', 'distinct'],
            'questions.*.options.*.text' => ['required', 'string', 'max:255'],
            'questions.*.options.*.is_correct' => ['required', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $questions = $this->input('questions');
                if (! is_array($questions)) {
                    return;
                }
                foreach ($questions as $index => $question) {
                    if (! is_array($question) || ! isset($question['options']) || ! is_array($question['options'])) {
                        continue;
                    }

                    $correct = collect($question['options'])->filter(
                        fn ($option) => is_array($option) && in_array($option['is_correct'] ?? null, [true, 1, '1'], true)
                    )->count();
                    if ($correct !== 1) {
                        $validator->errors()->add("questions.{$index}.options", 'Выберите ровно один правильный ответ.');
                    }
                }
            },
        ];
    }
}
