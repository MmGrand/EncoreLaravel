<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\QuizPublicationRequest;
use App\Http\Resources\QuizResource;
use App\Models\Quiz;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class QuizPublicationController extends Controller
{
    public function update(QuizPublicationRequest $request, int $id): QuizResource
    {
        $data = $request->validated();
        $quiz = DB::transaction(function () use ($request, $id, $data): Quiz {
            $quiz = $request->user()->quizzes()->lockForUpdate()->findOrFail($id);
            Gate::authorize('update', $quiz);

            $mode = $quiz->publication_mode
                ?? ($quiz->is_published || $quiz->questions_locked_at !== null ? Quiz::PUBLICATION_RANKED : null);
            $requested = $data['publication_mode'] ?? null;
            abort_if($mode !== null && $requested !== null && $mode !== $requested, 409, 'Режим уже опубликованного квиза нельзя изменить.');

            abort_if($quiz->reserved_until !== null || ($mode === null && $requested === Quiz::PUBLICATION_RANKED), 422, 'Рейтинговые квизы публикуются через календарь.');
            abort_if($data['published'] && ! $quiz->legacy_publication && $quiz->questions()->count() !== 10, 422, 'Для публикации нужно ровно 10 вопросов.');
            $quiz->is_published = $data['published'];
            $quiz->publication_mode = $mode ?? ($quiz->is_published ? ($requested ?? Quiz::PUBLICATION_GUEST) : null);
            $quiz->saveOrFail();

            return $quiz;
        });

        return new QuizResource($quiz);
    }
}
