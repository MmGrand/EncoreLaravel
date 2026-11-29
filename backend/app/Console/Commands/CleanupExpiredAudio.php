<?php

namespace App\Console\Commands;

use App\Models\AudioUploadIntent;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class CleanupExpiredAudio extends Command
{
    protected $signature = 'audio:cleanup';

    protected $description = 'Delete expired, unattached audio uploads older than 24 hours';

    public function handle(): int
    {
        $disk = Storage::disk('s3');
        $now = now();
        $cutoff = $now->copy()->subDay();

        AudioUploadIntent::query()
            ->whereNull('attached_at')
            ->where('expires_at', '<=', $now)
            ->where('created_at', '<=', $cutoff)
            ->chunkById(100, function ($intents) use ($disk, $now, $cutoff): void {
                foreach ($intents as $intent) {
                    DB::transaction(function () use ($disk, $intent, $now, $cutoff): void {
                        $current = AudioUploadIntent::query()
                            ->whereKey($intent->getKey())
                            ->whereNull('attached_at')
                            ->where('expires_at', '<=', $now)
                            ->where('created_at', '<=', $cutoff)
                            ->lockForUpdate()
                            ->first();

                        if ($current === null) {
                            return;
                        }

                        if (! $disk->delete($current->object_key)) {
                            throw new RuntimeException("Failed to delete audio object [{$current->object_key}].");
                        }

                        $current->delete();
                    });
                }
            });

        DB::table('audio_deletions')
            ->where('available_at', '<=', $now)
            ->orderBy('id')
            ->chunkById(100, function ($deletions) use ($disk, $now): void {
                foreach ($deletions as $deletion) {
                    DB::transaction(function () use ($disk, $deletion, $now): void {
                        $current = DB::table('audio_deletions')
                            ->where('id', $deletion->id)
                            ->where('available_at', '<=', $now)
                            ->lockForUpdate()
                            ->first();
                        if ($current === null) {
                            return;
                        }
                        if (! $disk->delete($current->object_key)) {
                            throw new RuntimeException("Failed to delete audio object [{$current->object_key}].");
                        }
                        AudioUploadIntent::query()
                            ->where('object_key', $current->object_key)
                            ->whereNotNull('attached_at')
                            ->delete();
                        DB::table('audio_deletions')->where('id', $current->id)->delete();
                    });
                }
            });

        return self::SUCCESS;
    }
}
