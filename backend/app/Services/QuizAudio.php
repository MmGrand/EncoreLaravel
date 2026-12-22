<?php

namespace App\Services;

use App\Models\AudioUploadIntent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class QuizAudio
{
    public const FRAGMENT_SECONDS = 30;

    public function reserve(): string
    {
        $key = 'quiz-audio/'.Str::uuid().'.wav';
        DB::table('audio_deletions')->insert([
            'object_key' => $key,
            'available_at' => now()->addDay(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $key;
    }

    public function attach(int $userId, string $source, string $destination, string $field): int
    {
        DB::table('audio_deletions')->where('object_key', $destination)->lockForUpdate()->firstOrFail();
        $intent = AudioUploadIntent::query()
            ->where('user_id', $userId)
            ->where('object_key', $source)
            ->whereNull('attached_at')
            ->where('expires_at', '>', now())
            ->lockForUpdate()
            ->first();

        if ($intent === null) {
            throw ValidationException::withMessages([$field => 'Аудиозагрузка недоступна или срок её действия истёк.']);
        }

        $disk = Storage::disk('s3');
        if (! $disk->exists($source)) {
            throw ValidationException::withMessages([$field => 'Аудиофайл не найден.']);
        }
        if (! $disk->copy($source, $destination)) {
            throw new RuntimeException('Не удалось скопировать аудиофайл.');
        }
        if ($disk->size($destination) !== $intent->size_bytes || $disk->mimeType($destination) !== 'audio/wav') {
            throw ValidationException::withMessages([$field => 'Размер или тип аудиофайла не совпадает с заявленным.']);
        }
        $data = $disk->get($destination);
        $duration = is_string($data) ? $this->duration($data) : null;
        if ($duration === null) {
            throw ValidationException::withMessages([$field => 'Аудиофайл повреждён или его длительность не равна '.self::FRAGMENT_SECONDS.' секундам.']);
        }

        $intent->update(['attached_at' => now()]);
        $this->scheduleDeletion($source, now()->addMinutes(6));
        DB::table('audio_deletions')->where('object_key', $destination)->delete();

        return $duration;
    }

    public function scheduleDeletion(string $key, mixed $availableAt = null): void
    {
        DB::table('audio_deletions')->updateOrInsert(
            ['object_key' => $key],
            ['available_at' => $availableAt ?? now(), 'updated_at' => now(), 'created_at' => now()],
        );
    }

    private function duration(string $wav): ?int
    {
        $length = strlen($wav);
        if ($length < 44 || $length > 15728640 || substr($wav, 0, 4) !== 'RIFF'
            || substr($wav, 8, 8) !== 'WAVEfmt ' || substr($wav, 36, 4) !== 'data') {
            return null;
        }
        $header = unpack('Vriff/Vfmt/vformat/vchannels/Vrate/Vbyte_rate/valign/vbits/Vdata', substr($wav, 4, 4).substr($wav, 16, 20).substr($wav, 40, 4));
        if ($header === false || $header['riff'] !== $length - 8 || $header['fmt'] !== 16
            || $header['format'] !== 1 || ! in_array($header['channels'], [1, 2], true)
            || $header['bits'] !== 16 || $header['rate'] < 1
            || $header['align'] !== $header['channels'] * 2
            || $header['byte_rate'] !== $header['rate'] * $header['align']
            || $header['data'] !== $length - 44 || $header['data'] === 0
            || $header['data'] % $header['align'] !== 0
            || $header['data'] !== $header['byte_rate'] * self::FRAGMENT_SECONDS) {
            return null;
        }

        return (int) ceil($header['data'] * 1000 / $header['byte_rate']);
    }
}
