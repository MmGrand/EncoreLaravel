<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateProfileRequest;
use App\Http\Resources\ProfileResource;
use App\Models\User;
use App\Services\ProfileReader;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function own(Request $request, ProfileReader $reader): ProfileResource
    {
        return new ProfileResource($reader->get($request->user()));
    }

    public function update(UpdateProfileRequest $request, ProfileReader $reader): ProfileResource
    {
        $user = $request->user();
        $user->update($request->validated());

        return new ProfileResource($reader->get($user->refresh()));
    }

    public function show(string $id, ProfileReader $reader): ProfileResource
    {
        $profileId = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $user = $profileId === false ? null : User::query()->where('is_profile_public', true)->find($profileId);
        abort_if($user === null, 404, 'Профиль недоступен.');

        return new ProfileResource($reader->get($user));
    }
}
