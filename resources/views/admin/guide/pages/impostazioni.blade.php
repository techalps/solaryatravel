<h2>Impostazioni che cambiano il comportamento</h2>
<p>
    Dalla sezione <strong>Impostazioni</strong> attivi o disattivi alcune funzioni. Quando un'opzione è
    spenta, le scelte e le card collegate spariscono dal sistema.
</p>

<h2>Acconto</h2>
<ul>
    <li>Se attivo, il cliente può pagare una <strong>percentuale</strong> come acconto e saldare in seguito.</li>
    <li>Compare lo stato "Acconto versato" e la relativa card nel riepilogo prenotazioni.</li>
    <li>La percentuale dell'acconto si imposta nelle stesse impostazioni.</li>
</ul>

<h2>Bonifico bancario</h2>
<ul>
    <li>Se attivo, il cliente può scegliere il bonifico: riceve le coordinate e le istruzioni via email.</li>
    <li>La prenotazione resta in "Attesa bonifico" finché non confermi l'incasso.</li>
</ul>

<h2>Numero WhatsApp</h2>
<ul>
    <li>Nel gruppo <strong>Contatti</strong> imposti il numero su cui i clienti vi scrivono.</li>
    <li>Scrivilo con il prefisso internazionale, ad esempio <code>+39 345 088 4743</code>.</li>
    <li>
        È il numero usato da <strong>tutto il sito</strong>: header, footer, pagine tour, home,
        privacy e termini, il pulsante <em>Parla con un operatore</em> della
        <a href="{{ route('admin.guide.show', 'chat-faq') }}">chat FAQ</a>, più il pulsante
        "Scrivici su WhatsApp" sulle prenotazioni e nell'email dei biglietti.
    </li>
    <li>
        <strong>Cambiando numero, si aggiorna da solo in tutti quei punti.</strong> Non serve
        intervenire sul codice né rifare il sito.
    </li>
    <li>
        Se il campo è vuoto viene usato il numero storico come ripiego, così i contatti non
        spariscono mai dal sito.
    </li>
    <li>Non serve nessun abbonamento: è un normale link che apre WhatsApp con il messaggio già scritto.</li>
</ul>

<h2>Chiusura prenotazioni</h2>
<ul>
    <li>
        Decidi <strong>quanti giorni prima</strong> della partenza e <strong>fino a che ora</strong>
        si può prenotare. Esempio: 1 giorno e 22:00 → una partenza del 10/07 si prenota fino
        alle 22:00 del 09/07.
    </li>
    <li>
        Con <strong>0 giorni</strong> si prenota anche il giorno stesso, fino all'orario scelto. Se
        l'orario è dopo la partenza, le prenotazioni chiudono comunque all'ora di partenza.
    </li>
    <li>
        Il valore globale vale per tutti i tour. Nella tabella "Chiusura prenotazioni per tour"
        puoi dare a un singolo tour giorni e orario diversi; lascia vuoto per usare quello globale.
    </li>
    <li>Vale su sito, portale agenzie e widget. Dall'admin puoi sempre inserire prenotazioni anche dopo la chiusura.</li>
</ul>

<h2>Extra a quantità</h2>
<ul>
    <li>
        Il cliente sceglie <strong>quante unità</strong> di ogni extra vuole, anche meno dei passeggeri
        (es. 2 pranzi su 4 persone). Il prezzo è prezzo × quantità.
    </li>
    <li>
        Il massimo dipende dal tipo prezzo dell'extra (Admin → Extra): <strong>per persona</strong> fino al
        numero di passeggeri; <strong>per unità</strong> fino alla "Quantità massima" (vuota = 10);
        <strong>per prenotazione</strong> fino alla "Quantità massima" (vuota = 1, si sceglie con una spunta).
    </li>
    <li>Un extra disattivato non si può più aggiungere, nemmeno forzando il modulo.</li>
</ul>

<h2>Garanzia cancellazione</h2>
<ul>
    <li>
        È un extra speciale che trovi in Admin → Extra con il badge <strong>Garanzia</strong>: da lì ne cambi
        prezzo, nome, traduzioni e la accendi o spegni con "Attivo".
    </li>
    <li>
        Nel modulo di prenotazione (sito, agenzie, widget) compare come spunta separata. È facoltativa,
        ma se scelta vale per <strong>tutti i passeggeri</strong> che occupano un posto.
    </li>
    <li>I codici sconto non la riducono.</li>
    <li>
        In caso di annullamento la garanzia <strong>non si rimborsa mai</strong>. Se il cliente annulla almeno
        N ore prima della partenza (Impostazioni → "Garanzia cancellazione: rimborso fino a", default 24)
        riceve il 100% del resto; più tardi valgono le penali normali sul resto.
    </li>
    <li>
        Nel modale di annullamento della prenotazione vedi se la garanzia copre l'annullamento; nelle
        email di annullamento compare come riga a parte.
    </li>
    <li>
        La sezione 5 dei Termini e condizioni ora si aggiorna da sola con le penali impostate e, se la
        garanzia è attiva, con le sue condizioni.
    </li>
</ul>

<h2>Minimo partecipanti e conferma delle partenze</h2>
<ul>
    <li>
        In Impostazioni → "Minimo partecipanti" imposti il minimo (es. 6) e entro quante ore prima della
        partenza si verifica. Il testo dell'avviso si aggiorna da solo in tutte le lingue.
    </li>
    <li>
        Nella scheda di ogni tour c'è l'interruttore <strong>Minimo partecipanti</strong> e un minimo proprio
        (vuoto = quello delle Impostazioni). I tour su richiesta non hanno mai il minimo.
    </li>
    <li>
        Una partenza è <strong>confermata</strong> quando i partecipanti paganti (acconto o saldo incassato)
        raggiungono il minimo, oppure quando la confermi tu a mano.
    </li>
    <li>
        Se non è ancora confermata, prima del pagamento il cliente (e l'agenzia) vede "Partenza non ancora
        garantita", quanti partecipanti mancano e un pulsante WhatsApp per chiedervi una partenza già
        confermata. Lo stesso avviso compare nella pagina di pagamento, dopo il pagamento e nelle email.
    </li>
    <li>
        Nel calendario di prenotazione del sito le date con una partenza confermata hanno un
        <strong>pallino verde</strong>, e l'orario confermato ha la spunta.
    </li>
    <li>
        In Assegnazione catamarani ogni partenza ha il badge "Partenza confermata" o "Sotto il minimo" con
        il conteggio (es. 4/6). Aprendo la partenza trovi i comandi:
        <strong>Conferma partenza</strong> (anche sotto il minimo), <strong>Togli conferma manuale</strong> e
        <strong>Annulla partenza e rimborsa tutti</strong>.
    </li>
    <li>
        "Annulla partenza e rimborsa tutti" annulla ogni prenotazione attiva della partenza, rimborsa per
        intero quanto versato (garanzia compresa), manda l'email di annullamento a ogni cliente e rende la
        partenza non più prenotabile. I rimborsi con carta partono da soli su Stripe; quelli a bonifico sono
        elencati nel messaggio finale e vanno fatti a mano.
    </li>
</ul>

<h2>Altre opzioni</h2>
<ul>
    <li>Dati bancari per il bonifico, mittente email, e parametri generali del sito.</li>
</ul>

<div class="guide-warn">
    Le modifiche alle impostazioni hanno effetto immediato sul sito e sull'admin. Verifica sempre
    l'effetto su una prenotazione di prova prima di comunicarlo ai clienti.
</div>
