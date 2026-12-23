<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Accesso in sola lettura alle impostazioni salvate in storage/app/settings.json.
 * Condivide la stessa cache ('app_settings') usata da SettingsController.
 */
class Settings
{
    public static function all(): array
    {
        return Cache::remember('app_settings', 3600, function () {
            $path = storage_path('app/settings.json');

            if (file_exists($path)) {
                return json_decode(file_get_contents($path), true) ?: [];
            }

            return [];
        });
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return self::all()[$key] ?? $default;
    }

    /**
     * Modalità "coming soon" / manutenzione attiva.
     */
    public static function comingSoon(): bool
    {
        return (bool) self::get('maintenance_mode', false);
    }

    /**
     * Indirizzo email a cui inviare le notifiche operative all'amministratore.
     * Fallback: l'email del sito, poi l'indirizzo aziendale.
     */
    public static function adminNotificationEmail(): string
    {
        $email = trim((string) self::get('admin_notification_email', ''));

        if ($email === '') {
            $email = trim((string) self::get('site_email', ''));
        }

        return $email !== '' ? $email : 'info@solaryatravel.com';
    }

    /**
     * Politica di storno: fasce ordinate dalla più lontana alla più vicina alla
     * partenza. Ogni fascia: ['days' => giorni minimi prima della partenza,
     * 'refund' => % rimborso]. L'ultima (days=0) è il caso "sotto la soglia minima".
     *
     * @return array<int, array{days:int, refund:int}>
     */
    public static function cancellationPolicy(): array
    {
        return [
            ['days' => (int) self::get('cancel_penalty_days_1', 14), 'refund' => (int) self::get('cancel_penalty_refund_1', 70)],
            ['days' => (int) self::get('cancel_penalty_days_2', 7),  'refund' => (int) self::get('cancel_penalty_refund_2', 50)],
            ['days' => 0, 'refund' => (int) self::get('cancel_penalty_refund_under', 0)],
        ];
    }

    /**
     * Garanzia cancellazione: fino a quante ore prima della partenza il cliente
     * che l'ha acquistata riceve il rimborso di quanto pagato (garanzia
     * esclusa). Impostazione dedicata, default 24.
     *
     * Non riusa il vecchio "cancellation_hours": in produzione valeva 0 e non
     * era usato da nessuna parte.
     */
    public static function guaranteeHours(): int
    {
        $v = self::get('cancellation_guarantee_hours', 24);

        return is_numeric($v) ? max(0, (int) $v) : 24;
    }

    public static function depositEnabled(): bool
    {
        return (bool) self::get('deposit_enabled', false);
    }

    public static function depositPercentage(): int
    {
        $pct = (int) self::get('deposit_percentage', 50);
        return max(1, min(99, $pct));
    }

    /**
     * L'acconto è proponibile per questa partenza?
     *
     * Vero solo se l'acconto è attivo E la partenza è abbastanza lontana
     * (>= depositMinDaysBeforeDeparture giorni): a pochi giorni dal viaggio non
     * ci sarebbe il tempo di incassare il saldo, quindi si paga tutto subito.
     *
     * Punto unico: lo usano il form pubblico/agenzie/widget, la validazione del
     * submit e il calcolo del BookingService, così i tre non possono divergere.
     */
    public static function depositAvailableFor(?Carbon $departureAt): bool
    {
        if (! self::depositEnabled()) {
            return false;
        }

        // Senza data di partenza non possiamo valutare l'anticipo: non offrirlo.
        if ($departureAt === null) {
            return false;
        }

        $minDays = self::depositMinDaysBeforeDeparture();

        if ($minDays <= 0) {
            return true;
        }

        // Confronto sui GIORNI di calendario: "manca una settimana" non deve
        // dipendere dall'ora del giorno in cui il cliente prenota.
        $daysToDeparture = Carbon::now()
            ->startOfDay()
            ->diffInDays($departureAt->copy()->startOfDay(), false);

        return $daysToDeparture >= $minDays;
    }

    /**
     * Giorni di anticipo MINIMI perché l'acconto sia proponibile.
     *
     * Sotto questa soglia la partenza è troppo vicina per incassare il saldo in
     * tempo, quindi il cliente paga subito l'intero importo e l'opzione acconto
     * non viene nemmeno mostrata.
     */
    public static function depositMinDaysBeforeDeparture(): int
    {
        return max(0, (int) self::get('deposit_min_days', 7));
    }

    /**
     * Giorni prima della partenza entro cui il saldo va versato.
     *
     * Sostituisce il precedente balance_due_hours: il cliente ragiona in giorni
     * ("saldo entro 3 giorni dalla partenza"), non in ore. Se a impostazioni
     * risulta ancora il vecchio valore in ore, viene convertito.
     */
    public static function balanceDueDays(): int
    {
        $days = self::get('balance_due_days');

        if ($days === null || $days === '') {
            // Retrocompatibilità: installazioni che hanno solo balance_due_hours.
            $hours = (int) self::get('balance_due_hours', 0);

            return $hours > 0 ? max(1, (int) ceil($hours / 24)) : 3;
        }

        return max(1, (int) $days);
    }

