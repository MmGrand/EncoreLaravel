<?php

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

Route::get('/', function () {
    return view('welcome');
});

if (app()->environment('local')) {
    Route::get('/docs', function () {
        abort_unless(app()->environment('local'), 404);

        return view('api-docs');
    })->withoutMiddleware([
        PreventRequestForgery::class,
        ShareErrorsFromSession::class,
        StartSession::class,
    ])
        ->name('api-docs');

    Route::get('/docs/openapi.yaml', function () {
        $specification = base_path('../docs/openapi.yaml');
        abort_unless(app()->environment('local') && is_file($specification), 404);

        return response()->file($specification, [
            'Content-Type' => 'application/yaml; charset=UTF-8',
        ]);
    })->withoutMiddleware([
        PreventRequestForgery::class,
        ShareErrorsFromSession::class,
        StartSession::class,
    ])
        ->name('api-docs.spec');
}
