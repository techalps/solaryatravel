<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Mail\BookingCancelled;
use App\Models\Booking;
use App\Models\Tour;
use App\Models\TourDeparture;
use App\Models\User;
use App\Support\BookingLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Minimo partecipanti e conferma delle partenze.
 *
 * Una partenza è CONFERMATA (cioè si fa di sicuro) se:
 *  - il tour non prevede un minimo (su richiesta o interruttore spento), oppure
 *  - l'admin l'ha confermata a mano (anche sotto il minimo), oppure
 *  - i partecipanti PAGANTI raggiungono il minimo.
 *
 * Paganti = prenotazioni con acconto o saldo incassato: chi è ancora al
 * checkout o aspetta il bonifico non garantisce la partenza.
 */
class DepartureConfirmationService
{
    /** Stati di prenotazione che contano per il minimo. */
    public const COUNTING_STATUSES = [
        BookingStatus::DEPOSIT_PAID,
        BookingStatus::CONFIRMED,
        BookingStatus::CHECKED_IN,
        BookingStatus::COMPLETED,
    ];

    public function __construct(
        private BookingService $bookingService,
        private PaymentService $paymentService,
    ) {}

    /** Valori degli stati che contano, per le query. */
    public static function countingStatusValues(): array
    {
        return array_map(fn (BookingStatus $s) => $s->value, self::COUNTING_STATUSES);
    }

    /** Partecipanti paganti (posti che contano) della partenza. */
    public function participants(TourDeparture $departure): int
    {
        return (int) Booking::where('tour_departure_id', $departure->id)
            ->whereIn('status', self::countingStatusValues())
            ->sum('seats');
    }

    /**
     * Stato della partenza rispetto al minimo.
     *
     * @param  int  $extraSeats  Posti che il cliente sta prenotando ora: se con
     *         questi il minimo è raggiunto, la partenza risulta già garantita
     *         e l'avviso non serve.
     * @return array{required:bool, minimum:?int, participants:int, confirmed:bool, manual:bool, reached:bool, missing:int}
     */
    public function status(TourDeparture $departure, int $extraSeats = 0): array
    {
        $departure->loadMissing('tour');
        $minimum = $departure->tour?->departureMinimum();
        $participants = $this->participants($departure);
        $manual = $departure->confirmed_at !== null;

        if ($minimum === null) {
            return [
                'required' => false, 'minimum' => null, 'participants' => $participants,
                'confirmed' => true, 'manual' => $manual, 'reached' => true, 'missing' => 0,
            ];
        }

        $withExtra = $participants + max(0, $extraSeats);
        $reached = $participants >= $minimum;

        return [
            'required' => true,
            'minimum' => $minimum,
            'participants' => $participants,
            'confirmed' => $manual || $withExtra >= $minimum,
            'manual' => $manual,
            'reached' => $reached,
            'missing' => max(0, $minimum - $withExtra),
        ];
    }

    /**
     * Stato della partenza di una prenotazione: se non è ancora pagata, i suoi
     * posti contano come "in arrivo" (stesso criterio del modulo).
     */
    public function statusForBooking(Booking $booking): ?array
    {
        $departure = $booking->departure;
        if (! $departure) {
            return null;
        }
        $counted = in_array($booking->status, self::COUNTING_STATUSES, true);

        return $this->status($departure, $counted ? 0 : (int) $booking->seats);
    }

    /** La partenza è confermata (senza contare posti in corso di prenotazione). */
    public function isConfirmed(TourDeparture $departure): bool
    {
        return $this->status($departure)['confirmed'];
    }

    /**
     * Partenze GIÀ confermate di un tour in un intervallo, per il calendario
     * pubblico: mappa 'Y-m-d' => ['HH:MM', ...]. Solo se il tour prevede un
     * minimo (altrimenti ogni partenza è garantita e il badge non serve).
     *
     * @return array<string, list<string>>
     */
    public function confirmedSlots(Tour $tour, Carbon $from, Carbon $to): array
    {
        $minimum = $tour->departureMinimum();
        if ($minimum === null) {
            return [];
        }

        $departures = TourDeparture::where('tour_id', $tour->id)
            ->whereBetween('departure_date', [$from->toDateString(), $to->toDateString()])
            ->where('status', '!=', 'cancelled')
            ->get(['id', 'departure_date', 'start_time', 'confirmed_at']);
        if ($departures->isEmpty()) {
            return [];
        }

        $paid = Booking::whereIn('tour_departure_id', $departures->pluck('id'))
            ->whereIn('status', self::countingStatusValues())
            ->groupBy('tour_departure_id')
            ->selectRaw('tour_departure_id, SUM(seats) as total')
            ->pluck('total', 'tour_departure_id');

        $out = [];
        foreach ($departures as $d) {
            if ($d->confirmed_at !== null || (int) ($paid[$d->id] ?? 0) >= $minimum) {
                $out[$d->departure_date->toDateString()][] = Carbon::parse($d->start_time)->format('H:i');
            }
        }

        return $out;
    }

