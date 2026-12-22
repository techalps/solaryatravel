<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Tour;
use App\Models\TourDeparture;
use App\Models\Payment;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Support\ReportCriteria;
use App\Support\ReportPeriod;
use App\Models\Season;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Http\Response;
use Carbon\Carbon;

class ReportController extends Controller
{
    public function index(Request $request): View
    {
        $rp = ReportPeriod::fromRequest($request);
        $period = $rp->key;
        $startDate = $rp->start;
        $endDate = $rp->end;

        // Le DUE viste affiancate: mai un numero senza il suo criterio.
        //   competenza (data escursione) = quanto valgono le partenze del periodo
        //   raccolta   (data prenotazione) = quanto è stato venduto nel periodo
        $views = ReportCriteria::bothViews($startDate, $endDate);

        // Scomposizione del "da incassare": saldi aperti vs incassi mai registrati.
        $outstanding = ReportCriteria::outstandingBreakdown($startDate, $endDate);
        $pastDueBookings = ReportCriteria::pastDepartureOutstanding($startDate, $endDate);
        // Incassi dichiarati sulla prenotazione ma senza pagamento registrato:
        // invisibili alla cassa, vanno sanati.
        $unregistered = ReportCriteria::unregisteredCollections($startDate, $endDate);

        // Confronto col periodo precedente di PARI durata e allineato al
        // calendario (mese su mese, anno su anno): prima si sottraeva un numero
        // di giorni variabile, quindi a inizio mese si confrontavano 2 giorni
        // contro 1 e il delta % non voleva dire nulla.
        // Con le stagioni il confronto è con la stagione scelta (default la
        // precedente); con l'intervallo personalizzato è quello di pari durata
        // subito prima. Vedi ReportPeriod.
        $previousViews = ReportCriteria::bothViews($rp->compareStart, $rp->compareEnd);

        $revenueStatuses = BookingStatus::revenueStatusValues();

        // Conteggi di servizio (tutti gli stati) per il grafico a torta.
        $totalBookings = $views['raccolta']['bookings'];
        $confirmedBookings = Booking::where('status', BookingStatus::CONFIRMED)
            ->whereBetween('created_at', [$startDate, $endDate])
            ->count();

        // Ripartizione diretto / agenzie con le provvigioni (prima mancavano del
        // tutto: il "venduto" sovrastimava quanto resta a Solarya).
        $channels = ReportCriteria::channelBreakdown($startDate, $endDate);

        $topTours = Tour::withCount(['bookings' => function ($query) use ($startDate, $endDate) {
            $query->whereBetween('booking_date', [$startDate, $endDate]);
        }])
            ->orderByDesc('bookings_count')
            ->limit(5)
            ->get();

        // Tre serie giornaliere sovrapponibili sullo stesso grafico: partenze,
        // vendite e incassi reali. Separate, mai sommate fra loro.
        $revenueByDay = $this->dailySeries('booking_date', $startDate, $endDate);
        $bookedByDay = $this->dailySeries('created_at', $startDate, $endDate);
        $cashByDay = $this->dailyCashSeries($startDate, $endDate);

        // Asse comune: l'unione delle date delle serie, così le curve sono
        // allineate giorno per giorno e i buchi valgono zero.
        $chartDays = collect(array_keys($revenueByDay))
            ->merge(array_keys($bookedByDay))
            ->merge(array_keys($cashByDay))
            ->unique()
            ->sort()
            ->values()
            ->all();

        $chartCompetenza = array_map(fn ($d) => (float) ($revenueByDay[$d] ?? 0), $chartDays);
        $chartRaccolta = array_map(fn ($d) => (float) ($bookedByDay[$d] ?? 0), $chartDays);
        $chartCassa = array_map(fn ($d) => (float) ($cashByDay[$d] ?? 0), $chartDays);

        $bookingsByStatus = Booking::whereBetween('created_at', [$startDate, $endDate])
            ->selectRaw('status, COUNT(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status')
            ->toArray();

        return view('admin.reports.index', compact(
            'rp', 'period', 'startDate', 'endDate',
            'views', 'previousViews', 'outstanding', 'pastDueBookings', 'unregistered',
            'totalBookings', 'confirmedBookings',
            'topTours', 'revenueByDay', 'bookingsByStatus', 'channels',
            'chartDays', 'chartCompetenza', 'chartRaccolta', 'chartCassa'
        ));
    }

