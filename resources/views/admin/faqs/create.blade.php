@extends('layouts.admin')

@section('title', 'Nuova domanda')

@section('content')
    <div class="dash-page-header">
        <div class="d-flex align-items-center gap-3">
            <a href="{{ route('admin.faqs.index') }}" class="dash-icon-btn" title="Torna alla chat FAQ">
                <i class="bi bi-arrow-left"></i>
            </a>
            <div>
                <h1>Nuova domanda</h1>
                <p>Scrivi domanda e risposta in italiano; le traduzioni si aggiungono subito dopo il salvataggio.</p>
            </div>
        </div>
    </div>

    <form action="{{ route('admin.faqs.store') }}" method="POST">
        @csrf

        @include('admin.faqs._form', ['faq' => null])

        <div class="dash-card mb-4">
            <div class="dash-card-body d-flex justify-content-end gap-2">
                <a href="{{ route('admin.faqs.index') }}" class="btn btn-light rounded-pill px-4 border fw-semibold">Annulla</a>
                <button type="submit" class="btn btn-primary rounded-pill px-4 fw-semibold">
                    <i class="bi bi-check-lg me-2"></i>Salva domanda
                </button>
            </div>
        </div>
    </form>
@endsection
