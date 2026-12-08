<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\QuizPublicationRequest;
use App\Http\Resources\QuizResource;
use Illuminate\Support\Facades\Gate;

class QuizPublicationController extends Controller
{
    public function update(QuizPublicationRequest $request, int $id): QuizResource
    {
        $quiz = $request->user()->quizzes()->findOrFail($id);
        Gate::authorize('update', $quiz);
        $quiz->is_published = $request->validated()['published'];
        $quiz->saveOrFail();

        return new QuizResource($quiz);
    }
}
