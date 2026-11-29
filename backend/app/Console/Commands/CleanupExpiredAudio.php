<?php

namespace App\Console\Commands;

use App\Models\AudioUploadIntent;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class CleanupExpiredAudio extends Command
{
    protected $signature = 'audio:cleanup';

    protected $description = 'Delete expired or unverified audio upload objects';

    public function handle(): int
    {
        $disk = Storage::disk('s3');
        $intents = AudioUploadIntent::query()
            ->where('expires_at', '<', now()->subDay())
            ->get();

        foreach ($intents as $intent) {
            $disk->delete($intent->object_key);
            $intent->delete();
        }

        return self::SUCCESS;
    }
}