    /**
     * Serie giornaliera degli INCASSI reali (payments.paid_at): una riga per
     * rata, quindi acconto e saldo cadono ciascuno nel proprio giorno.
     *
     * @return array<string, float>
     */
    private function dailyCashSeries(Carbon $startDate, Carbon $endDate): array
    {
        return Payment::where('status', PaymentStatus::SUCCEEDED)
            ->whereBetween('paid_at', [$startDate, $endDate])
            ->selectRaw('DATE(paid_at) as date, SUM(amount) as total')
            ->groupBy('date')
            ->orderBy('date')
            ->pluck('total', 'date')
            ->toArray();
    }

    /**
     * Serie giornaliera del venduto su un dato campo data (booking_date =
     * competenza, created_at = raccolta). Sempre solo stati che fanno ricavo.
     *
     * @return array<string, float>
     */
    private function dailySeries(string $field, Carbon $startDate, Carbon $endDate): array
    {
        return Booking::whereIn('status', BookingStatus::revenueStatusValues())
            ->whereBetween($field, [$startDate, $endDate])
            ->selectRaw("DATE({$field}) as date, SUM(total_amount) as total")
            ->groupBy('date')
            ->orderBy('date')
            ->pluck('total', 'date')
            ->toArray();
    }

    public function revenue(Request $request): View
    {
        $rp = ReportPeriod::fromRequest($request);
        $period = $rp->key;
        $startDate = $rp->start;
        $endDate = $rp->end;

        // Ricavi = prenotazioni in stato incassato/confermato (qualsiasi canale,
        // incluse le retroattive/manuali), aggregati per data partenza.
        $revenueStatuses = BookingStatus::revenueStatusValues();

        // "transactions" qui = numero di prenotazioni che fanno ricavo nel giorno.
        $dailyRevenue = Booking::whereIn('status', $revenueStatuses)
            ->whereBetween('booking_date', [$startDate, $endDate])
            ->selectRaw('DATE(booking_date) as date, SUM(total_amount) as total, COUNT(*) as transactions')
            ->groupBy('date')
            ->orderBy('date', 'desc')
            ->get();

        $revenueByTour = Booking::with('tour')
            ->whereIn('status', $revenueStatuses)
            ->whereBetween('booking_date', [$startDate, $endDate])
            ->selectRaw('tour_id, SUM(total_amount) as total')
            ->groupBy('tour_id')
            ->orderByDesc('total')
            ->get();

        // La ripartizione per canale di incasso resta basata sui pagamenti reali
        // (Stripe/bonifico/ecc.). Le prenotazioni manuali senza pagamento confluiscono
        // in una voce "manuale/registrato" così il dato resta leggibile.
        $revenueByGateway = Payment::where('status', PaymentStatus::SUCCEEDED)
            ->whereBetween('created_at', [$startDate, $endDate])
            ->selectRaw('gateway, SUM(amount) as total, COUNT(*) as count')
            ->groupBy('gateway')
            ->get();

        $manualRevenue = Booking::whereIn('status', $revenueStatuses)
            ->whereDoesntHave('payments', fn ($q) => $q->where('status', PaymentStatus::SUCCEEDED))
            ->whereBetween('booking_date', [$startDate, $endDate])
            ->selectRaw('SUM(total_amount) as total, COUNT(*) as count')
            ->first();
        if ($manualRevenue && (float) $manualRevenue->total > 0) {
            $revenueByGateway->push((object) [
                'gateway' => 'manuale',
                'total' => (float) $manualRevenue->total,
                'count' => (int) $manualRevenue->count,
            ]);
            $revenueByGateway = $revenueByGateway->sortByDesc('total')->values();
        }

        // Grafico mensile per STAGIONE (nov → ott), con la stagione di confronto
        // sovrapposta mese per mese.
        $chartSeason = $rp->chartSeason();
        $compareSeason = $rp->compareSeason ?? $chartSeason->previous();
        $seasonChart = [
            'labels' => $this->seasonMonthLabels($chartSeason),
            'current' => ['name' => $chartSeason->name, 'values' => $this->seasonMonthlyRevenue($chartSeason)],
            'compare' => ['name' => $compareSeason->name, 'values' => $this->seasonMonthlyRevenue($compareSeason)],
        ];

        $stats = [
            'total' => Booking::whereIn('status', $revenueStatuses)
                ->whereBetween('booking_date', [$startDate, $endDate])->sum('total_amount'),
            // Incassato reale (acconti + saldi effettivamente versati) sulle stesse prenotazioni.
            'collected' => Booking::whereIn('status', $revenueStatuses)
                ->whereBetween('booking_date', [$startDate, $endDate])->sum('amount_paid'),
            'transactions' => Booking::whereIn('status', $revenueStatuses)
                ->whereBetween('booking_date', [$startDate, $endDate])->count(),
            'avg_transaction' => Booking::whereIn('status', $revenueStatuses)
                ->whereBetween('booking_date', [$startDate, $endDate])->avg('total_amount') ?? 0,
            // I rimborsi restano un dato di cassa reale (pagamenti rimborsati).
            'refunds' => Payment::where('status', PaymentStatus::REFUNDED)
                ->whereBetween('created_at', [$startDate, $endDate])->sum('amount'),
        ];

        $channels = ReportCriteria::channelBreakdown($startDate, $endDate);

        // Doppia vista + scomposizione del residuo, come nell'overview.
        $views = ReportCriteria::bothViews($startDate, $endDate);
        $outstanding = ReportCriteria::outstandingBreakdown($startDate, $endDate);
        $pastDueBookings = ReportCriteria::pastDepartureOutstanding($startDate, $endDate);
        $unregistered = ReportCriteria::unregisteredCollections($startDate, $endDate);

        return view('admin.reports.revenue', compact(
            'period', 'startDate', 'endDate',
            'rp', 'dailyRevenue', 'revenueByTour', 'revenueByGateway', 'seasonChart', 'stats', 'channels',
            'views', 'outstanding', 'pastDueBookings', 'unregistered'
        ));
    }

