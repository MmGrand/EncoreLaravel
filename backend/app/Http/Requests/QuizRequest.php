<?php

namespace App\Http\Requests;

use App\Models\DailyQuizRelease;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class QuizRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $textMode = $this->input('answer_mode') === 'text';

        $existing = $this->route('id') ? $this->user()->quizzes()->find($this->route('id')) : null;
        $limit = max($existing?->reserved_until !== null ? DailyQuizRelease::QUESTION_COUNT : 10, $existing?->questions()->count() ?? 0);

        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'answer_mode' => ['sometimes', 'required', Rule::in(['choice', 'text'])],
            'questions' => ['required', 'array', 'min:1', 'max:'.$limit, 'list'],
            'questions.*.id' => ['sometimes', 'integer', 'min:1', 'distinct'],
            'questions.*.text' => ['required', 'string'],
            'questions.*.audio_path' => ['required_without:questions.*.deezer_track', 'nullable', 'string', 'max:255', 'distinct'],
            'questions.*.deezer_track' => ['sometimes', 'required', 'array:id,artist,artists,title'],
            'questions.*.deezer_track.id' => ['required_with:questions.*.deezer_track', 'integer', 'min:1'],
            'questions.*.deezer_track.artist' => ['required_with:questions.*.deezer_track', 'string', 'max:255'],
            'questions.*.deezer_track.artists' => ['sometimes', 'array', 'list'],
            'questions.*.deezer_track.artists.*' => ['required', 'string', 'max:255'],
            'questions.*.deezer_track.title' => ['required_with:questions.*.deezer_track', 'string', 'max:255'],
            'questions.*.audio_duration_ms' => ['sometimes', 'integer', 'min:0'],
            'questions.*.options' => $textMode ? ['sometimes', 'array', 'size:0'] : ['required', 'array', 'list', 'min:2', 'max:6'],
            'questions.*.options.*.id' => ['sometimes', 'integer', 'min:1', 'distinct'],
            'questions.*.options.*.text' => ['required', 'string', 'max:255'],
            'questions.*.options.*.is_correct' => ['required', 'boolean'],
            'questions.*.text_answer' => $textMode
                ? ['required', 'array:artist,song_title,alternatives,excluded']
                : ['missing'],
            'questions.*.text_answer.artist' => ['required_if:answer_mode,text', 'string', 'max:255', 'regex:/\S/u', 'not_regex:/\x00/'],
            'questions.*.text_answer.song_title' => ['required_if:answer_mode,text', 'string', 'max:255', 'regex:/\S/u', 'not_regex:/\x00/'],
            'questions.*.text_answer.alternatives' => ['sometimes', 'array', 'list', 'max:20'],
            'questions.*.text_answer.alternatives.*' => ['required', 'string', 'max:255', 'regex:/\S/u', 'not_regex:/\x00/'],
            'questions.*.text_answer.excluded' => ['sometimes', 'array', 'list', 'max:20'],
            'questions.*.text_answer.excluded.*' => ['required', 'string', 'max:255', 'regex:/\S/u', 'not_regex:/\x00/'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $questions = $this->input('questions');
                if ($this->input('answer_mode') === 'text' || ! is_array($questions)) {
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
