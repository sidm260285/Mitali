<?php

namespace App\Http\Middleware;

use App\Support\FormToken;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PreventDuplicateSubmission
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->input('_form_token');
        $userId = $request->user()?->id;

        if (! FormToken::consume(is_string($token) ? $token : null, $userId)) {
            return back()
                ->withInput($request->except(['_token', '_form_token', 'password', 'password_confirmation']))
                ->withErrors(['form' => 'This form was already submitted. Please try again.']);
        }

        $response = $next($request);

        if ($this->shouldRestoreToken($request, $response) && is_string($token) && $userId) {
            FormToken::restore($token, $userId);
        }

        return $response;
    }

    private function shouldRestoreToken(Request $request, Response $response): bool
    {
        if (! $response instanceof RedirectResponse || ! $request->hasSession()) {
            return false;
        }

        return $request->session()->has('errors');
    }
}