    public function bookings(Request $request): View
    {
        $rp = ReportPeriod::fromRequest($request);
        $period = $rp->key;
        $startDate = $rp->start;
        $endDate = $rp->end;

        $dailyBookings = Booking::whereBetween('created_at', [$startDate, $endDate])
            ->selectRaw('DATE(created_at) as date, COUNT(*) as total, SUM(seats) as passengers')
            ->groupBy('date')
            ->orderBy('date', 'desc')
            ->get();

        $bookingsByTour = Booking::with('tour')
            ->whereBetween('booking_date', [$startDate, $endDate])
            ->selectRaw('tour_id, COUNT(*) as total, SUM(seats) as passengers')
            ->groupBy('tour_id')
            ->orderByDesc('total')
            ->get();

        $bookingsByStatus = Booking::whereBetween('created_at', [$startDate, $endDate])
            ->selectRaw('status, COUNT(*) as count')
            ->groupBy('status')
            ->get()
            ->mapWithKeys(fn($item) => [$item->status->value => $item->count]);

        // Vedi timeSlotPopularity(): si raggruppa sull'orario, non sulla partenza.
        $bookingsByTimeSlot = $this->timeSlotPopularity($startDate, $endDate, 12);

        $totalBookings = Booking::whereBetween('created_at', [$startDate, $endDate])->count();
        $cancelledBookings = Booking::where('status', BookingStatus::CANCELLED)
            ->whereBetween('created_at', [$startDate, $endDate])->count();
        $cancellationRate = $totalBookings > 0 ? round(($cancelledBookings / $totalBookings) * 100, 1) : 0;

        $stats = [
            'total' => $totalBookings,
            'confirmed' => Booking::where('status', BookingStatus::CONFIRMED)
                ->whereBetween('created_at', [$startDate, $endDate])->count(),
            'completed' => Booking::where('status', BookingStatus::COMPLETED)
                ->whereBetween('created_at', [$startDate, $endDate])->count(),
            'cancelled' => $cancelledBookings,
            'passengers' => Booking::whereBetween('created_at', [$startDate, $endDate])->sum('seats'),
            'avg_passengers' => Booking::whereBetween('created_at', [$startDate, $endDate])->avg('seats') ?? 0,
            'cancellation_rate' => $cancellationRate,
        ];

        return view('admin.reports.bookings', compact(
            'rp', 'period', 'startDate', 'endDate',
            'dailyBookings', 'bookingsByTour', 'bookingsByStatus', 'bookingsByTimeSlot', 'stats'
        ));
    }

