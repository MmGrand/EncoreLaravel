<?php

namespace Tests\Feature;

use App\Models\AudioUploadIntent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AudioTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['sanctum.stateful' => ['localhost:5173']]);
        $this->withHeader('Origin', 'http://localhost:5173');
    }

    public function test_upload_url_requires_authentication(): void
    {
        $this->postJson('/api/audio/upload-url', [
            'size' => 1024,
            'mime_type' => 'audio/wav',
        ])->assertUnauthorized();
    }

    public function test_upload_url_validates_wav_limits(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/api/audio/upload-url', [
                'size' => 15728641,
                'mime_type' => 'audio/mpeg',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['size', 'mime_type']);

        $this->assertDatabaseCount('audio_upload_intents', 0);
    }

    public function test_upload_url_creates_owned_intent_and_returns_signed_url(): void
    {
        $user = User::factory()->create();
        $disk = \Mockery::mock();
        $disk->shouldReceive('temporaryUploadUrl')
            ->once()
            ->andReturn(['url' => 'http://minio.test/signed-upload', 'headers' => []]);
        Storage::shouldReceive('disk')->once()->with('s3_upload')->andReturn($disk);

        $response = $this->actingAs($user)
            ->postJson('/api/audio/upload-url', [
                'size' => 1024,
                'mime_type' => 'audio/wav',
            ]);

        $response->assertOk()
            ->assertJsonPath('data.headers.Content-Type', 'audio/wav')
            ->assertJsonPath('data.upload_url', 'http://minio.test/signed-upload');

        $intent = AudioUploadIntent::firstOrFail();
        $this->assertSame($user->id, $intent->user_id);
        $this->assertStringEndsWith('.wav', $intent->object_key);
    }

    public function test_upload_url_uses_browser_accessible_s3_endpoint(): void
    {
        config(['filesystems.disks.s3_upload' => [
            'driver' => 's3',
            'key' => 'test-key',
            'secret' => 'test-secret',
            'region' => 'us-east-1',
            'bucket' => 'test-bucket',
            'endpoint' => 'http://localhost:9000',
            'use_path_style_endpoint' => true,
        ]]);
        Storage::forgetDisk('s3_upload');

        $response = $this->actingAs(User::factory()->create())
            ->postJson('/api/audio/upload-url', [
                'size' => 1024,
                'mime_type' => 'audio/wav',
            ])->assertOk()
            ->assertJsonPath('data.headers.Content-Type', 'audio/wav');

        $url = $response->json('data.upload_url');
        $this->assertIsString($url);
        $this->assertStringStartsWith('http://localhost:9000/test-bucket/', $url);
        $this->assertStringContainsString('X-Amz-Signature=', $url);
    }

    public function test_failed_url_signing_does_not_create_an_upload_intent(): void
    {
        $disk = \Mockery::mock();
        $disk->shouldReceive('temporaryUploadUrl')
            ->once()
            ->andThrow(new \InvalidArgumentException('Cannot sign upload URL'));
        Storage::shouldReceive('disk')->once()->with('s3_upload')->andReturn($disk);

        $this->actingAs(User::factory()->create())
            ->postJson('/api/audio/upload-url', [
                'size' => 1024,
                'mime_type' => 'audio/wav',
            ])->assertInternalServerError();

        $this->assertDatabaseCount('audio_upload_intents', 0);
    }

    public function test_playback_url_rejects_another_users_object_key(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        AudioUploadIntent::create([
            'user_id' => $owner->id,
            'object_key' => 'audio/owner/private.wav',
            'mime_type' => 'audio/wav',
            'size_bytes' => 1024,
            'expires_at' => now()->addMinutes(5),
        ]);

        $this->actingAs($otherUser)
            ->postJson('/api/audio/playback-url', [
                'object_key' => 'audio/owner/private.wav',
            ])
            ->assertNotFound();
    }

    public function test_playback_url_does_not_expose_an_unattached_upload_to_its_owner(): void
    {
        $owner = User::factory()->create();
        $intent = AudioUploadIntent::create([
            'user_id' => $owner->id,
            'object_key' => 'audio/owner/unattached.wav',
            'mime_type' => 'audio/wav',
            'size_bytes' => 1024,
            'expires_at' => now()->addDay(),
        ]);

        $this->actingAs($owner)
            ->postJson('/api/audio/playback-url', ['object_key' => $intent->object_key])
            ->assertNotFound()
            ->assertJsonMissingPath('playback_url');

        $this->assertNull($intent->fresh()->attached_at);
    }

    public function test_cleanup_deletes_only_expired_unattached_uploads_at_least_24_hours_old(): void
    {
        $this->freezeTime();
        Storage::fake('s3');
        $owner = User::factory()->create();
        $makeIntent = function (string $key, int $ageHours, bool $attached, bool $expired = true) use ($owner): AudioUploadIntent {
            $intent = AudioUploadIntent::create([
                'user_id' => $owner->id,
                'object_key' => $key,
                'mime_type' => 'audio/wav',
                'size_bytes' => 12,
                'expires_at' => $expired ? now()->subMinute() : now()->addHour(),
                'attached_at' => $attached ? now()->subHours(2) : null,
            ]);
            $intent->created_at = now()->subHours($ageHours);
            $intent->save();
            Storage::disk('s3')->put($key, 'test');

            return $intent;
        };

        $expired = $makeIntent('audio/expired.wav', 24, false);
        $fresh = $makeIntent('audio/fresh.wav', 23, false);
        $attached = $makeIntent('audio/attached.wav', 48, true);
        $unexpired = $makeIntent('audio/unexpired.wav', 48, false, false);

        $this->artisan('audio:cleanup')->assertSuccessful();

        Storage::disk('s3')->assertMissing($expired->object_key);
        $this->assertDatabaseMissing('audio_upload_intents', ['id' => $expired->id]);
        foreach ([$fresh, $attached, $unexpired] as $intent) {
            Storage::disk('s3')->assertExists($intent->object_key);
            $this->assertDatabaseHas('audio_upload_intents', ['id' => $intent->id]);
        }
    }

    public function test_cleanup_preserves_intent_if_storage_deletion_fails(): void
    {
        $intent = AudioUploadIntent::create([
            'user_id' => User::factory()->create()->id,
            'object_key' => 'audio/failed-delete.wav',
            'mime_type' => 'audio/wav',
            'size_bytes' => 12,
            'expires_at' => now()->subDay(),
        ]);
        $intent->created_at = now()->subDays(2);
        $intent->save();

        $disk = \Mockery::mock();
        $disk->shouldReceive('delete')->once()->with($intent->object_key)->andReturnFalse();
        Storage::shouldReceive('disk')->once()->with('s3')->andReturn($disk);

        try {
            $this->artisan('audio:cleanup')->run();
            $this->fail('Cleanup should report the failed storage deletion.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('Failed to delete audio object', $exception->getMessage());
        }

        $this->assertDatabaseHas('audio_upload_intents', ['id' => $intent->id]);
    }
}
