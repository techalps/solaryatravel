<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        // Un utente b2b non opera sul dominio principale: lo rispediamo al suo
        // portale (la pagina di login del B2B è separata, su b2b.solaryatravel).
        if ($request->user()->isB2b()) {
            $scheme = $request->getScheme();
            return redirect()->away($scheme.'://'.config('b2b.host'));
        }

        // Redirect esplicito (es. ritorno alla pagina di pagamento dopo login),
        // accettato solo se è un percorso interno per evitare open-redirect.
        // Prima bastava che iniziasse con l'URL del sito: anche
        // "https://www.solaryatravel.com.altro-sito.com" passava.
        $redirect = $request->input('redirect');
        if (! $request->user()->isAdmin() && is_string($redirect) && self::isInternalUrl($redirect, $request)) {
            return redirect()->to($redirect);
        }

        // Area di atterraggio per ruolo (lo skipper va all'imbarco, non alla
        // dashboard che non può vedere).
        return redirect()->intended(route($request->user()->homeRouteName()));
    }

    /**
     * Vero se $url porta a questo stesso sito: percorso relativo ("/…", non
     * "//…") oppure URL assoluto con lo stesso host.
     */
    public static function isInternalUrl(string $url, Request $request): bool
    {
        if (str_starts_with($url, '/')) {
            return ! str_starts_with($url, '//') && ! str_starts_with($url, '/\\');
        }
        $parts = parse_url($url);
        if (! is_array($parts) || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            return false;
        }

        return isset($parts['host']) && strcasecmp($parts['host'], $request->getHost()) === 0;
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}
