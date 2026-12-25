<?php

use App\Http\Controllers\DeployWebhookController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\YouTubeOAuthController;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/login')->name('home');

Route::view('about', 'legal.about')->name('about');
Route::view('privacy', 'legal.privacy')->name('privacy');
Route::view('terms', 'legal.terms')->name('terms');

Route::post('deploy/webhook', DeployWebhookController::class)
    ->withoutMiddleware([ValidateCsrfToken::class])
    ->name('deploy.webhook');

Route::get('pending-approval', fn () => auth()->user()->isApproved() ? redirect()->route('modules') : view('pending-approval'))
    ->middleware('auth')
    ->name('approval.pending');

Route::middleware(['auth', 'verified', 'approved'])->group(function () {
    Route::get('modules', function () {
        $allowed = auth()->user()->allowedModules();

        // With a single module there is nothing to choose.
        return count($allowed) === 1 ? redirect()->route($allowed[0].'.index') : view('modules');
    })->name('modules');
    Route::livewire('users', 'pages::users')->middleware('admin')->name('users.index');
    Route::livewire('dashboard', 'pages::dashboard')->name('dashboard')->middleware('module');
    Route::livewire('maths', 'pages::maths')->name('maths.index')->middleware('module:maths');
    Route::livewire('videos', 'pages::videos')->name('videos.index')->middleware('module');
    Route::livewire('audio', 'pages::audio')->name('audio.index');
    Route::livewire('publishing', 'pages::publishing')->name('publishing.index')->middleware('module');
    Route::livewire('youtube', 'pages::youtube')->name('youtube.edit');
    Route::livewire('bible', 'pages::bible')->name('bible.index')->middleware('module:bible');
    Route::livewire('bible/quiz', 'pages::bible-quiz')->name('bible.quiz')->middleware('module:bible');
    Route::livewire('bible/admin', 'pages::bible-admin')->middleware('admin')->name('bible.admin');

    Route::get('youtube/connect', [YouTubeOAuthController::class, 'redirect'])->name('youtube.connect');
    Route::get('youtube/callback', [YouTubeOAuthController::class, 'callback'])->name('youtube.callback');

    Route::get('media/videos/{video}', [MediaController::class, 'video'])->name('media.video');
    Route::get('media/thumbnails/{video}', [MediaController::class, 'thumbnail'])->name('media.thumbnail');
    Route::get('media/audio/{track}', [MediaController::class, 'audio'])->name('media.audio');
});

require __DIR__.'/settings.php';
