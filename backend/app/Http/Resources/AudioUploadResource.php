<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AudioUploadResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'upload_url' => $this['upload_url'],
            'object_key' => $this['object_key'],
            'headers' => $this['headers'],
            'expires_at' => $this['expires_at'],
        ];
    }
}
