<?php

namespace App\Console\Commands;

use App\Models\DailyQuizRelease;
use App\Models\User;
use App\Services\DailyQuizGenerator;
use DomainException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

#[Signature('daily-quizzes:generate')]
#[Description('Заполнить автоматические слоты на сегодня и два следующих дня')]
class GenerateDailyQuizzes extends Command
{
    public function handle(DailyQuizGenerator $generator): int
    {
        $owner = User::query()->find((int) config('daily-quizzes.owner_id'));
        if ($owner === null || ! config('services.deezer.enabled')) {
            $this->error('Укажите технического владельца выпусков и включите Deezer.');

            return self::FAILURE;
        }

        $today = DailyQuizRelease::today();
        $status = self::SUCCESS;
        for ($offset = 0; $offset < 3; $offset++) {
            $date = $today->copy()->addDays($offset)->toDateString();
            try {
                $generator->generate($date, $owner);
            } catch (DomainException|HttpExceptionInterface $exception) {
                Log::warning('Не удалось подготовить автоматический квиз.', [
                    'date' => $date,
                    'reason' => $exception->getMessage(),
                ]);
                $this->error($date.' — '.$exception->getMessage());
                $status = self::FAILURE;
                if ($exception instanceof HttpExceptionInterface && $exception->getStatusCode() === 429) {
                    break;
                }
            }
        }

        return $status;
    }
}
