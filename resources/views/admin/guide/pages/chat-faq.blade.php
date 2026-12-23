<h2>Cos'è la chat FAQ</h2>
<p>
    Sul sito, in basso a destra, c'è un bottone che apre una chat con le <strong>domande frequenti</strong>.
    Il visitatore sceglie una domanda (o la cerca scrivendo) e la risposta compare come un messaggio.
    Non c'è intelligenza artificiale: la chat mostra <strong>solo le risposte che scrivete voi</strong>,
    quindi non può inventare nulla.
</p>
<p>
    In fondo alla chat c'è sempre il pulsante verde <em>Parla con un operatore</em>: apre WhatsApp verso il
    numero di Solarya (quello in <a href="{{ route('admin.settings') }}">Impostazioni</a>) con il messaggio già scritto.
    Se il visitatore ha cercato qualcosa senza trovarlo, nel messaggio c'è anche la sua domanda, così chi
    risponde sa subito di cosa si parla.
</p>

<h2>Aggiungere e modificare le domande</h2>
<ol>
    <li>Apri <a href="{{ route('admin.faqs.index') }}">Gestione → Chat FAQ</a> e premi <em>Nuova domanda</em>.</li>
    <li>Scrivi la <strong>domanda</strong> come la farebbe un cliente (es. <em>Dove si trova il punto d'imbarco?</em>)
        e la <strong>risposta</strong> come un messaggio breve. Gli a capo restano; un indirizzo che inizia con
        <code>https://</code> diventa un link cliccabile.</li>
    <li>Salva: si apre la pagina di modifica con le <strong>traduzioni</strong> (vedi sotto).</li>
</ol>
<p>
    Nella lista puoi <strong>trascinare</strong> le righe con l'icona <i class="bi bi-grip-vertical"></i> per
    cambiare l'ordine in cui le domande compaiono nella chat: mettete in cima quelle che arrivano più spesso.
</p>

<h2>Traduzioni</h2>
<p>
    Per ogni lingua attiva del sito (in <a href="{{ route('admin.settings') }}#sec-locales">Impostazioni → Lingue</a>)
    c'è una scheda con domanda e risposta da tradurre, con il testo italiano accanto come riferimento.
    Il visitatore vede la chat nella lingua in cui sta navigando.
</p>
<ul>
    <li>Un campo <strong>lasciato vuoto</strong> mostra il testo italiano: la chat non resta mai senza risposta.</li>
    <li>Nella lista, i badge <span class="badge rounded-pill bg-warning-subtle text-warning-emphasis">EN 1/2</span>
        indicano cosa manca ancora; diventano verdi quando la domanda è tradotta del tutto.</li>
    <li>Se modificate il testo italiano, ricordatevi di aggiornare anche le traduzioni.</li>
</ul>

<h2>Mostrare o nascondere</h2>
<ul>
    <li>Il pulsante <i class="bi bi-pause-circle"></i> su una riga <strong>nasconde quella domanda</strong> senza
        cancellarla (utile per una risposta stagionale o da rivedere). Lo stesso interruttore c'è nella pagina di modifica.</li>
    <li><em>Spegni la chat</em>, in cima alla pagina, toglie il bottone da tutto il sito; <em>Accendi la chat</em>
        lo rimette.</li>
    <li>Se non c'è nessuna domanda attiva, il bottone non compare anche con la chat accesa.</li>
</ul>

<div class="guide-tip">
    Le domande da cui conviene partire: punto d'imbarco e orario di ritrovo, cosa portare, cosa è incluso,
    bambini e animali, cosa succede col maltempo, cancellazione e Garanzia cancellazione, metodi di pagamento.
</div>

<div class="guide-warn">
    Le risposte sono testo pubblico: non scriveteci dati riservati (IBAN interni, password, numeri personali).
    Per l'IBAN dei bonifici vale quello in Impostazioni, che il cliente riceve nella prenotazione.
</div>
