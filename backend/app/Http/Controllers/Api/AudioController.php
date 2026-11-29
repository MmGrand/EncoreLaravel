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
        return response()->json(['message' => 'Audio playback is unavailable until it is attached to a quiz.'], 404);
    }
}
