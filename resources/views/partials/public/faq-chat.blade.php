{{--
    Chat delle domande frequenti (senza AI).

    Le FAQ attive arrivano già tradotte nella lingua del visitatore e stanno
    tutte nella pagina: niente chiamate al server, niente cookie. Il visitatore
    sceglie o cerca una domanda e legge la risposta come messaggio; se non la
    trova passa a un operatore su WhatsApp con il messaggio precompilato.

    Domande e risposte si gestiscono da Admin → Chat FAQ.
--}}
@php
    $faqChatItems = \App\Support\FaqChat::enabled() ? \App\Support\FaqChat::items() : [];
@endphp

@if ($faqChatItems !== [])
    @php
        // Numero WhatsApp senza testo: il messaggio lo aggiunge lo script,
        // includendo la domanda cercata dal visitatore se non ha trovato risposta.
        $faqChatWa = \App\Support\WhatsApp::businessLink();
        $faqChatConfig = [
            'items' => $faqChatItems,
            'whatsapp' => $faqChatWa,
            'text' => [
                'other' => __('faq_chat.other'),
                'suggestions' => __('faq_chat.suggestions'),
                'noResults' => __('faq_chat.no_results'),
                'waMessage' => __('faq_chat.whatsapp_message'),
                'waMessageQuery' => __('faq_chat.whatsapp_message_query'),
            ],
        ];
    @endphp

    <div id="faq-chat" class="faq-chat" data-open="false">
        <div class="faq-chat__panel" id="faq-chat-panel" role="dialog" aria-modal="false"
             aria-labelledby="faq-chat-title" hidden>
            <div class="faq-chat__head">
                <span class="faq-chat__avatar" aria-hidden="true"><i class="fa-solid fa-sailboat"></i></span>
                <div class="faq-chat__head-text">
                    <strong id="faq-chat-title">{{ __('faq_chat.title') }}</strong>
                    <span>{{ __('faq_chat.subtitle') }}</span>
                </div>
                <button type="button" class="faq-chat__close" data-faq-close aria-label="{{ __('faq_chat.close_label') }}">
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
            </div>

            <div class="faq-chat__body" id="faq-chat-body" aria-live="polite">
                <div class="faq-chat__msg faq-chat__msg--bot">{{ __('faq_chat.welcome') }}</div>
            </div>

            <div class="faq-chat__suggest">
                <div class="faq-chat__suggest-title" id="faq-chat-suggest-title">{{ __('faq_chat.suggestions') }}</div>
                <div class="faq-chat__chips" id="faq-chat-chips"></div>
            </div>

            <div class="faq-chat__foot">
                <form class="faq-chat__search" id="faq-chat-search" role="search">
                    <label for="faq-chat-input" class="visually-hidden">{{ __('faq_chat.search_label') }}</label>
                    <input type="search" id="faq-chat-input" autocomplete="off" maxlength="200"
                           placeholder="{{ __('faq_chat.search_placeholder') }}">
                    <button type="submit" aria-label="{{ __('faq_chat.search_label') }}">
                        <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                    </button>
                </form>
                @if ($faqChatWa)
                    <a class="faq-chat__operator" id="faq-chat-operator" href="{{ $faqChatWa }}" target="_blank" rel="noopener">
                        <i class="fa-brands fa-whatsapp" aria-hidden="true"></i>
                        <span><small>{{ __('faq_chat.operator_hint') }}</small>{{ __('faq_chat.operator_cta') }}</span>
                    </a>
                @endif
            </div>
        </div>

        <button type="button" class="faq-chat__toggle" id="faq-chat-toggle"
                aria-controls="faq-chat-panel" aria-expanded="false"
                aria-label="{{ __('faq_chat.open_label') }}" title="{{ __('faq_chat.open_label') }}">
            <i class="fa-solid fa-comments faq-chat__icon-open" aria-hidden="true"></i>
            <i class="fa-solid fa-xmark faq-chat__icon-close" aria-hidden="true"></i>
        </button>
    </div>

    <script type="application/json" id="faq-chat-data">@json($faqChatConfig)</script>

    <style>
        .faq-chat { --faq-bottom: var(--faq-chat-bottom, 24px); font-size: 15px; }
        .faq-chat__toggle {
            position: fixed; right: 24px; bottom: var(--faq-bottom); z-index: 1038;
            width: 58px; height: 58px; border-radius: 50%; border: 0;
            background: var(--tg-theme-primary); color: #fff; font-size: 1.45rem;
            display: inline-flex; align-items: center; justify-content: center;
            box-shadow: 0 8px 24px rgba(14,27,51,.28); cursor: pointer;
            transition: transform .2s ease, box-shadow .2s ease;
        }
        .faq-chat__toggle:hover { transform: translateY(-2px); box-shadow: 0 12px 28px rgba(14,27,51,.32); }
        .faq-chat__toggle:focus-visible { outline: 3px solid #fff; outline-offset: 2px; box-shadow: 0 0 0 6px var(--tg-theme-primary); }
        .faq-chat__icon-close { display: none; }
        .faq-chat[data-open="true"] .faq-chat__icon-open { display: none; }
        .faq-chat[data-open="true"] .faq-chat__icon-close { display: inline; }

        .faq-chat__panel {
            position: fixed; right: 24px; bottom: calc(var(--faq-bottom) + 72px); z-index: 1038;
            width: 370px; max-height: min(600px, calc(100dvh - var(--faq-bottom) - 96px));
            display: flex; flex-direction: column; overflow: hidden;
            background: #fff; border-radius: 18px; box-shadow: 0 18px 48px rgba(14,27,51,.22);
            animation: faq-chat-in .2s ease-out;
        }
        .faq-chat__panel[hidden] { display: none; }
        @keyframes faq-chat-in { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: none; } }
        @media (prefers-reduced-motion: reduce) {
            .faq-chat__panel { animation: none; }
            .faq-chat__toggle { transition: none; }
        }

        .faq-chat__head {
            display: flex; align-items: center; gap: 10px; padding: 14px 14px 14px 16px;
            background: var(--tg-theme-secondary, #0E1B33); color: #fff;
        }
        .faq-chat__avatar {
            width: 38px; height: 38px; border-radius: 50%; flex-shrink: 0;
            background: rgba(255,255,255,.14); display: inline-flex; align-items: center; justify-content: center;
        }
        .faq-chat__head-text { display: flex; flex-direction: column; line-height: 1.25; min-width: 0; flex: 1; }
        .faq-chat__head-text strong { font-size: 1rem; }
        .faq-chat__head-text span { font-size: .78rem; opacity: .75; }
        .faq-chat__close {
            border: 0; background: transparent; color: #fff; width: 36px; height: 36px; border-radius: 50%;
            font-size: 1.1rem; cursor: pointer;
        }
        .faq-chat__close:hover { background: rgba(255,255,255,.12); }

        .faq-chat__body {
            flex: 1 1 auto; overflow-y: auto; padding: 14px 14px 6px; background: #f5f6f8;
            display: flex; flex-direction: column; gap: 8px; min-height: 90px;
        }
        .faq-chat__msg {
            max-width: 88%; padding: 9px 13px; border-radius: 16px; line-height: 1.45;
            white-space: pre-line; overflow-wrap: anywhere; font-size: .92rem;
        }
        .faq-chat__msg--bot { align-self: flex-start; background: #fff; color: #1d2433; border-bottom-left-radius: 4px; box-shadow: 0 1px 2px rgba(14,27,51,.06); }
        .faq-chat__msg--user { align-self: flex-end; background: var(--tg-theme-primary); color: #fff; border-bottom-right-radius: 4px; }
        .faq-chat__msg a { color: inherit; text-decoration: underline; font-weight: 600; }

        .faq-chat__suggest { padding: 8px 14px 10px; background: #f5f6f8; max-height: 38%; overflow-y: auto; flex-shrink: 0; }
        .faq-chat__suggest-title { font-size: .72rem; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; color: #6b7280; margin-bottom: 6px; }
        .faq-chat__chips { display: flex; flex-wrap: wrap; gap: 6px; }
        .faq-chat__chip {
            border: 1px solid #d9dce3; background: #fff; color: #1d2433; border-radius: 999px;
            padding: 6px 12px; font-size: .84rem; line-height: 1.3; text-align: left; cursor: pointer;
        }
        .faq-chat__chip:hover, .faq-chat__chip:focus-visible { border-color: var(--tg-theme-primary); color: var(--tg-theme-primary); outline: none; }

        .faq-chat__foot { padding: 10px 12px 12px; border-top: 1px solid #eceef2; display: flex; flex-direction: column; gap: 8px; }
        .faq-chat__search { display: flex; gap: 6px; }
        .faq-chat__search input {
            flex: 1; min-width: 0; border: 1px solid #d9dce3; border-radius: 999px; padding: 8px 14px; font-size: .9rem;
        }
        .faq-chat__search input:focus { outline: none; border-color: var(--tg-theme-primary); box-shadow: 0 0 0 3px rgba(14,27,51,.12); }
        .faq-chat__search button {
            border: 0; border-radius: 50%; width: 38px; height: 38px; flex-shrink: 0;
            background: #eef0f4; color: #1d2433; cursor: pointer;
        }
        .faq-chat__operator {
            display: flex; align-items: center; gap: 10px; padding: 8px 12px; border-radius: 12px;
            background: #25D366; color: #fff; text-decoration: none; font-weight: 700; font-size: .9rem; line-height: 1.2;
        }
        .faq-chat__operator:hover { color: #fff; background: #1ebe5a; }
        .faq-chat__operator i { font-size: 1.4rem; }
        .faq-chat__operator small { display: block; font-weight: 500; font-size: .74rem; opacity: .9; }

        /* Il bottone "torna su" sale sopra quello della chat. */
        #scrollUp { bottom: calc(var(--faq-chat-bottom, 24px) + 72px) !important; }

        @media (max-width: 575.98px) {
            .faq-chat__toggle { right: 16px; }
            .faq-chat__panel {
                right: 10px; left: 10px; width: auto;
                bottom: calc(var(--faq-bottom) + 68px);
                max-height: calc(100dvh - var(--faq-bottom) - 84px);
            }
            #scrollUp { right: 23px; }
        }
    </style>

    <script>
        (function () {
            var root = document.getElementById('faq-chat');
            var dataEl = document.getElementById('faq-chat-data');
            if (!root || !dataEl) return;

            var cfg = JSON.parse(dataEl.textContent);
            var items = cfg.items || [];
            var panel = document.getElementById('faq-chat-panel');
            var toggle = document.getElementById('faq-chat-toggle');
            var body = document.getElementById('faq-chat-body');
            var chips = document.getElementById('faq-chat-chips');
            var chipsTitle = document.getElementById('faq-chat-suggest-title');
            var form = document.getElementById('faq-chat-search');
            var input = document.getElementById('faq-chat-input');
            var operator = document.getElementById('faq-chat-operator');

            // Testo normalizzato per la ricerca: minuscole e senza accenti,
            // così "imbarco" trova anche "Imbarco" e "cancellation" "cancellàtion".
            function norm(s) {
                return (s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
            }
            var index = items.map(function (it) { return { q: norm(it.q), a: norm(it.a) }; });

            // Parole di almeno 2 lettere: articoli e congiunzioni di una lettera
            // non devono escludere risultati.
            function search(query) {
                var words = norm(query).split(/[^\p{L}\p{N}]+/u).filter(function (w) { return w.length >= 2; });
                if (!words.length) return items.map(function (_, i) { return i; });

                return items
                    .map(function (_, i) {
                        var score = 0;
                        for (var k = 0; k < words.length; k++) {
                            if (index[i].q.indexOf(words[k]) !== -1) score += 3;
                            else if (index[i].a.indexOf(words[k]) !== -1) score += 1;
                        }
                        return { i: i, score: score };
                    })
                    .filter(function (r) { return r.score > 0; })
                    .sort(function (x, y) { return y.score - x.score || x.i - y.i; })
                    .map(function (r) { return r.i; });
            }

            // Messaggio con i link resi cliccabili. Il testo passa sempre da
            // textContent: nessun HTML scritto dall'admin finisce nella pagina.
            function addMessage(text, who) {
                var el = document.createElement('div');
                el.className = 'faq-chat__msg faq-chat__msg--' + who;
                String(text).split(/(https?:\/\/[^\s<>"]+)/g).forEach(function (part, n) {
                    if (n % 2 === 1) {
                        var clean = part.replace(/[.,;:!?)]+$/, '');
                        var a = document.createElement('a');
                        a.href = clean;
                        a.target = '_blank';
                        a.rel = 'noopener';
                        a.textContent = clean;
                        el.appendChild(a);
                        if (clean !== part) el.appendChild(document.createTextNode(part.slice(clean.length)));
                    } else if (part) {
                        el.appendChild(document.createTextNode(part));
                    }
                });
                body.appendChild(el);
                scrollToEnd();
            }

            // Dopo ogni risposta l'elenco delle domande cambia altezza: si
            // riporta in vista l'ultimo messaggio a layout aggiornato.
            function scrollToEnd() {
                body.scrollTop = body.scrollHeight;
                window.requestAnimationFrame(function () { body.scrollTop = body.scrollHeight; });
            }

            function renderChips(list, title) {
                chips.textContent = '';
                chipsTitle.textContent = title;
                list.forEach(function (i) {
                    var b = document.createElement('button');
                    b.type = 'button';
                    b.className = 'faq-chat__chip';
                    b.textContent = items[i].q;
                    b.addEventListener('click', function () { answer(i); });
                    chips.appendChild(b);
                });
                chips.parentElement.hidden = list.length === 0;
            }

            function setOperatorMessage(query) {
                if (!operator || !cfg.whatsapp) return;
                var msg = query ? cfg.text.waMessageQuery.replace(':query', query) : cfg.text.waMessage;
                operator.href = cfg.whatsapp + '?text=' + encodeURIComponent(msg);
            }

            var asked = false;
            function answer(i) {
                addMessage(items[i].q, 'user');
                addMessage(items[i].a, 'bot');
                asked = true;
                input.value = '';
                setOperatorMessage('');
                renderChips(items.map(function (_, n) { return n; }).filter(function (n) { return n !== i; }), cfg.text.other);
                scrollToEnd();
            }

            function allTitle() { return asked ? cfg.text.other : cfg.text.suggestions; }

            // Mentre si scrive, i pulsanti si filtrano.
            input.addEventListener('input', function () {
                var q = input.value.trim();
                renderChips(search(q), allTitle());
                setOperatorMessage(q);
            });

            // Invio: se c'è una sola risposta pertinente la si mostra subito,
            // altrimenti si propone l'operatore con la domanda già scritta.
            form.addEventListener('submit', function (e) {
                e.preventDefault();
                var q = input.value.trim();
                if (!q) return;
                var found = search(q);
                if (found.length === 1) { answer(found[0]); return; }
                if (found.length === 0) {
                    addMessage(q, 'user');
                    addMessage(cfg.text.noResults, 'bot');
                    setOperatorMessage(q);
                    input.value = '';
                    renderChips(items.map(function (_, n) { return n; }), allTitle());
                    scrollToEnd();
                }
            });

            function open() {
                panel.hidden = false;
                root.dataset.open = 'true';
                toggle.setAttribute('aria-expanded', 'true');
                input.focus({ preventScroll: true });
            }
            function close() {
                panel.hidden = true;
                root.dataset.open = 'false';
                toggle.setAttribute('aria-expanded', 'false');
                toggle.focus({ preventScroll: true });
            }

            toggle.addEventListener('click', function () { panel.hidden ? open() : close(); });
            root.querySelector('[data-faq-close]').addEventListener('click', close);
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && !panel.hidden) close();
            });

            renderChips(items.map(function (_, i) { return i; }), cfg.text.suggestions);
            setOperatorMessage('');
        })();
    </script>
@endif
