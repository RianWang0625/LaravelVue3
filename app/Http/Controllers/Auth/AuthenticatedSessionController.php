<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Responses\SubmissionThrottled;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class AuthenticatedSessionController extends Controller
{
    // 顯示登入頁面
    public function create(): Response
    {
        return Inertia::render('Auth/Login');
    }

    // 處理登入
    public function store(Request $request): HttpResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $identity = Str::lower(trim($credentials['email'])).'|'.$request->ip();
        $key = 'login-failure:'.hash_hmac('sha256', $identity, config('app.key'));
        if (RateLimiter::tooManyAttempts($key, config('submission_limits.login_failures'))) {
            return SubmissionThrottled::make($request, ['Retry-After' => RateLimiter::availableIn($key)], 'email', route('login'));
        }

        if (! Auth::attempt($credentials)) {
            RateLimiter::hit($key, config('submission_limits.window_seconds'));
            throw ValidationException::withMessages([
                'email' => '電子郵件或密碼錯誤。',
            ]);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();

        return redirect()->intended('/');
    }

    // 處理登出
    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
