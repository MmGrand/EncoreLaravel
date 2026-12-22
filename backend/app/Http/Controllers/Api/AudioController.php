<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AudioPlaybackUrlRequest;
use App\Http\Requests\AudioUploadUrlRequest;
use App\Http\Resources\AudioUploadResource;
use App\Models\AudioUploadIntent;
use App\Models\Question;
use App\Services\Deezer;
use App\Services\RankedQuizPlay;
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

    public function playbackUrl(AudioPlaybackUrlRequest $request, RankedQuizPlay $play, Deezer $deezer): JsonResponse
    {
        $key = $request->validated()['object_key'];
        $question = Question::query()->with('quiz')
            ->where('audio_path', $key)
            ->whereHas('quiz', fn ($query) => $query
                ->where(fn ($query) => $query
                    ->where('user_id', $request->user()->id)
                    ->orWhere('is_published', true)))
            ->first();
        abort_if($question === null || ! $play->canListen($request->user(), $question), 404);

        return response()->json([
            'playback_url' => $question->deezer_track
                ? $deezer->playback($question->deezer_track['id'])
                : Storage::disk('s3_upload')->temporaryUrl($key, now()->addMinutes(5)),
        ]);
    }
}
