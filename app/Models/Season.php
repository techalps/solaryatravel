<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Stagione commerciale per i report.
 *
 * Regola di default: dal 1° novembre al 31 ottobre dell'anno dopo (es.
 * "Stagione 2026/27" = 01/11/2026 → 31/10/2027). Ogni stagione si può
 * modificare dall'admin (Report → Stagioni); le stagioni mancanti vengono
 * create da sole quando servono, attaccate alle esistenti senza sovrapporsi.
 */
class Season extends Model
{
    /** Mese e giorno di inizio della stagione di default. */
    public const DEFAULT_START_MONTH = 11;
    public const DEFAULT_START_DAY = 1;

    protected $fillable = ['name', 'start_date', 'end_date'];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
    ];

    /** Inizio di default della stagione che contiene $date. */
    public static function defaultStartFor(Carbon $date): Carbon
    {
        $year = $date->month >= self::DEFAULT_START_MONTH ? $date->year : $date->year - 1;

        return Carbon::create($year, self::DEFAULT_START_MONTH, self::DEFAULT_START_DAY)->startOfDay();
    }

    /** Nome di default: "Stagione 2026/27". */
    public static function defaultName(Carbon $start, Carbon $end): string
    {
        return $start->year === $end->year
            ? 'Stagione '.$start->year
            : 'Stagione '.$start->year.'/'.$end->format('y');
    }

    /**
     * Stagione che contiene $date; se non esiste la crea con la regola di
     * default, adattandola alle stagioni vicine (niente buchi, niente
     * sovrapposizioni).
     */
    public static function forDate(Carbon $date): self
    {
        $day = $date->copy()->startOfDay();

        $found = self::whereDate('start_date', '<=', $day)->whereDate('end_date', '>=', $day)->first();
        if ($found) {
            return $found;
        }

        $prev = self::whereDate('end_date', '<', $day)->orderByDesc('end_date')->first();
        $next = self::whereDate('start_date', '>', $day)->orderBy('start_date')->first();

        $start = self::defaultStartFor($day);
        if ($prev && $prev->end_date->copy()->addDay()->gt($start)) {
            $start = $prev->end_date->copy()->addDay();
        }
        $end = $start->copy()->addYear()->subDay();
        if ($end->lt($day)) {
            // Una stagione precedente accorciata a mano lascia un buco più
            // lungo di un anno: si parte dall'inizio di default.
            $start = self::defaultStartFor($day)->max($start);
            $end = $start->copy()->addYear()->subDay();
        }
        if ($next && $end->gte($next->start_date)) {
            $end = $next->start_date->copy()->subDay();
        }

        return self::create([
            'name' => self::defaultName($start, $end),
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
        ]);
    }

    public static function current(): self
    {
        return self::forDate(now());
    }

    /** Stagione precedente (quella che contiene il giorno prima dell'inizio). */
    public function previous(): self
    {
        return self::forDate($this->start_date->copy()->subDay());
    }

    /**
     * Archivio: tutte le stagioni dalla prima prenotazione a quella in corso,
     * create se mancano. Dalla più recente.
     *
     * @return Collection<int, self>
     */
    public static function archive(): Collection
    {
        $first = Booking::min('booking_date');
        $from = $first ? Carbon::parse($first) : now();

        $season = self::forDate($from);
        $current = self::current();
        $guard = 0;
        while ($season->end_date->lt($current->start_date) && $guard++ < 50) {
            $season = self::forDate($season->end_date->copy()->addDay());
        }

        return self::orderByDesc('start_date')->get();
    }

    public function isCurrent(): bool
    {
        return now()->between($this->start_date->copy()->startOfDay(), $this->end_date->copy()->endOfDay());
    }

    public function startAt(): Carbon
    {
        return $this->start_date->copy()->startOfDay();
    }

    public function endAt(): Carbon
    {
        return $this->end_date->copy()->endOfDay();
    }
}
