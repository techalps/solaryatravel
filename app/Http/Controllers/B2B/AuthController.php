<?php

namespace App\Http\Controllers\B2B;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Login dedicato del Portale Agenzie (host b2b). Autentica SOLO utenti con
 * ruolo b2b: qualunque altro ruolo viene rifiutato anche con credenziali valide,
 * così l'area resta isolata dal sito cliente/admin.
 */
class AuthController extends Controller
{
    public function showLogin(): View
    {
        return view('b2b.auth.login');
    }

    /** Tentativi di accesso ammessi per email+IP prima del blocco. */
    private const MAX_ATTEMPTS = 5;

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        // Limite di tentativi per email+IP, come il login del sito: senza,
        // le password delle agenzie si potevano provare all'infinito.
        $key = 'b2b-login:'.Str::lower($credentials['email']).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($key);
            throw ValidationException::withMessages([
                'email' => 'Troppi tentativi di accesso. Riprova fra '.ceil($seconds / 60).' minuti.',
            ]);
        }

        // Prima la password, poi il ruolo, con lo STESSO messaggio in ogni
        // caso: prima un messaggio diverso diceva se l'email esisteva ed era
        // di un'agenzia, anche senza conoscere la password.
        $user = \App\Models\User::where('email', $credentials['email'])->first();
        $valid = $user
            && Auth::validate($credentials)
            && \App\Support\B2bContext::canAccess($user);

        if (! $valid) {
            RateLimiter::hit($key, 900);
            throw ValidationException::withMessages([
                'email' => 'Credenziali non valide per l\'area agenzie.',
            ]);
        }

        RateLimiter::clear($key);
        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        return redirect()->intended(route('b2b.dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('b2b.login');
    }
}
