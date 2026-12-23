{{-- Form condiviso di una domanda della chat. Usa $faq (modello o null). --}}
@php $f = $faq ?? null; @endphp

<div class="row g-3">
    <div class="col-lg-8">
        <div class="dash-card mb-3">
            <div class="dash-card-header">
                <h3><i class="bi bi-chat-left-text me-2 text-primary"></i>Domanda e risposta (italiano)</h3>
            </div>
            <div class="dash-card-body">
                <div class="mb-3">
                    <label for="question" class="form-label fw-semibold small">Domanda <span class="text-danger">*</span></label>
                    <input type="text" name="question" id="question" required maxlength="255"
                           value="{{ old('question', $f->question ?? '') }}"
                           placeholder="es. Dove si trova il punto d'imbarco?"
                           class="form-control form-control-lg @error('question') is-invalid @enderror">
                    @error('question')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="form-text small">Scrivila come la scriverebbe un cliente: è il pulsante che vede nella chat.</div>
                </div>

                <div>
                    <label for="answer" class="form-label fw-semibold small">Risposta <span class="text-danger">*</span></label>
                    <textarea name="answer" id="answer" rows="6" required maxlength="{{ \App\Models\Faq::ANSWER_MAX_LENGTH }}"
                              placeholder="Scrivi la risposta come un messaggio breve…"
                              class="form-control @error('answer') is-invalid @enderror">{{ old('answer', $f->answer ?? '') }}</textarea>
                    @error('answer')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="form-text small">
                        Testo semplice, gli a capo vengono mantenuti. Gli indirizzi web (https://…) diventano link cliccabili.
                        Massimo {{ \App\Models\Faq::ANSWER_MAX_LENGTH }} caratteri.
                    </div>
                </div>
            </div>
        </div>

        @if($f)
            {{-- Traduzioni: solo in modifica, accanto al testo italiano già salvato. --}}
            <div class="dash-card mb-3">
                <div class="dash-card-header">
                    <h3><i class="bi bi-translate me-2 text-primary"></i>Traduzioni</h3>
                </div>
                <div class="dash-card-body">
                    @include('admin.partials._translations', [
                        'model' => $f,
                        'fields' => [
                            'question' => ['label' => 'Domanda', 'type' => 'text'],
                            'answer' => ['label' => 'Risposta', 'type' => 'textarea', 'rows' => 5],
                        ],
                    ])
                </div>
            </div>
        @endif
    </div>

    <div class="col-lg-4">
        <div class="dash-card mb-3">
            <div class="dash-card-header">
                <h3><i class="bi bi-eye me-2 text-primary"></i>Visibilità</h3>
            </div>
            <div class="dash-card-body">
                <div class="d-flex align-items-center justify-content-between p-3 bg-light rounded-3">
                    <div>
                        <div class="fw-semibold small">Mostra nella chat</div>
                        <div class="text-muted small">Spenta, la domanda resta salvata ma non compare sul sito.</div>
                    </div>
                    <div class="form-check form-switch m-0" style="font-size:1.4rem">
                        <input type="hidden" name="is_active" value="0">
                        <input class="form-check-input" type="checkbox" role="switch" id="is_active"
                               name="is_active" value="1"
                               {{ old('is_active', $f->is_active ?? true) ? 'checked' : '' }}>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
