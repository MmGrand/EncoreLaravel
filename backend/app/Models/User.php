<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;

/**
 * Пользователь приложения и владелец квизов.
 *
 * @property int $id Идентификатор пользователя.
 * @property string $name Имя пользователя.
 * @property string $email Адрес электронной почты.
 * @property string|null $bio Описание профиля.
 * @property string|null $favorite_artist Любимый исполнитель.
 * @property list<string>|null $favorite_genres Любимые жанры.
 * @property string $profile_theme Тема обложки.
 * @property string|null $avatar_key Ключ аватара или null для маскота Encore.
 * @property bool $is_profile_public Видимость профиля другим участникам.
 * @property Carbon|null $email_verified_at Время подтверждения адреса или null, если он не подтверждён.
 * @property string $password Хеш пароля; скрыт при сериализации модели.
 * @property string|null $remember_token Токен запоминания входа; скрыт при сериализации модели.
 * @property Carbon $created_at Время создания аккаунта.
 * @property Carbon $updated_at Время последнего изменения аккаунта.
 * @property-read Collection<int, Quiz> $quizzes Квизы, созданные пользователем.
 * @property-read Collection<int, QuizAttempt> $attempts Попытки прохождения квизов.
 */
#[Fillable(['name', 'email', 'password', 'bio', 'favorite_artist', 'favorite_genres', 'profile_theme', 'avatar_key', 'is_profile_public'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $attributes = [
        'profile_theme' => 'violet',
        'is_profile_public' => false,
    ];

    public function quizzes(): HasMany
    {
        return $this->hasMany(Quiz::class);
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'favorite_genres' => 'array',
            'is_profile_public' => 'boolean',
        ];
    }
}
