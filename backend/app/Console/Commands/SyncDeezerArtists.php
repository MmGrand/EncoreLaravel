<?php

namespace App\Console\Commands;

use App\Models\Question;
use App\Services\Deezer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

#[Signature('deezer:sync-artists')]
#[Description('Добавить данные о соисполнителях в ранее сохранённые вопросы Deezer')]
class SyncDeezerArtists extends Command
{
    public function handle(Deezer $deezer): int
    {
        if (! config('services.deezer.enabled')) {
            $this->error('Интеграция Deezer отключена.');

            return self::FAILURE;
        }

        $updated = 0;
        $unavailable = 0;
        $questions = Question::query()->whereNotNull('deezer_track')->whereNull('deezer_track->artists')
            ->whereNotNull('text_answer')->lazyById(100);
        foreach ($questions as $question) {
            $id = (int) $question->deezer_track['id'];
            try {
                $artists = $deezer->trackArtists($id);
            } catch (HttpExceptionInterface $exception) {
                if ($exception->getStatusCode() === 422) {
                    $unavailable++;

                    continue;
                }

                $this->error("Вопросов обновлено: $updated. ".$exception->getMessage());

                return self::FAILURE;
            }

            if ($artists === []) {
                $unavailable++;

                continue;
            }

            $updated += (int) DB::transaction(function () use ($question, $id, $artists): bool {
                $current = Question::query()->lockForUpdate()->find($question->id);
                $track = $current?->deezer_track;
                if ($track === null || (int) $track['id'] !== $id || isset($track['artists']) || $current->text_answer === null) {
                    return false;
                }

                return $current->update(['deezer_track' => [...$track, 'artists' => $artists]]);
            });
        }

        $this->info("Вопросов обновлено: $updated. Записей без данных Deezer: $unavailable.");

        return self::SUCCESS;
    }
}