    public function confirm(TourDeparture $departure, ?User $by = null): void
    {
        $departure->update(['confirmed_at' => now(), 'confirmed_by' => $by?->id]);
    }

    public function unconfirm(TourDeparture $departure): void
    {
        $departure->update(['confirmed_at' => null, 'confirmed_by' => null]);
    }

    /**
     * Annulla la partenza e TUTTE le sue prenotazioni attive, rimborsando per
     * intero quanto versato (garanzia compresa: è l'operatore a non partire).
     * La partenza resta "cancelled" e non è più prenotabile.
     *
     * Ogni prenotazione è gestita a sé: un errore su una non blocca le altre.
     *
     * @return array{cancelled:int, refunded:float, manual:list<string>, failed:list<string>}
     */
    public function cancelAndRefundAll(TourDeparture $departure, string $reason): array
    {
        $summary = ['cancelled' => 0, 'refunded' => 0.0, 'manual' => [], 'failed' => []];

        $bookings = Booking::where('tour_departure_id', $departure->id)
            ->whereIn('status', [
                BookingStatus::PENDING->value,
                BookingStatus::AWAITING_TRANSFER->value,
                BookingStatus::DEPOSIT_PAID->value,
                BookingStatus::CONFIRMED->value,
            ])
            ->get();

        foreach ($bookings as $booking) {
            try {
                $paid = $this->paymentService->amountPaid($booking);

                $this->bookingService->cancel($booking, $reason);

                $refund = null;
                if ($paid > 0) {
                    $refund = $this->paymentService->applyCancellationRefund($booking, $paid, $reason);
                    if (($refund['amount'] ?? 0) > 0 && ! ($refund['manual'] ?? false)) {
                        $booking->update(['status' => BookingStatus::REFUNDED]);
                    }
                    if ($refund['manual'] ?? false) {
                        $summary['manual'][] = $booking->booking_number;
                    } elseif (! ($refund['executed'] ?? false)) {
                        $summary['failed'][] = $booking->booking_number.' (rimborso Stripe: '.($refund['message'] ?? 'errore').')';
                    }
                    $summary['refunded'] += (float) ($refund['amount'] ?? 0);
                }

                try {
                    Mail::to($booking->customer_email)->send(new BookingCancelled($booking->fresh(), $reason, [
                        'paid' => round($paid, 2),
                        'amount' => round($paid, 2),
                        'penalty' => 0.0,
                        'guarantee' => 0.0,
                        'percentage' => 100,
                    ]));
                } catch (\Throwable $e) {
                    Log::error('Mail annullamento partenza fallita', ['booking' => $booking->booking_number, 'error' => $e->getMessage()]);
                }

                BookingLog::info('departure_cancel', 'Prenotazione annullata con la partenza (rimborso totale)', $booking->fresh(), [
                    'departure_id' => $departure->id,
                    'reason' => $reason,
                    'refund_amount' => round($paid, 2),
                    'refund_manual' => (bool) ($refund['manual'] ?? false),
                ]);

                $summary['cancelled']++;
            } catch (\Throwable $e) {
                $summary['failed'][] = $booking->booking_number.' ('.$e->getMessage().')';
                BookingLog::failure('departure_cancel', 'Annullamento con la partenza fallito', $booking, $e);
            }
        }

        $departure->update([
            'status' => 'cancelled',
            'notes' => trim(($departure->notes ? $departure->notes."\n" : '').'Annullata il '.now()->format('d/m/Y H:i').': '.$reason),
        ]);

        $summary['refunded'] = round($summary['refunded'], 2);

        return $summary;
    }
}
