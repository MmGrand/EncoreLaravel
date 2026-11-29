<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AudioPlaybackUrlRequest;
use App\Http\Requests\AudioUploadUrlRequest;
use App\Http\Resources\AudioUploadResource;
use App\Models\AudioUploadIntent;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AudioController extends Controller
{
    public function uploadUrl(AudioUploadUrlRequest $request): AudioUploadResource
    {
        $data = $request->validated();
        $objectKey = 'audio/'.(string) $request->user()->getKey().'/'.Str::uuid().'.wav';
        $intentExpiresAt = now()->addDay();
        $uploadExpiresAt = now()->addMinutes(5);

        $upload = Storage::disk('s3_upload')->temporaryUploadUrl(
            $objectKey,
            $uploadExpiresAt,
            ['ContentType' => 'audio/wav']
        );

        AudioUploadIntent::create([
            'user_id' => $request->user()->getKey(),
            'object_key' => $objectKey,
            'mime_type' => $data['mime_type'],
            'size_bytes' => $data['size'],
            'expires_at' => $intentExpiresAt,
        ]);

        return new AudioUploadResource([
            'upload_url' => $upload['url'],
            'object_key' => $objectKey,
            'headers' => ['Content-Type' => 'audio/wav'],
            'expires_at' => $uploadExpiresAt->toISOString(),
        ]);
    }

    public function playbackUrl(AudioPlaybackUrlRequest $request): JsonResponse
    {
        $intent = AudioUploadIntent::where('object_key', $request->validated('object_key'))
            ->where('user_id', $request->user()->getKey())
            ->first();

        if (! $intent) {
            return response()->json(['message' => 'Audio object is not available to this user.'], 404);
        }

        if ($intent->expires_at->isPast()) {
            return response()->json(['message' => 'Audio upload intent has expired.'], 410);
        }

        $disk = Storage::disk('s3');

        if (! $disk->exists($intent->object_key)) {
            return response()->json(['message' => 'Audio object was not found.'], 404);
        }

        $metadata = $disk->getMetadata($intent->object_key);
        $size = (int) ($metadata['size'] ?? 0);
        $mimeType = $metadata['mimetype'] ?? $metadata['metadata']['ContentType'] ?? null;

        if ($size !== $intent->size_bytes || $mimeType !== 'audio/wav') {
            $disk->delete($intent->object_key);
            $intent->delete();

            return response()->json(['message' => 'Uploaded audio is invalid.'], 422);
        }

        $stream = $disk->readStream($intent->object_key);
        if (! is_resource($stream)) {
            return response()->json(['message' => 'Uploaded audio could not be read.'], 422);
        }

        $header = fread($stream, 12);
        fclose($stream);

        if (! is_string($header) || substr($header, 0, 4) !== 'RIFF' || substr($header, 8, 4) !== 'WAVE') {
            $disk->delete($intent->object_key);
            $intent->delete();

            return response()->json(['message' => 'Uploaded audio is not a valid WAV file.'], 422);
        }

        $intent->attached_at = now();
        $intent->save();

        return response()->json([
            'playback_url' => $disk->temporaryUrl(
                $intent->object_key,
                now()->addMinutes(5)
            ),
            'expires_at' => now()->addMinutes(5)->toISOString(),
        ]);
    }
}
