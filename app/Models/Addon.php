<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Addon extends Model
{
    use HasFactory, HasUuids, SoftDeletes;
    use Concerns\HasTranslations;

    /** Extra normale: il cliente sceglie la quantità. */
    public const KIND_STANDARD = 'standard';

    /**
     * Garanzia cancellazione: vale sempre per TUTTI i passeggeri (quantità non
     * modificabile), non è rimborsabile e consente il rimborso del resto fino a
     * N ore prima della partenza (Settings::guaranteeHours()).
     */
    public const KIND_CANCELLATION_GUARANTEE = 'cancellation_guarantee';

    protected $fillable = [
        'translations',
        'uuid',
        'name',
        'slug',
        'description',
        'price',
        'price_type',
        'kind',
        'max_quantity',
        'is_active',
        'requires_advance_booking',
        'advance_hours',
        'image_path',
        'sort_order',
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
        'description',
    ];

    protected $casts = [
        'translations' => 'array',
        'price' => 'decimal:2',
        'is_active' => 'boolean',
        'requires_advance_booking' => 'boolean',
    ];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function bookings(): BelongsToMany
    {
        // La pivot booking_addons ha solo created_at: withTimestamps() secco
        // fa cercare anche booking_addons.updated_at, che non esiste, e ogni
        // query sulla relazione va in errore.
        return $this->belongsToMany(Booking::class, 'booking_addons')
            ->withPivot(['quantity', 'unit_price', 'total_price', 'created_at']);
    }

    // Scopes
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order');
    }

    /** Solo gli extra normali (esclude la Garanzia cancellazione). */
    public function scopeStandard($query)
    {
        return $query->where('kind', self::KIND_STANDARD);
    }

    public function isCancellationGuarantee(): bool
    {
        return $this->kind === self::KIND_CANCELLATION_GUARANTEE;
    }

    /** La Garanzia cancellazione, se attiva. */
    public static function activeGuarantee(): ?self
    {
        return self::active()->where('kind', self::KIND_CANCELLATION_GUARANTEE)->first();
    }

    /** Tetto di default per gli extra "per unità" senza quantità massima. */
    public const DEFAULT_MAX_UNITS = 10;

    /**
     * Quantità massima selezionabile per una prenotazione con $persons
     * passeggeri:
     * - a persona: non più dei passeggeri (e del max_quantity se impostato);
     * - per unità: max_quantity, o DEFAULT_MAX_UNITS se vuoto;
     * - a prenotazione: max_quantity, o 1 se vuoto (es. fotografo).
     */
    public function maxQuantityFor(int $persons): int
    {
        $own = ($this->max_quantity !== null && (int) $this->max_quantity > 0) ? (int) $this->max_quantity : null;

        return match ($this->price_type) {
            'per_person' => $own !== null ? min(max(0, $persons), $own) : max(0, $persons),
            'per_unit' => $own ?? self::DEFAULT_MAX_UNITS,
            default => $own ?? 1,
        };
    }

    // Helpers
    public function calculatePrice(int $quantity, int $persons = 1, int $days = 1): float
    {
        return match($this->price_type) {
            'per_booking' => $this->price * $quantity,
            'per_person' => $this->price * $quantity * $persons,
            'per_day' => $this->price * $quantity * $days,
            default => $this->price * $quantity,
        };
    }

    public function getPriceTypeLabel(): string
    {
        return match($this->price_type) {
            'per_booking' => 'per prenotazione',
            'per_person' => 'per persona',
            'per_unit' => 'per unità',
            'per_day' => 'per giorno',
            default => '',
        };
    }
}
