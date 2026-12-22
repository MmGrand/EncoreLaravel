<?php

use App\Http\Controllers\Api\AudioController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DailyCalendarController;
use App\Http\Controllers\Api\DailyQuizController;
use App\Http\Controllers\Api\DeezerController;
use App\Http\Controllers\Api\GuestQuizPlayController;
use App\Http\Controllers\Api\MyQuizAttemptController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\QuizCatalogController;
use App\Http\Controllers\Api\QuizController;
use App\Http\Controllers\Api\QuizPublicationController;
use App\Http\Controllers\Api\RankedQuizPlayController;
use App\Http\Controllers\Api\StatisticsController;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/catalog/quizzes', [QuizCatalogController::class, 'index']);
Route::get('/daily-quizzes/today', [DailyQuizController::class, 'today']);

Route::middleware('throttle:auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
});

Route::prefix('/quizzes/{guestQuiz}/guest-play')->middleware('throttle:guest-play')->scopeBindings()->group(function () {
    Route::get('/', [GuestQuizPlayController::class, 'show'])->whereNumber('guestQuiz');
    Route::get('/questions/{question}/audio', [GuestQuizPlayController::class, 'audio'])->whereNumber(['guestQuiz', 'question']);
    Route::post('/questions/{question}/answer', [GuestQuizPlayController::class, 'answer'])->whereNumber(['guestQuiz', 'question']);
    Route::post('/result', [GuestQuizPlayController::class, 'result'])->whereNumber('guestQuiz');
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/profile', [ProfileController::class, 'own']);
    Route::patch('/profile', [ProfileController::class, 'update']);
    Route::get('/profiles/{id}', [ProfileController::class, 'show'])->whereNumber('id');
    Route::get('/statistics', [StatisticsController::class, 'show']);
    Route::get('/my/attempts', [MyQuizAttemptController::class, 'index']);
    Route::apiResource('quizzes', QuizController::class)->except(['update', 'show', 'destroy']);
    Route::put('/quizzes/{id}/publication', [QuizPublicationController::class, 'update']);
    Route::get('/daily-quizzes/calendar', [DailyCalendarController::class, 'index']);
    Route::post('/daily-quizzes/reservations', [DailyCalendarController::class, 'reserve']);
    Route::delete('/quizzes/{id}/reservation', [DailyCalendarController::class, 'release']);
    Route::put('/quizzes/{id}/schedule', [DailyCalendarController::class, 'schedule']);
    Route::get('/quizzes/{id}/play', [QuizController::class, 'play']);
    Route::get('/quizzes/{id}/ranked-play', [RankedQuizPlayController::class, 'show']);
    Route::post('/quizzes/{id}/ranked-play/questions', [RankedQuizPlayController::class, 'start']);
    Route::post('/quizzes/{id}/ranked-play/questions/{questionId}/answer', [RankedQuizPlayController::class, 'answer']);
    Route::get('/quizzes/{id}/leaderboard', [RankedQuizPlayController::class, 'leaderboard']);
    Route::get('/quizzes/{id}/attempts', [QuizController::class, 'attempts']);
    Route::post('/quizzes/{id}/attempts', [QuizController::class, 'attempt']);
    Route::post('/quizzes/{id}/questions/{questionId}/answer', [QuizController::class, 'answer']);
    Route::get('/quizzes/{id}', [QuizController::class, 'show']);
    Route::put('/quizzes/{id}', [QuizController::class, 'update']);
    Route::delete('/quizzes/{id}', [QuizController::class, 'destroy']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', fn (Request $request) => (new UserResource($request->user()))
        ->response()
        ->setStatusCode(200));

    Route::middleware('throttle:audio-url')->group(function () {
        Route::get('/deezer/search', [DeezerController::class, 'search']);
        Route::get('/deezer/tracks/{track}/preview', [DeezerController::class, 'preview'])->whereNumber('track');
        Route::post('/audio/upload-url', [AudioController::class, 'uploadUrl']);
        Route::post('/audio/playback-url', [AudioController::class, 'playbackUrl']);
    });
});