    public function occupancy(Request $request): View
    {
        $rp = ReportPeriod::fromRequest($request);
        $period = $rp->key;
        $startDate = $rp->start;
        $endDate = $rp->end;

        $tours = Tour::where('is_active', true)->get();

        $occupancyData = [];
        foreach ($tours as $tour) {
            $bookings = Booking::where('tour_id', $tour->id)
                ->whereIn('status', [BookingStatus::CONFIRMED, BookingStatus::COMPLETED])
                ->whereBetween('booking_date', [$startDate, $endDate])
                ->get();

            $totalPassengers = $bookings->sum('seats');
            $totalSlots = $bookings->count();
            $distinctDepartures = $bookings->pluck('tour_departure_id')->filter()->unique()->count();
            $capacityPerSlot = (int) ($tour->max_capacity ?? 0);
            $maxCapacity = $capacityPerSlot * max($distinctDepartures, 1);

            $occupancyData[] = [
                'tour' => $tour,
                'bookings' => $totalSlots,
                'passengers' => $totalPassengers,
                'max_capacity' => $maxCapacity,
                'occupancy_rate' => $maxCapacity > 0 ? round(($totalPassengers / $maxCapacity) * 100, 1) : 0,
                'avg_passengers' => $totalSlots > 0 ? round($totalPassengers / $totalSlots, 1) : 0,
            ];
        }

        usort($occupancyData, fn($a, $b) => $b['occupancy_rate'] <=> $a['occupancy_rate']);

        $dailyOccupancy = Booking::whereIn('status', [BookingStatus::CONFIRMED, BookingStatus::COMPLETED])
            ->whereBetween('booking_date', [$startDate, $endDate])
            ->selectRaw('DATE(booking_date) as date, SUM(seats) as passengers, COUNT(*) as bookings')
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        // Fasce orarie: si raggruppa sull'ORARIO della partenza, non sulla singola
        // partenza. Il vecchio GROUP BY tour_departure_id restituiva una riga per
        // ogni partenza e poi le etichettava con l'ora: la stessa fascia compariva
        // ripetuta N volte (di fatto "sempre 09:00", l'orario più frequente in
        // catalogo) invece di essere sommata una volta sola.
        $timeSlotPopularity = $this->timeSlotPopularity($startDate, $endDate, 8);

        $dayOfWeekStats = Booking::whereIn('status', [BookingStatus::CONFIRMED, BookingStatus::COMPLETED])
            ->whereBetween('booking_date', [$startDate, $endDate])
            ->selectRaw('DAYOFWEEK(booking_date) as day, COUNT(*) as count')
            ->groupBy('day')
            ->pluck('count', 'day')
            ->toArray();

        $stats = [
            'total_capacity_used' => array_sum(array_column($occupancyData, 'passengers')),
            'total_max_capacity' => array_sum(array_column($occupancyData, 'max_capacity')),
            'avg_occupancy' => count($occupancyData) > 0
                ? round(array_sum(array_column($occupancyData, 'occupancy_rate')) / count($occupancyData), 1)
                : 0,
            'busiest_day' => !empty($dayOfWeekStats) ? $this->getDayName(array_search(max($dayOfWeekStats), $dayOfWeekStats)) : '-',
        ];

        return view('admin.reports.occupancy', compact(
            'rp', 'period', 'startDate', 'endDate',
            'occupancyData', 'dailyOccupancy', 'timeSlotPopularity', 'dayOfWeekStats', 'stats'
        ));
    }

