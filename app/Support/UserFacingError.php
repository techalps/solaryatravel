<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;

/**
 * Messaggio d'errore da mostrare a clienti e agenzie.
 *
 * I nostri controlli lanciano \Exception con un messaggio scritto per il
 * cliente ("Posti insufficienti…"): quello si mostra. Qualsiasi altro errore
 * (database, PHP, Stripe…) conteneva dettagli interni — query, percorsi,
 * nomi di tabelle — e finiva a video: ora si registra nel log e il cliente
 * vede un messaggio generico.
 */
class UserFacingError
{
    public static function message(\Throwable $e, ?string $fallback = null): string
    {
        if (get_class($e) === \Exception::class && trim($e->getMessage()) !== '') {
            return $e->getMessage();
        }

        Log::error('Errore inatteso mostrato come messaggio generico', [
            'exception' => get_class($e),
            'message' => $e->getMessage(),
            'file' => $e->getFile().':'.$e->getLine(),
        ]);

        return $fallback ?? __('booking.errors.generic');
    }
}
