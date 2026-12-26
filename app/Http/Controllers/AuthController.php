<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\OidcClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Throwable;

class AuthController extends Controller
{
    public function redirect(Request $request, OidcClient $oidc): RedirectResponse
    {
        $flow = ['state' => Str::random(40), 'nonce' => Str::random(40), 'verifier' => Str::random(64)];

        try {
            $url = $oidc->authorizationUrl(...$flow);
        } catch (Throwable $e) {
            report($e);

            return $this->failed('The sign-in provider is unavailable or not configured correctly.');
        }

        $request->session()->put('oidc', $flow);

        return redirect()->away($url);
    }

    public function callback(Request $request, OidcClient $oidc): RedirectResponse
    {
        $flow = $request->session()->pull('oidc');

        if (! $flow || ! hash_equals($flow['state'], $request->string('state')->toString())) {
            return $this->failed('Your sign-in session expired. Please try again.');
        }

        if (! $request->filled('code')) {
            return $this->failed('Sign-in was cancelled or refused by the provider.');
        }

        try {
            $claims = $oidc->claims($request->string('code')->toString(), $flow['nonce'], $flow['verifier']);
        } catch (Throwable $e) {
            report($e);

            return $this->failed('Sign-in failed. Please try again.');
        }

        if (! $this->isAllowed($claims)) {
            return $this->failed('Your account is not allowed to use this app.');
        }

        $user = User::updateOrCreate(
            ['oidc_issuer' => $claims['iss'], 'oidc_subject' => $claims['sub']],
            [
                'name' => $claims['name'] ?? $claims['preferred_username'] ?? $claims['email'] ?? 'User',
                'email' => $claims['email'] ?? null,
            ],
        );

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended(route('vehicles.index'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    /** @param array<string, mixed> $claims */
    private function isAllowed(array $claims): bool
    {
        $allowed = config('services.oidc.allowed_emails');

        // Providers that omit email_verified are trusted; an explicit false is not.
        return $allowed === [] || (
            in_array(strtolower($claims['email'] ?? ''), $allowed, true)
            && filter_var($claims['email_verified'] ?? true, FILTER_VALIDATE_BOOL)
        );
    }

    private function failed(string $message): RedirectResponse
    {
        return redirect()->route('login')->withErrors(['login' => $message]);
    }
}