    /**
     * Scadenza del saldo espressa in ore (= giorni × 24).
     *
     * Mantenuta per i punti che lavorano in ore (es. il default della data di
     * scadenza nel form admin).
     */
    public static function balanceDueHours(): int
    {
        return self::balanceDueDays() * 24;
    }

    /**
     * Orario limite di prenotazione GLOBALE (default per i tour che non ne hanno
     * uno proprio): si prenota fino a questo orario di N giorni prima della
     * partenza (vedi bookingCutoffDays). Formato "HH:MM". Default 22:00.
     */
    public static function bookingCutoffTime(): string
    {
        $v = trim((string) self::get('booking_cutoff_time', '22:00'));
        return preg_match('/^\d{1,2}:\d{2}/', $v) ? substr($v, 0, 5) : '22:00';
    }

    /**
     * Giorni di anticipo GLOBALI della chiusura prenotazioni (default per i
     * tour che non ne hanno di propri): 1 = entro l'orario limite del giorno
     * prima, 0 = il giorno stesso. Default 1.
     */
    public static function bookingCutoffDays(): int
    {
        $v = self::get('booking_cutoff_days', 1);

        return is_numeric($v) ? max(0, (int) $v) : 1;
    }

    public static function bankTransferEnabled(): bool
    {
        return (bool) self::get('bank_transfer_enabled', false);
    }

    public static function bankTransferDetails(): string
    {
        return trim((string) self::get('bank_transfer_details', ''));
    }

    /**
     * Ore entro cui un bonifico istantaneo va confermato prima che la
     * prenotazione scada e i posti tornino disponibili.
     */
    public static function bankTransferExpiryHours(): int
    {
        return max(1, (int) self::get('bank_transfer_expiry_hours', 24));
    }

    /**
     * Minuti concessi per completare il pagamento con carta una volta APERTO il
     * checkout. È la durata della "sessione di prenotazione": finché scorre, i
     * posti restano bloccati; alla scadenza la prenotazione si annulla e i posti
     * tornano in vendita.
     *
     * Il conto NON parte dalla creazione della prenotazione ma dall'apertura del
     * checkout (vedi Booking::startCheckoutWindow()): il cliente che compila il
     * form con calma non deve trovarsi il tempo già consumato.
     *
     * Prima questo valore era letto da config('booking.payment_expiry_minutes'),
     * chiave che non esiste in config/booking.php: si cadeva sempre sul default
     * hardcoded di 30 minuti e l'impostazione admin era ignorata.
     */
    public static function paymentDeadlineMinutes(): int
    {
        return max(1, (int) self::get('payment_deadline_minutes', 15));
    }

    /**
     * Numero minimo di partecipanti per confermare la partenza.
     */
    public static function minParticipants(): int
    {
        return max(1, (int) self::get('min_participants', 6));
    }

    /**
     * Ore prima della partenza entro cui si verifica il raggiungimento del
     * minimo. Se manca il valore numerico si ricava dalla vecchia etichetta
     * testuale (es. "24 ore prima della partenza"). Default 24.
     */
    public static function minParticipantsDeadlineHours(): int
    {
        $v = self::get('min_participants_deadline_hours');
        if (is_numeric($v)) {
            return max(0, (int) $v);
        }

        $label = (string) self::get('min_participants_deadline_label', '');
        if (preg_match('/(\d+)\s*(giorn|day)/i', $label, $m)) {
            return (int) $m[1] * 24;
        }
        if (preg_match('/(\d+)/', $label, $m)) {
            return (int) $m[1];
        }

        return 24;
    }

    /**
     * Testo dell'avviso sul minimo partecipanti, nella lingua corrente, con
     * minimo e ore presi dalle impostazioni (o dal minimo proprio del tour).
     * Unico punto per pagina escursione, checkout, pagamento ed email.
     */
    public static function minParticipantsNotice(?int $minimum = null): string
    {
        return __('tours.detail.min_participants', [
            'min' => $minimum ?? self::minParticipants(),
            'hours' => self::minParticipantsDeadlineHours(),
        ]);
    }

    /**
     * Salva alcune chiavi in settings.json, unendole a quelle già presenti, e
     * svuota la cache. Serve alle pagine admin che gestiscono una singola
     * impostazione fuori dalla pagina Impostazioni (es. l'interruttore della
     * chat FAQ).
     *
     * @param  array<string, mixed>  $values
     */
    public static function put(array $values): void
    {
        $path = storage_path('app/settings.json');
        $current = file_exists($path) ? (json_decode(file_get_contents($path), true) ?: []) : [];

        file_put_contents($path, json_encode(array_merge($current, $values), JSON_PRETTY_PRINT), LOCK_EX);
        Cache::forget('app_settings');
    }
}
