<?php

namespace App\Support;

use App\Models\Faq;
use Illuminate\Support\Facades\Cache;

/**
 * Chat delle domande frequenti del sito pubblico.
 *
 * Nessuna AI e nessuna chiamata al server: le FAQ attive vengono scritte nella
 * pagina (già tradotte nella lingua del visitatore) e il widget le mostra come
 * messaggi. Se la risposta non c'è, il visitatore passa a un operatore su
 * WhatsApp con il messaggio già precompilato.
 */
class FaqChat
{
    /** Chiave in settings.json dell'interruttore generale della chat. */
    public const SETTING_KEY = 'faq_chat_enabled';

    private const CACHE_PREFIX = 'faq_chat_items_';

    /** Interruttore generale (Admin → Chat FAQ). Acceso finché non lo si spegne. */
    public static function enabled(): bool
    {
        return (bool) Settings::get(self::SETTING_KEY, true);
    }

    /**
     * FAQ attive nella lingua indicata, nell'ordine scelto dall'admin.
     *
     * @return array<int, array{q: string, a: string}>
     */
    public static function items(?string $locale = null): array
    {
        $locale ??= app()->getLocale();

        return Cache::rememberForever(self::CACHE_PREFIX.$locale, function () use ($locale) {
            return Faq::active()->ordered()->get()
                ->map(fn (Faq $faq) => [
                    'q' => trim((string) $faq->t('question', $locale)),
                    'a' => trim((string) $faq->t('answer', $locale)),
                ])
                ->filter(fn (array $item) => $item['q'] !== '' && $item['a'] !== '')
                ->values()
                ->all();
        });
    }

    /** La chat compare sul sito solo se è accesa e c'è almeno una FAQ attiva. */
    public static function visible(?string $locale = null): bool
    {
        return self::enabled() && self::items($locale) !== [];
    }

    /** Svuota la cache di tutte le lingue (dopo ogni modifica alle FAQ). */
    public static function flush(): void
    {
        foreach (Locales::available() as $locale) {
            Cache::forget(self::CACHE_PREFIX.$locale);
        }
    }
}
