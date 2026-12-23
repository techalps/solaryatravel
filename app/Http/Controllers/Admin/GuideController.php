<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;

class GuideController extends Controller
{
    /**
     * Indice dei capitoli della guida operativa.
     * 'slug' => [titolo, icona bootstrap, descrizione breve].
     *
     * Per aggiungere un capitolo: aggiungi una voce qui e crea la vista
     * resources/views/admin/guide/pages/{slug}.blade.php.
     */
    public const TOPICS = [
        'introduzione' => [
            'title' => 'Introduzione',
            'icon' => 'bi-book',
            'desc' => 'Panoramica del gestionale e come muoversi.',
        ],
        'notifiche' => [
            'title' => 'Centro notifiche',
            'icon' => 'bi-bell',
            'desc' => 'Campanella, avvisi a schermo e stato letto per operatore.',
        ],
        'prenotazioni' => [
            'title' => 'Creare una prenotazione',
            'icon' => 'bi-journal-plus',
            'desc' => 'Prenotazioni manuali, modifiche, completamento e contatto WhatsApp.',
        ],
        'uso-esclusivo' => [
            'title' => 'Riservare un catamarano',
            'icon' => 'bi-water',
            'desc' => 'Uso esclusivo: periodo, orari e più catamarani.',
        ],
        'catamarani-posti' => [
            'title' => 'Catamarani e posti',
            'icon' => 'bi-people',
            'desc' => 'Come vengono assegnati i posti e gestita la capienza.',
        ],
        'pagamenti-stati' => [
            'title' => 'Pagamenti e stati',
            'icon' => 'bi-credit-card',
            'desc' => 'Stati della prenotazione, acconto, bonifico, link Stripe.',
        ],
        'agenzie-b2b' => [
            'title' => 'Agenzie B2B e commissioni',
            'icon' => 'bi-briefcase',
            'desc' => 'Portale agenzie, provvigioni, referral e liquidazione mensile.',
        ],
        'report' => [
            'title' => 'Report e statistiche',
            'icon' => 'bi-bar-chart',
            'desc' => 'Cosa mostra ogni scheda e voce: ricavi, prenotazioni, occupazione.',
        ],
        'documenti' => [
            'title' => "Documenti d'identità",
            'icon' => 'bi-person-vcard',
            'desc' => 'Obbligo documento per ogni passeggero, scadenza, modifica.',
        ],
        'ruolo-skipper' => [
            'title' => 'Ruolo Skipper',
            'icon' => 'bi-qr-code-scan',
            'desc' => 'Account di bordo che vede solo l\'Imbarco: come crearlo e cosa può fare.',
        ],
        'sito-inglese' => [
            'title' => 'Sito in inglese',
            'icon' => 'bi-translate',
            'desc' => 'Come funziona la versione EN e cosa succede se modifichi i testi dei tour.',
        ],
        'chat-faq' => [
            'title' => 'Chat FAQ',
            'icon' => 'bi-chat-dots',
            'desc' => 'Domande frequenti nella chat del sito, traduzioni e passaggio a WhatsApp.',
        ],
        'impostazioni' => [
            'title' => 'Impostazioni',
            'icon' => 'bi-gear',
            'desc' => 'Acconto, bonifico, contatti WhatsApp e opzioni del sito.',
        ],
    ];

    public function index(): View
    {
        return view('admin.guide.index', ['topics' => self::TOPICS]);
    }

    public function show(string $topic): View|RedirectResponse
    {
        if (! array_key_exists($topic, self::TOPICS)) {
            return redirect()->route('admin.guide.index');
        }

        return view('admin.guide.show', [
            'topics' => self::TOPICS,
            'current' => $topic,
            'meta' => self::TOPICS[$topic],
        ]);
    }
}