    /**
     * Esporta TUTTI i report in un unico file Excel multi-foglio
     * (Riepilogo, Ricavi giornalieri, Ricavi per tour, Prenotazioni, Occupazione).
     */
    public function exportExcel(Request $request, \App\Services\ReportExportService $exporter): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $rp = ReportPeriod::fromRequest($request);
        $period = $rp->key;
        $startDate = $rp->start;
        $endDate = $rp->end;

        $periodLabel = $rp->title;

        $book = $exporter->build($startDate, $endDate, $periodLabel);
        $filename = $exporter->filename($periodLabel);

        return response()->streamDownload(
            fn () => print($exporter->toString($book)),
            $filename,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    public function export(Request $request): Response
    {
        $type = $request->input('type', 'bookings');
        $rp = ReportPeriod::fromRequest($request);
        $period = $rp->key;
        $startDate = $rp->start;
        $endDate = $rp->end;

        $data = match($type) {
            'bookings' => $this->getBookingsExportData($startDate, $endDate),
            'revenue' => $this->getRevenueExportData($startDate, $endDate),
            'passengers' => $this->getPassengersExportData($startDate, $endDate),
            default => $this->getBookingsExportData($startDate, $endDate),
        };

        return $this->exportToCsv($data, $type);
    }

    /**
     * Etichette dei mesi della stagione (es. "Nov 26" … "Ott 27").
     *
     * @return list<string>
     */
    private function seasonMonthLabels(Season $season): array
    {
        $labels = [];
        $m = $season->start_date->copy()->startOfMonth();
        while ($m->lte($season->end_date)) {
            $labels[] = ucfirst($m->locale('it')->isoFormat('MMM YY'));
            $m->addMonth();
        }

        return $labels;
    }

    /**
     * Ricavi (competenza, stati di ricavo) mese per mese della stagione, in
     * ordine dal primo mese della stagione.
     *
     * @return list<float>
     */
    private function seasonMonthlyRevenue(Season $season): array
    {
        $byMonth = Booking::whereIn('status', BookingStatus::revenueStatusValues())
            ->whereBetween('booking_date', [$season->startAt(), $season->endAt()])
            ->selectRaw("DATE_FORMAT(booking_date, '%Y-%m') as ym, SUM(total_amount) as total")
            ->groupBy('ym')
            ->pluck('total', 'ym');

        $values = [];
        $m = $season->start_date->copy()->startOfMonth();
        while ($m->lte($season->end_date)) {
            $values[] = round((float) ($byMonth[$m->format('Y-m')] ?? 0), 2);
            $m->addMonth();
        }

        return $values;
    }

    /**
     * Fasce orarie più richieste, aggregate per ORARIO di partenza.
     *
     * Il bug precedente: si raggruppava per tour_departure_id (una riga per ogni
     * partenza) e solo dopo si leggeva l'orario dalla relazione. Il risultato era
     * un elenco di partenze diverse con la stessa etichetta ripetuta — in pratica
     * "sempre 09:00", perché è l'orario di gran lunga più presente in catalogo —
     * invece delle fasce sommate fra loro.
     *
     * Qui il GROUP BY sta sull'orario vero, con JOIN sulle partenze, e si contano
     * solo le prenotazioni valide (le annullate non sono "richiesta").
     *
     * @return \Illuminate\Support\Collection<int, object{time_slot:string, count:int, passengers:int}>
     */
    private function timeSlotPopularity(Carbon $startDate, Carbon $endDate, int $limit): \Illuminate\Support\Collection
    {
        return Booking::query()
            ->join('tour_departures', 'tour_departures.id', '=', 'bookings.tour_departure_id')
            ->whereIn('bookings.status', BookingStatus::revenueStatusValues())
            ->whereBetween('bookings.booking_date', [$startDate, $endDate])
            ->selectRaw("TIME_FORMAT(tour_departures.start_time, '%H:%i') as time_slot")
            ->selectRaw('COUNT(*) as count, SUM(bookings.seats) as passengers')
            ->groupBy('time_slot')
            ->orderByDesc('count')
            ->orderBy('time_slot')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => (object) [
                'time_slot' => $row->time_slot ?: 'N/A',
                'count' => (int) $row->count,
                'passengers' => (int) $row->passengers,
            ]);
    }

