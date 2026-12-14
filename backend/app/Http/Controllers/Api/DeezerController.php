<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Deezer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DeezerController extends Controller
{
    public function search(Request $request, Deezer $deezer): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'min:2', 'max:150']]);

        return response()->json(['data' => $deezer->search($data['q'])]);
    }

    public function preview(int $track, Deezer $deezer): JsonResponse
    {
        $data = $deezer->track($track);
        abort_unless(is_string($data['title']) && trim($data['title']) !== ''
            && is_string($data['artist']) && trim($data['artist']) !== '', 422, 'У записи нет названия или исполнителя.');

        return response()->json($data)->header('Cache-Control', 'no-store');
    }
}
