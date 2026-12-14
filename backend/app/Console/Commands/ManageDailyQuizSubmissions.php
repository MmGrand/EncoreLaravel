<?php

namespace App\Console\Commands;

use App\Models\DailyQuizSubmission;
use App\Services\DailyQuizSubmissions;
use DomainException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\Console\Formatter\OutputFormatter;

#[Signature('daily-quizzes:submissions {action=list : list, show, schedule или reject} {id? : ID заявки} {date? : Дата YYYY-MM-DD}')]
#[Description('Просмотреть, назначить или отклонить заявки на выпуск сообщества')]
class ManageDailyQuizSubmissions extends Command
{
    public function handle(DailyQuizSubmissions $submissions): int
    {
        $action = $this->argument('action');
        if ($action === 'list') {
            $pending = DailyQuizSubmission::query()->whereNull('rejected_at')->whereDoesntHave('release')
                ->with('quiz.user:id,name')->orderBy('id')->get();
            $this->table(['Заявка', 'Квиз', 'Автор'], $pending->map(fn (DailyQuizSubmission $submission) => [
                $submission->id, OutputFormatter::escape($submission->quiz->title), OutputFormatter::escape($submission->quiz->user->name),
            ]));

            return self::SUCCESS;
        }

        $data = Validator::make($this->arguments(), [
            'action' => 'in:show,schedule,reject',
            'id' => 'required|integer|min:1',
            'date' => 'nullable|required_if:action,schedule|date_format:Y-m-d',
        ]);
        if ($data->fails()) {
            $this->error('Укажите show, schedule или reject, ID заявки и дату выпуска (YYYY-MM-DD) для schedule.');

            return self::INVALID;
        }

        $submission = DailyQuizSubmission::query()->find($this->argument('id'));
        if ($submission === null) {
            $this->error('Заявка не найдена.');

            return self::FAILURE;
        }

        try {
            if ($action === 'show') {
                $this->showSubmission($submission);
            } elseif ($action === 'reject') {
                $submissions->reject($submission);
                $this->info('Заявка отклонена.');
            } else {
                $release = $submissions->schedule($submission, $this->argument('date'));
                $this->info('Выпуск назначен. ID квиза: '.$release->quiz_id);
            }
        } catch (DomainException|UniqueConstraintViolationException $exception) {
            $this->error($exception instanceof DomainException ? $exception->getMessage() : 'Дата или заявка уже занята.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function showSubmission(DailyQuizSubmission $submission): void
    {
        $quiz = $submission->quiz->load('user:id,name', 'questions.options');
        $this->line(OutputFormatter::escape(sprintf('Квиз №%d: %s (%s)', $quiz->id, $quiz->title, $quiz->user->name)));
        $this->line(OutputFormatter::escape($quiz->description ?? ''));
        foreach ($quiz->questions as $question) {
            $answer = $question->text_answer['artist'] ?? $question->options->firstWhere('is_correct', true)?->text;
            $audio = $question->deezer_track['id'] ?? $question->audio_path;
            $this->line(OutputFormatter::escape(sprintf('%d. %s | Ответ: %s | Аудио: %s', $question->position + 1, $question->text, $answer, $audio)));
        }
    }
}