    private function getDayName(int $day): string
    {
        return [
            1 => 'Domenica', 2 => 'Lunedì', 3 => 'Martedì', 4 => 'Mercoledì',
            5 => 'Giovedì', 6 => 'Venerdì', 7 => 'Sabato',
        ][$day] ?? '-';
    }

    private function getBookingsExportData(Carbon $startDate, Carbon $endDate): array
    {
        $bookings = Booking::with(['tour', 'user', 'departure'])
            ->whereBetween('created_at', [$startDate, $endDate])
            ->orderBy('created_at', 'desc')
            ->get();

        $data = [['Numero', 'Data Prenotazione', 'Data Escursione', 'Orario', 'Tour', 'Cliente', 'Email', 'Posti', 'Totale', 'Stato']];

        foreach ($bookings as $booking) {
            $time = $booking->departure?->start_time;
            $data[] = [
                $booking->booking_number,
                $booking->created_at->format('d/m/Y H:i'),
                $booking->booking_date?->format('d/m/Y') ?? '-',
                $time ? Carbon::parse($time)->format('H:i') : '-',
                $booking->tour->name ?? '-',
                $booking->user->name ?? trim($booking->customer_first_name . ' ' . $booking->customer_last_name),
                $booking->user->email ?? $booking->customer_email,
                $booking->seats,
                number_format($booking->total_amount, 2, ',', '.'),
                $booking->status->value,
            ];
        }

        return $data;
    }

    private function getRevenueExportData(Carbon $startDate, Carbon $endDate): array
    {
        $payments = Payment::with('booking')
            ->where('status', PaymentStatus::SUCCEEDED)
            ->whereBetween('created_at', [$startDate, $endDate])
            ->orderBy('created_at', 'desc')
            ->get();

        $data = [['Data', 'Prenotazione', 'Gateway', 'Importo', 'Payment Intent']];

        foreach ($payments as $payment) {
            $data[] = [
                $payment->created_at->format('d/m/Y H:i'),
                $payment->booking->booking_number ?? '-',
                $payment->gateway,
                number_format($payment->amount, 2, ',', '.'),
                $payment->gateway_payment_intent ?? '-',
            ];
        }

        return $data;
    }

    private function getPassengersExportData(Carbon $startDate, Carbon $endDate): array
    {
        $bookings = Booking::with(['tour', 'user', 'departure'])
            ->whereIn('status', [BookingStatus::CONFIRMED, BookingStatus::COMPLETED])
            ->whereBetween('booking_date', [$startDate, $endDate])
            ->orderBy('booking_date', 'desc')
            ->get();

        $data = [['Data', 'Orario', 'Tour', 'Prenotazione', 'Cliente', 'Posti Prenotati']];

        foreach ($bookings as $booking) {
            $time = $booking->departure?->start_time;
            $data[] = [
                $booking->booking_date?->format('d/m/Y') ?? '-',
                $time ? Carbon::parse($time)->format('H:i') : '-',
                $booking->tour->name ?? '-',
                $booking->booking_number,
                $booking->user->name ?? trim($booking->customer_first_name . ' ' . $booking->customer_last_name),
                $booking->seats,
            ];
        }

        return $data;
    }

    /**
     * Un valore che inizia con = + - @ (o tab/a capo) viene letto da Excel
     * come formula: lo neutralizziamo con un apostrofo davanti. I numeri
     * (anche negativi) restano numeri.
     */
    public static function csvSafe(string $value): string
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) && ! is_numeric(str_replace(',', '.', $value)) && $value !== '-') {
            return "'".$value;
        }

        return $value;
    }

    private function exportToCsv(array $data, string $type): Response
    {
        $filename = "{$type}_export_" . now()->format('Y-m-d_His') . ".csv";

        $content = '';
        foreach ($data as $row) {
            $content .= implode(';', array_map(fn($cell) => '"' . str_replace('"', '""', self::csvSafe((string) $cell)) . '"', $row)) . "\n";
        }

        return response($content)
            ->header('Content-Type', 'text/csv; charset=UTF-8')
            ->header('Content-Disposition', "attachment; filename=\"{$filename}\"")
            ->header('Content-Length', strlen($content));
    }
}
