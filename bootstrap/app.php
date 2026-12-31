<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);
        $middleware->web(append: ['throttle:site']);
        // Signed-in users who open a sign-in page go to their own home; guests to the matching sign-in page.
        $middleware->redirectUsersTo(fn (Request $request) => $request->is('student-panel', 'student-panel/*') ? route('student.panel') : '/');
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('student-panel', 'student-panel/*') ? route('student.login') : route('login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // A form sent from a page whose session has ended (left open for hours, or signed out in
        // another tab): send the person back to a fresh page with a short note instead of "419".
        // JSON calls keep the plain 419; the portal script handles that itself.
        // (Laravel has already turned TokenMismatchException into an HTTP 419 here.)
        $exceptions->render(function (HttpException $e, Request $request) {
            if (! $e->getPrevious() instanceof TokenMismatchException || $request->expectsJson()) {
                return null;
            }
            $student = $request->is('student-panel', 'student-panel/*');
            $signedIn = Auth::guard($student ? 'student' : 'web')->check();
            $to = $signedIn ? url()->previous() : route($student ? 'student.login' : 'login');

            return redirect()->to($to)
                ->withInput($request->except(['_token', 'password', 'password_confirmation', 'current_password', 'captcha', 'photo']))
                ->with('expired', true);
        });
    })->create();
