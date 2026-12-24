<?php

declare(strict_types=1);

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Workbench\App\Models\User;

// A sign-in page for the demo app: pick a sample person to act as.

Route::middleware('web')->group(function (): void {
    Route::redirect('/', '/login');

    Route::get('/login', function () {
        $people = User::query()->with('roles')->orderBy('id')->get();

        return view('workbench::login', ['people' => $people]);
    })->name('login');

    Route::post('/login/{user}', function (User $user): RedirectResponse {
        Auth::login($user);
        request()->session()->regenerate();

        return redirect('/'.trim((string) config('access-center.path', 'access'), '/'));
    })->name('workbench.login');

    Route::post('/logout', function (): RedirectResponse {
        Auth::logout();
        request()->session()->invalidate();

        return redirect('/login');
    })->name('logout');
});
