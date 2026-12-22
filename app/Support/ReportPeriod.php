<?php

namespace App\Support;

use App\Models\Season;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Periodo dei report e periodo di confronto, letti dalla richiesta.
 *
 * Parametri:
 *  - period:  today | week | month | quarter | year | all | season | custom
 *  - season:  id della stagione (con period=season; default quella in corso)
 *  - from/to: date Y-m-d (con period=custom)
 *  - compare: id della stagione da confrontare (con period=season; default la
 *             precedente)
 *
 * Il confronto dei periodi di calendario resta "allineato" (mese su mese,
 * anno su anno); per l'intervallo personalizzato è l'intervallo di pari durata
 * subito prima.
 */
class ReportPeriod
{
    public const PERIODS = ['today', 'week', 'month', 'quarter', 'year', 'all', 'season', 'custom'];

    public function __construct(
        public string $key,
        public Carbon $start,
        public Carbon $end,
        public string $title,
        public Carbon $compareStart,
        public Carbon $compareEnd,
        public ?string $compareLabel,
        public ?Season $season = null,
        public ?Season $compareSeason = null,
    ) {}

    public static function fromRequest(Request $request): self
    {
        $key = (string) $request->input('period', 'month');
        if (! in_array($key, self::PERIODS, true)) {
            $key = 'month';
        }

        if ($key === 'season') {
            $season = ($id = $request->integer('season')) ? Season::find($id) : null;
            $season ??= Season::current();

            $compare = ($cid = $request->integer('compare')) ? Season::find($cid) : null;
            if (! $compare || $compare->is($season)) {
                $compare = $season->previous();
            }

            return new self(
                'season', $season->startAt(), $season->endAt(),
                $season->name.($season->isCurrent() ? ' (in corso)' : ''),
                $compare->startAt(), $compare->endAt(), $compare->name,
                $season, $compare,
            );
        }

        if ($key === 'custom') {
            $from = self::parseDate($request->input('from'));
            $to = self::parseDate($request->input('to'));
            if ($from && $to) {
                if ($from->gt($to)) {
                    [$from, $to] = [$to, $from];
                }
                $start = $from->startOfDay();
                $end = $to->endOfDay();
                $days = (int) $start->diffInDays($end->copy()->startOfDay()) + 1;
                $prevEnd = $start->copy()->subDay()->endOfDay();
                $prevStart = $prevEnd->copy()->subDays($days - 1)->startOfDay();

                return new self(
                    'custom', $start, $end,
                    'Dal '.$start->format('d/m/Y').' al '.$end->format('d/m/Y'),
                    $prevStart, $prevEnd,
                    'dal '.$prevStart->format('d/m/Y').' al '.$prevEnd->format('d/m/Y'),
                );
            }
            $key = 'month'; // date mancanti o non valide
        }

        [$start, $end, $title] = match ($key) {
            'today' => [now()->startOfDay(), now()->endOfDay(), 'Oggi'],
            'week' => [now()->startOfWeek(), now()->endOfWeek(), 'Questa settimana'],
            'quarter' => [now()->startOfQuarter(), now()->endOfQuarter(), 'Questo trimestre'],
            'year' => [now()->startOfYear(), now()->endOfYear(), "Quest'anno"],
            'all' => [Carbon::createFromDate(2020, 1, 1)->startOfDay(), now()->endOfYear(), 'Tutto lo storico'],
            default => [now()->startOfMonth(), now()->endOfMonth(), 'Questo mese'],
        };

        [$cStart, $cEnd, $cLabel] = match ($key) {
            'today' => [now()->subDay()->startOfDay(), now()->subDay()->endOfDay(), 'ieri'],
            'week' => [now()->subWeek()->startOfWeek(), now()->subWeek()->endOfWeek(), 'settimana precedente'],
            'quarter' => [now()->subQuarter()->startOfQuarter(), now()->subQuarter()->endOfQuarter(), 'trimestre precedente'],
            'year' => [now()->subYear()->startOfYear(), now()->subYear()->endOfYear(), 'anno precedente'],
            // Nessun periodo precedente sensato: finestra vuota (delta assente).
            'all' => [Carbon::createFromDate(2019, 12, 31)->startOfDay(), Carbon::createFromDate(2019, 12, 31)->startOfDay(), null],
            default => [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth(), 'mese precedente'],
        };

        return new self($key, $start, $end, $title, $cStart, $cEnd, $cLabel);
    }

    private static function parseDate(mixed $value): ?Carbon
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        try {
            return Carbon::createFromFormat('Y-m-d', $value);
        } catch (\Throwable) {
            return null;
        }
    }

    /** Parametri da riportare nei link fra le schede dei report. */
    public function query(): array
    {
        return match ($this->key) {
            'season' => array_filter([
                'period' => 'season',
                'season' => $this->season?->id,
                'compare' => $this->compareSeason?->id,
            ]),
            'custom' => [
                'period' => 'custom',
                'from' => $this->start->toDateString(),
                'to' => $this->end->toDateString(),
            ],
            default => ['period' => $this->key],
        };
    }

    /**
     * Stagione su cui disegnare il grafico mensile (nov → ott): quella scelta,
     * altrimenti quella che contiene l'inizio del periodo.
     */
    public function chartSeason(): Season
    {
        return $this->season ?? Season::forDate($this->start);
    }
}
