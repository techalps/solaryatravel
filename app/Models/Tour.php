<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Tour extends Model
{
    use HasFactory, HasUuids, SoftDeletes;
    use Concerns\HasTranslations;

    protected $fillable = [
        'translations',
        'uuid',
        'name',
        'slug',
        'description',
        'description_short',
        'duration_hours',
        'departure_point',
        'itinerary',
        'included',
        'excluded',
        'season_start',
        'season_end',
        'min_capacity',
        'max_capacity',
        'is_active',
        'booking_on_request',
        'booking_cutoff_time',
        'booking_cutoff_days',
        'min_participants_required',
        'departure_min_participants',
        'sort_order',
        'meta_title',
        'meta_description',
    ];

    /**
     * Campi che il cliente può tradurre dall'admin (admin → Impostazioni
     * per le lingue attive). L'italiano resta nelle colonne normali ed è
     * il fallback quando una traduzione manca.
     *
     * @var array<int, string>
     */
    protected array $translatable = [
        'name',
        'description_short',
        'description',
        'itinerary',
        'departure_point',
        'included',
        'excluded',
        'meta_title',
        'meta_description',
    ];

    protected $casts = [
        'translations' => 'array',
        'included' => 'array',
        'excluded' => 'array',
        'season_start' => 'date',
        'season_end' => 'date',
        'is_active' => 'boolean',
        'booking_on_request' => 'boolean',
        'min_participants_required' => 'boolean',
        'duration_hours' => 'decimal:1',
    ];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /**
     * Orario limite di prenotazione effettivo del tour ("HH:MM"): quello proprio
     * se impostato, altrimenti il default globale delle impostazioni.
     */
    public function effectiveCutoffTime(): string
    {
        $own = $this->booking_cutoff_time ? substr((string) $this->booking_cutoff_time, 0, 5) : null;
        return $own ?: \App\Support\Settings::bookingCutoffTime();
    }

    /**
     * Giorni di anticipo della chiusura prenotazioni (0 = il giorno stesso):
     * quelli propri del tour se impostati, altrimenti il default globale.
     */
    /**
     * Minimo partecipanti perché una partenza sia garantita, oppure null se il
     * tour non lo prevede (tour su richiesta o interruttore spento).
     */
    public function departureMinimum(): ?int
    {
        if ($this->booking_on_request || ! ($this->min_participants_required ?? true)) {
            return null;
        }

        return $this->departure_min_participants
            ? (int) $this->departure_min_participants
            : \App\Support\Settings::minParticipants();
    }

    public function effectiveCutoffDays(): int
    {
        return $this->booking_cutoff_days !== null
            ? (int) $this->booking_cutoff_days
            : \App\Support\Settings::bookingCutoffDays();
    }

    /**
     * Scadenza entro cui si può prenotare la partenza $departureAt: l'orario
     * limite applicato a N giorni prima della partenza (N = effectiveCutoffDays).
     * Es. partenza 10/07, 1 giorno, 22:00 → prenotabile fino al 09/07 22:00.
     * Con 0 giorni si prenota il giorno stesso fino all'orario, ma mai oltre
     * l'orario di partenza (0 giorni + 22:00 su una partenza delle 10:00 →
     * chiude alle 10:00).
     */
    public function bookingDeadlineFor(\Carbon\Carbon $departureAt): \Carbon\Carbon
    {
        [$h, $m] = array_map('intval', explode(':', $this->effectiveCutoffTime()));

        $deadline = $departureAt->copy()->subDays($this->effectiveCutoffDays())->setTime($h, $m, 0);

        return $deadline->gt($departureAt) ? $departureAt->copy() : $deadline;
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    // Relationships
    public function images(): HasMany
    {
        return $this->hasMany(TourImage::class)->orderBy('sort_order');
    }

    public function ageBrackets(): HasMany
    {
        return $this->hasMany(TourAgeBracket::class)->orderBy('sort_order');
    }

    public function periods(): HasMany
    {
        return $this->hasMany(TourPeriod::class)->orderBy('sort_order')->orderBy('start_date');
    }

    public function catamaranBlocks(): HasMany
    {
        return $this->hasMany(TourCatamaranBlock::class)->orderBy('start_date');
    }

    public function departures(): HasMany
    {
        return $this->hasMany(TourDeparture::class);
    }

    /**
     * Catamarani associati esplicitamente a questo tour.
     * Se vuoto, il tour può essere operato da TUTTI i catamarani attivi.
     */
    public function catamarans(): BelongsToMany
    {
        return $this->belongsToMany(Catamaran::class, 'tour_catamaran')
            ->withPivot('priority')
            ->orderByPivot('priority');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    // Scopes
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }

    // Accessors
    public function getPrimaryImageAttribute(): ?TourImage
    {
        return $this->images->firstWhere('is_primary', true) ?? $this->images->first();
    }

    /**
     * Restituisce i catamarani utilizzabili per il tour (espliciti se presenti,
     * altrimenti tutti i catamarani attivi).
     *
     * @return \Illuminate\Support\Collection<int, Catamaran>
     */
    public function operatingCatamarans()
    {
        if ($this->catamarans()->exists()) {
            return $this->catamarans()->where('is_active', true)->get();
        }

        return Catamaran::active()->ordered()->get();
    }

    /**
     * Capacità totale teorica = somma capacity dei catamarani operativi.
     */
    public function getTotalCapacityAttribute(): int
    {
        return (int) $this->operatingCatamarans()->sum('capacity');
    }

    /**
     * Prezzo "from" (più basso tra le fasce d'età, escludendo le gratuite).
     * Considera tutte le fasce associate al tour (sia legate a un periodo
     * sia "orfane" — vecchio sistema).
     */
    public function getPriceFromAttribute(): ?float
    {
        $prices = $this->periods->where('base_price', '>', 0)->pluck('base_price');
        return $prices->isEmpty() ? null : (float) $prices->min();
    }
}
