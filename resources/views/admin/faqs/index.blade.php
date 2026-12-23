@extends('layouts.admin')

@section('title', 'Chat FAQ')

@php
    $activeCount = $faqs->where('is_active', true)->count();
    $visibleOnSite = $chatEnabled && $activeCount > 0;
@endphp

@section('content')
    <div class="dash-page-header">
        <div>
            <h1>Chat FAQ</h1>
            <p>Le domande frequenti che i visitatori trovano nella chat del sito, in tutte le lingue attive. Se la risposta non c'è, la chat li passa a un operatore su WhatsApp.</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('admin.guide.show', 'chat-faq') }}" class="btn btn-light rounded-pill px-3 fw-semibold border">
                <i class="bi bi-question-circle me-2"></i>Guida
            </a>
            <a href="{{ route('admin.faqs.create') }}" class="btn btn-primary rounded-pill px-3 fw-semibold">
                <i class="bi bi-plus-lg me-2"></i>Nuova domanda
            </a>
        </div>
    </div>

    {{-- Interruttore generale e stato della chat sul sito --}}
    <div class="dash-card mb-3">
        <div class="dash-card-body d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
            <div>
                <div class="fw-semibold">
                    @if($visibleOnSite)
                        <span class="status-pill s-confirmed me-2"><i class="bi bi-check-circle-fill"></i>Visibile sul sito</span>
                    @else
                        <span class="status-pill s-cancelled me-2"><i class="bi bi-pause-circle-fill"></i>Non visibile</span>
                    @endif
                    Chat sul sito
                </div>
                <div class="small text-muted mt-1">
                    @if(! $chatEnabled)
                        La chat è spenta: il bottone non compare sul sito.
                    @elseif($activeCount === 0)
                        La chat è accesa ma non ci sono domande attive: il bottone comparirà appena ne attivi una.
                    @else
                        Il bottone della chat compare in basso a destra su tutte le pagine pubbliche, con {{ $activeCount }} {{ $activeCount === 1 ? 'domanda' : 'domande' }}.
                    @endif
                </div>
            </div>
            <form action="{{ route('admin.faqs.toggle-chat') }}" method="POST">
                @csrf
                <input type="hidden" name="enabled" value="{{ $chatEnabled ? 0 : 1 }}">
                <button type="submit" class="btn rounded-pill px-4 fw-semibold {{ $chatEnabled ? 'btn-outline-secondary' : 'btn-success' }}">
                    <i class="bi {{ $chatEnabled ? 'bi-pause-circle' : 'bi-play-circle' }} me-2"></i>{{ $chatEnabled ? 'Spegni la chat' : 'Accendi la chat' }}
                </button>
            </form>
        </div>
    </div>

    <div class="dash-card mb-4">
        <div class="dash-card-header">
            <h3><i class="bi bi-list-ul me-2 text-primary"></i>Domande</h3>
            @if($faqs->count() > 1)
                <span class="small text-muted"><i class="bi bi-arrows-move me-1"></i>Trascina per cambiare l'ordine nella chat</span>
            @endif
        </div>
        <div class="table-responsive">
            <table class="dash-table mb-0">
                <thead>
                    <tr>
                        <th style="width:40px"></th>
                        <th>Domanda</th>
                        @if($translatableLocales)
                            <th>Traduzioni</th>
                        @endif
                        <th>Stato</th>
                        <th class="text-end">Azioni</th>
                    </tr>
                </thead>
                <tbody id="faqs-sortable">
                    @forelse($faqs as $faq)
                        <tr data-id="{{ $faq->id }}">
                            <td>
                                <span class="drag-handle text-muted" style="cursor:grab" title="Trascina per riordinare">
                                    <i class="bi bi-grip-vertical"></i>
                                </span>
                            </td>
                            <td>
                                <a href="{{ route('admin.faqs.edit', $faq) }}" class="fw-semibold text-dark text-decoration-none">{{ $faq->question }}</a>
                                <div class="small text-muted text-truncate" style="max-width:420px">{{ \Illuminate\Support\Str::limit($faq->answer, 90) }}</div>
                            </td>
                            @if($translatableLocales)
                                <td>
                                    <div class="d-flex flex-wrap gap-1">
                                        @foreach($translatableLocales as $loc)
                                            @php $p = $faq->translationProgress($loc); $done = $p['total'] > 0 && $p['done'] >= $p['total']; @endphp
                                            <span class="badge rounded-pill {{ $done ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning-emphasis' }}"
                                                  title="{{ \App\Support\Locales::name($loc) }}: {{ $done ? 'tradotta' : 'da tradurre (si vede in italiano)' }}">
                                                {{ \App\Support\Locales::short($loc) }} {{ $p['done'] }}/{{ $p['total'] }}
                                            </span>
                                        @endforeach
                                    </div>
                                </td>
                            @endif
                            <td>
                                @if($faq->is_active)
                                    <span class="status-pill s-confirmed"><i class="bi bi-check-circle-fill"></i>Attiva</span>
                                @else
                                    <span class="status-pill s-cancelled"><i class="bi bi-pause-circle-fill"></i>Nascosta</span>
                                @endif
                            </td>
                            <td>
                                <div class="d-flex justify-content-end gap-1">
                                    <form action="{{ route('admin.faqs.toggle', $faq) }}" method="POST" class="d-inline">
                                        @csrf
                                        <button type="submit" class="dash-icon-btn {{ $faq->is_active ? '' : 'is-success' }}"
                                                title="{{ $faq->is_active ? 'Nascondi dalla chat' : 'Mostra nella chat' }}">
                                            <i class="bi {{ $faq->is_active ? 'bi-pause-circle' : 'bi-play-circle' }}"></i>
                                        </button>
                                    </form>
                                    <a href="{{ route('admin.faqs.edit', $faq) }}" class="dash-icon-btn is-primary" title="Modifica e traduci">
                                        <i class="bi bi-pencil"></i>
                                    </a>
                                    <form action="{{ route('admin.faqs.destroy', $faq) }}" method="POST" class="d-inline"
                                          onsubmit="return confirm('Eliminare questa domanda?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="dash-icon-btn is-danger" title="Elimina">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">
                                <div class="text-center py-5">
                                    <div class="mx-auto mb-3 rounded-circle bg-primary-subtle text-primary d-inline-flex align-items-center justify-content-center"
                                         style="width:72px; height:72px">
                                        <i class="bi bi-chat-dots fs-2"></i>
                                    </div>
                                    <h3 class="h5 fw-bold mb-2">Nessuna domanda ancora</h3>
                                    <p class="text-muted mb-3">Aggiungi le domande che i clienti fanno più spesso: punto d'imbarco, cosa portare, cancellazione, pagamenti…</p>
                                    <a href="{{ route('admin.faqs.create') }}" class="btn btn-primary rounded-pill px-4 fw-semibold">
                                        <i class="bi bi-plus-lg me-2"></i>Aggiungi la prima domanda
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const el = document.getElementById('faqs-sortable');
        if (!el || !el.querySelector('[data-id]')) return;

        new Sortable(el, {
            handle: '.drag-handle',
            animation: 150,
            ghostClass: 'bg-light',
            onEnd: function () {
                const order = Array.from(el.querySelectorAll('tr[data-id]')).map(r => r.dataset.id);
                fetch('{{ route("admin.faqs.reorder") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({ order })
                });
            }
        });
    });
</script>
@endpush
