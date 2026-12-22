<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DailyQuizRelease;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DailyCalendarController extends Controller
{
    private function progress(User $user): int
    {
        return QuizAttempt::query()->where('quiz_attempts.user_id', $user->id)
            ->join('daily_quiz_releases as releases', 'releases.quiz_id', '=', 'quiz_attempts.quiz_id')
            ->join('quizzes', 'quizzes.id', '=', 'releases.quiz_id')
            ->where('releases.slot', DailyQuizRelease::COMMUNITY)
            ->where('quizzes.user_id', '!=', $user->id)->whereNotNull('duration_ms')
            ->distinct()->count('quiz_attempts.quiz_id');
    }

    private function eligible(User $user, int $progress): bool
    {
        return $user->id === (int) config('daily-quizzes.admin_id') || $progress >= 7;
    }

    public function index(Request $request): JsonResponse
    {
        $today = DailyQuizRelease::today();
        $range = [$today->copy()->addDay()->toDateString(), $today->copy()->addDays(30)->toDateString()];
        $releases = DailyQuizRelease::query()->where('slot', DailyQuizRelease::COMMUNITY)
            ->whereBetween('date', $range)->pluck('quiz_id', 'date');
        $holds = Quiz::query()->whereBetween('reserved_date', $range)->where('reserved_until', '>', now())
            ->get()->keyBy('reserved_date');
        $days = [];
        for ($offset = 1; $offset <= 30; $offset++) {
            $date = $today->copy()->addDays($offset)->toDateString();
            $hold = $holds->get($date);
            $mine = $hold && $hold->user_id === $request->user()->id;
            $days[] = [
                'date' => $date,
                'status' => $releases->has($date) ? 'scheduled' : match (true) {
                    (bool) $mine => 'mine',
                    $hold !== null => 'taken',
                    default => 'free',
                },
                'quiz_id' => $mine ? $hold->id : null,
            ];
        }
        $progress = $this->progress($request->user());

        return response()->json(['days' => $days, 'completed' => $progress, 'eligible' => $this->eligible($request->user(), $progress)])
            ->header('Cache-Control', 'private, no-store');
    }

    public function reserve(Request $request): JsonResponse
    {
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d'], 'quiz_id' => ['nullable', 'integer']]);
        $user = $request->user();
        abort_unless($this->eligible($user, $this->progress($user)), 403, 'Сначала пройдите 7 авторских квизов дня.');
        $quiz = DB::transaction(function () use ($data, $user) {
            $date = $data['date'];
            DB::select('select pg_advisory_xact_lock(7263, cast(? as integer))', [str_replace('-', '', $date)]);
            $today = DailyQuizRelease::today();
            abort_if($date <= $today->toDateString() || $date > $today->addDays(30)->toDateString(), 422, 'Выберите дату в ближайшие 30 дней.');
            abort_if(DailyQuizRelease::where('slot', DailyQuizRelease::COMMUNITY)->whereDate('date', $date)->exists(), 409, 'Дата уже занята.');
            $existing = Quiz::where('reserved_date', $date)->lockForUpdate()->first();
            abort_if($existing && $existing->dailyRelease()->exists(), 409, 'Дата уже занята.');
            if ($existing && $existing->reserved_until->isFuture()) {
                abort_unless($existing->user_id === $user->id && (! isset($data['quiz_id']) || $data['quiz_id'] == $existing->id), 409, 'Дата уже занята.');

                return $existing;
            }
            $existing?->forceFill(['reserved_date' => null])->save();
            $quiz = isset($data['quiz_id'])
                ? $user->quizzes()->whereNotNull('reserved_until')->whereDoesntHave('dailyRelease')->lockForUpdate()->findOrFail($data['quiz_id'])
                : $user->quizzes()->create(['title' => 'Новый квиз дня']);
            abort_if($quiz->dailyRelease()->exists(), 409, 'Выпуск уже запланирован.');
            $deadline = Carbon::parse($date, DailyQuizRelease::TIMEZONE)->min(now()->addDay())->utc();
            $quiz->forceFill(['reserved_date' => $date, 'reserved_until' => $deadline])->saveOrFail();

            return $quiz;
        }, 3);

        return response()->json(['quiz_id' => $quiz->id, 'expires_at' => $quiz->reserved_until]);
    }

    public function release(Request $request, int $id): JsonResponse
    {
        $date = $request->validate(['date' => ['required', 'date_format:Y-m-d']])['date'];
        DB::transaction(function () use ($request, $id, $date) {
            $quiz = $request->user()->quizzes()->whereNotNull('reserved_until')->lockForUpdate()->findOrFail($id);
            abort_if($quiz->dailyRelease()->exists(), 409, 'Выпуск уже запланирован.');
            abort_if($quiz->reserved_date && $quiz->reserved_date !== $date, 409, 'Дата брони изменилась.');
            $quiz->forceFill(['reserved_date' => null, 'reserved_until' => now()])->saveOrFail();
        });

        return response()->json(null, 204);
    }

    public function schedule(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->eligible($user, $this->progress($user)), 403);
        $date = $request->validate(['date' => ['required', 'date_format:Y-m-d']])['date'];
        DB::transaction(function () use ($user, $id, $date) {
            $quiz = $user->quizzes()->whereNotNull('reserved_until')->lockForUpdate()->findOrFail($id);
            abort_if($quiz->reserved_date !== $date, 409, 'Дата брони изменилась.');
            if ($quiz->dailyRelease()->exists()) {
                return;
            }
            abort_unless($quiz->reserved_date && $quiz->reserved_until->isFuture(), 409, 'Бронь истекла. Выберите другую дату.');
            abort_unless($quiz->questions()->count() === DailyQuizRelease::QUESTION_COUNT, 422, 'Для публикации нужно ровно '.DailyQuizRelease::QUESTION_COUNT.' вопросов.');
            $quiz->dailyRelease()->create(['date' => $quiz->reserved_date, 'slot' => DailyQuizRelease::COMMUNITY]);
            $quiz->forceFill(['is_published' => true, 'publication_mode' => Quiz::PUBLICATION_RANKED, 'questions_locked_at' => now()])->saveOrFail();
        });

        return response()->json(null, 204);
    }
}
