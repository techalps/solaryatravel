<?php

namespace App\Models;

use App\Support\FaqChat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Una domanda frequente della chat del sito.
 *
 * Domanda e risposta sono tradotte dall'admin per le lingue attive; una
 * traduzione mancante ricade sull'italiano (trait HasTranslations).
 */
class Faq extends Model
{
    use Concerns\HasTranslations;

    /** Lunghezza massima della risposta: è un messaggio di chat, non una pagina. */
    public const ANSWER_MAX_LENGTH = 2000;

    protected $fillable = [
        'question',
        'answer',
        'translations',
        'sort_order',
        'is_active',
    ];

    /** @var array<int, string> */
    protected array $translatable = [
        'question',
        'answer',
    ];

    protected $casts = [
        'translations' => 'array',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    protected static function booted(): void
    {
        // Il sito legge le FAQ da cache: ogni modifica la invalida.
        static::saved(fn () => FaqChat::flush());
        static::deleted(fn () => FaqChat::flush());
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }
}
