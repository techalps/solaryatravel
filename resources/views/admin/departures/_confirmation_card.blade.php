{{-- Minimo partecipanti della partenza: stato, conferma manuale, annullamento
     con rimborso a tutti. Variabile richiesta: $departure. --}}
@php
    $depStatus = app(\App\Services\DepartureConfirmationService::class)->status($departure);
@endphp
<div class="dash-card mb-3">
    <div class="dash-card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
        <h3 class="mb-0"><i class="bi bi-people me-2 text-primary"></i>Minimo partecipanti</h3>
        @include('admin.departures._confirmation_badge', ['departure' => $departure, 'depStatus' => $depStatus])
    </div>
    <div class="dash-card-body">
        @if($departure->isCancelled())
            <p class="mb-0 text-danger"><i class="bi bi-x-octagon me-1"></i>Partenza annullata: non è più prenotabile sul sito.</p>
            @if($departure->notes)<p class="small text-muted mb-0 mt-1" style="white-space:pre-line">{{ $departure->notes }}</p>@endif
        @else
            @if($depStatus['required'])
                <p class="mb-2">
                    Partecipanti paganti: <strong>{{ $depStatus['participants'] }}</strong> su un minimo di <strong>{{ $depStatus['minimum'] }}</strong>.
                    <span class="text-muted small d-block">Contano le prenotazioni con acconto o saldo incassato; quelle in attesa di pagamento o bonifico no.</span>
                </p>
                @if($depStatus['manual'])
                    <p class="small text-success mb-2">
                        <i class="bi bi-person-check me-1"></i>Confermata a mano il {{ $departure->confirmed_at->format('d/m/Y H:i') }}{{ $departure->confirmedByUser ? ' da '.$departure->confirmedByUser->name : '' }}.
                    </p>
                @endif
            @else
                <p class="mb-2 text-muted">Questo tour non prevede un minimo partecipanti (tour su richiesta o interruttore spento nella scheda tour).</p>
            @endif

            <div class="d-flex flex-wrap gap-2">
                @if($depStatus['required'])
                    @if($depStatus['manual'])
                        <form method="POST" action="{{ route('admin.departures.unconfirm', $departure) }}">
                            @csrf
                            <button class="btn btn-sm btn-light border rounded-pill px-3"><i class="bi bi-arrow-counterclockwise me-1"></i>Togli conferma manuale</button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('admin.departures.confirm', $departure) }}"
                              onsubmit="return confirm('Confermare questa partenza anche se sotto il minimo? I clienti non vedranno più l\'avviso.')">
                            @csrf
                            <button class="btn btn-sm btn-success rounded-pill px-3"><i class="bi bi-check2-circle me-1"></i>Conferma partenza</button>
                        </form>
                    @endif
                @endif
                <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-3" data-bs-toggle="modal" data-bs-target="#cancelDepartureModal">
                    <i class="bi bi-x-octagon me-1"></i>Annulla partenza e rimborsa tutti
                </button>
            </div>
        @endif
    </div>
</div>

@unless($departure->isCancelled())
    <div class="modal fade" id="cancelDepartureModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" action="{{ route('admin.departures.cancel-all', $departure) }}" class="modal-content border-0 shadow-lg" style="border-radius:1rem">
                @csrf
                <div class="modal-header border-0">
                    <h5 class="modal-title fw-bold text-danger"><i class="bi bi-x-octagon me-2"></i>Annulla partenza e rimborsa tutti</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>Tutte le prenotazioni attive di questa partenza vengono annullate e <strong>rimborsate per intero</strong> (garanzia compresa). Ogni cliente riceve l'email di annullamento. La partenza non sarà più prenotabile.</p>
                    <ul class="small text-muted">
                        <li>Pagamenti con carta: rimborso automatico su Stripe.</li>
                        <li>Bonifici: il rimborso va fatto a mano; trovi l'elenco nel messaggio finale.</li>
                    </ul>
                    <label class="form-label fw-semibold small">Motivo (va nell'email ai clienti)</label>
                    <textarea name="reason" rows="2" class="form-control mb-3" required maxlength="500"
                              placeholder="Es. minimo partecipanti non raggiunto, condizioni meteo…"></textarea>
                    <label class="form-label fw-semibold small">Per confermare scrivi <code>ANNULLA</code></label>
                    <input type="text" name="confirm_text" class="form-control" required autocomplete="off">
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-light border rounded-pill px-3" data-bs-dismiss="modal">Chiudi</button>
                    <button type="submit" class="btn btn-danger rounded-pill px-3 fw-semibold">Annulla e rimborsa</button>
                </div>
            </form>
        </div>
    </div>
@endunless
