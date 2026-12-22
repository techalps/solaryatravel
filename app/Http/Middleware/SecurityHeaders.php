<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header di sicurezza su tutte le risposte (sito, admin, portale agenzie).
 *
 *  - X-Frame-Options SAMEORIGIN: nessun altro sito può incorniciare le pagine
 *    (clickjacking). Il widget ha già la sua CSP frame-ancestors (vedi
 *    WidgetEmbeddableMiddleware) e lì non si tocca nulla.
 *  - X-Content-Type-Options, Referrer-Policy, Permissions-Policy: valori
 *    prudenti che non cambiano il funzionamento del sito.
 *  - Strict-Transport-Security solo su https.
 *  - Niente X-Powered-By (versione di PHP).
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = $response->headers;

        $csp = (string) $headers->get('Content-Security-Policy', '');
        if (! str_contains($csp, 'frame-ancestors')) {
            $headers->set('X-Frame-Options', 'SAMEORIGIN', false);
        }

        $headers->set('X-Content-Type-Options', 'nosniff', false);
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin', false);
        $headers->set('Permissions-Policy', 'camera=(self), microphone=(), geolocation=()', false);

        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=15552000', false);
        }

        $headers->remove('X-Powered-By');
        if (function_exists('header_remove') && ! headers_sent()) {
            header_remove('X-Powered-By');
        }

        return $response;
    }
}
