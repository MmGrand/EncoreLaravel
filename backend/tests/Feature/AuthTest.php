<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['sanctum.stateful' => ['localhost:5173']]);
        $this->withHeader('Origin', 'http://localhost:5173');
    }

    public function test_user_can_register_and_access_their_profile(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Quiz Maker',
            'email' => 'maker@example.com',
            'password' => 'correct-horse-battery',
            'password_confirmation' => 'correct-horse-battery',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.email', 'maker@example.com');

        $this->assertAuthenticated();
        $this->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('data.name', 'Quiz Maker');
    }

    public function test_registration_rejects_duplicate_email_and_short_password(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $this->postJson('/api/register', [
            'name' => 'Another User',
            'email' => 'taken@example.com',
            'password' => 'short',
            'password_confirmation' => 'short',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password']);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_registration_accepts_an_eight_character_password(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Quiz Maker',
            'email' => 'maker@example.com',
            'password' => '12345678',
            'password_confirmation' => '12345678',
        ])->assertCreated();

        $this->assertAuthenticated();
    }

    public function test_registration_rejects_a_seven_character_password_with_a_readable_message(): void
    {
        app()->setLocale('ru');

        $this->postJson('/api/register', [
            'name' => 'Quiz Maker',
            'email' => 'maker@example.com',
            'password' => '1234567',
            'password_confirmation' => '1234567',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.password.0', 'Поле «пароль» должно содержать не менее 8 символов.');

        $this->assertDatabaseCount('users', 0);
    }

    public function test_registration_returns_a_readable_confirmation_error(): void
    {
        app()->setLocale('ru');

        $this->postJson('/api/register', [
            'name' => 'Quiz Maker',
            'email' => 'maker@example.com',
            'password' => '12345678',
            'password_confirmation' => '87654321',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.password.0', 'Пароли не совпадают.');
    }

    public function test_registration_returns_readable_email_errors(): void
    {
        app()->setLocale('ru');
        User::factory()->create(['email' => 'taken@example.com']);

        $this->postJson('/api/register', [
            'name' => 'Quiz Maker',
            'email' => 'taken@example.com',
            'password' => '12345678',
            'password_confirmation' => '12345678',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'Такое значение поля «электронная почта» уже используется.');

        $this->postJson('/api/register', [
            'name' => 'Quiz Maker',
            'email' => 'invalid',
            'password' => '12345678',
            'password_confirmation' => '12345678',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'Введите корректный адрес электронной почты.');
    }

    public function test_user_can_login_and_logout(): void
    {
        $user = User::factory()->create([
            'password' => 'correct-horse-battery',
        ]);

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'correct-horse-battery',
        ])->assertOk()
            ->assertJsonPath('data.id', $user->id);

        $this->assertAuthenticatedAs($user);

        $logoutResponse = $this->postJson('/api/logout');
        $logoutResponse->assertNoContent()
            ->assertSessionMissing(Auth::guard('web')->getName());

        Auth::forgetGuards();
        $this->getJson('/api/user')->assertUnauthorized();
    }

    public function test_login_rejects_invalid_credentials(): void
    {
        app()->setLocale('ru');
        $user = User::factory()->create();

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'incorrect-password',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'Неверная электронная почта или пароль.');

        $this->assertGuest();
    }

    public function test_profile_requires_authentication(): void
    {
        $this->getJson('/api/user')->assertUnauthorized();
    }

    public function test_authentication_routes_are_rate_limited(): void
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->postJson('/api/login', [
                'email' => 'unknown@example.com',
                'password' => 'incorrect-password',
            ])->assertUnprocessable();
        }

        $this->postJson('/api/login', [
            'email' => 'unknown@example.com',
            'password' => 'incorrect-password',
        ])->assertTooManyRequests();
    }
}
