<?php

/*
 * Messaggi di validazione ed errore del form di prenotazione pubblico
 * (App\Livewire\Public\BookingForm).
 */

return [

    'validation' => [
        'terms' => 'Devi accettare i termini e condizioni.',
        'adult_first_name' => 'Inserisci il nome di ogni adulto.',
        'adult_last_name' => 'Inserisci il cognome di ogni adulto.',
        'child_first_name' => 'Inserisci il nome di ogni bambino.',
        'child_last_name' => 'Inserisci il cognome di ogni bambino.',
        'doc_type_required' => 'Scegli il tipo di documento per ogni passeggero.',
        'doc_type_invalid' => 'Tipo di documento non valido.',
        'doc_number_required' => 'Inserisci il numero del documento di ogni passeggero.',
        'doc_country_required' => 'Indica lo Stato di emissione del documento.',
        'doc_place_required' => 'Indica il luogo di emissione del documento.',
        'doc_province_required' => 'Seleziona la provincia di emissione.',
    ],

    'errors' => [
        'account_exists' => 'Esiste già un account con questa email. Accedi prima di proseguire, oppure deseleziona "Crea un account".',
        'no_date' => 'Seleziona una data di partenza.',
        'departure_unavailable' => 'Questa partenza non è più disponibile.',
        'generic' => 'Si è verificato un errore imprevisto. Riprova oppure scrivici su WhatsApp.',
        'too_many_attempts' => 'Hai creato troppe prenotazioni in poco tempo. Riprova più tardi o scrivici su WhatsApp.',
        'bookings_closed' => 'Le prenotazioni per questa partenza sono chiuse (chiusura: :deadline).',
        'need_adult' => 'Serve almeno un adulto.',
        'children_dob' => 'Controlla le date di nascita dei bambini: ognuna deve corrispondere a una riduzione disponibile.',
        'invalid_date' => 'Data non valida.',
        'dob_after_departure' => 'La data di nascita deve essere precedente alla data di partenza.',
    ],

    'discount' => [
        'user_limit' => 'Hai già usato questo codice sconto il numero massimo di volte consentito.',
        'invalid' => 'Codice non valido o scaduto.',
        'applied' => 'Codice applicato correttamente.',
    ],

    'doc_types' => [
        'carta_identita' => 'Carta d\'identità',
        'passaporto' => 'Passaporto',
        'patente' => 'Patente di guida',
    ],

];
