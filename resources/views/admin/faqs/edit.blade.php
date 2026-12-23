@extends('layouts.admin')

@section('title', 'Modifica domanda')

@section('content')
    <div class="dash-page-header">
        <div class="d-flex align-items-center gap-3">
            <a href="{{ route('admin.faqs.index') }}" class="dash-icon-btn" title="Torna alla chat FAQ">
                <i class="bi bi-arrow-left"></i>
            </a>
            <div>
                <h1>Modifica domanda</h1>
                <p>{{ \Illuminate\Support\Str::limit($faq->question, 90) }}</p>
            </div>
        </div>
    </div>

    <form action="{{ route('admin.faqs.update', $faq) }}" method="POST">
        @csrf
        @method('PUT')

        @include('admin.faqs._form', ['faq' => $faq])

        <div class="dash-card mb-4">
            <div class="dash-card-body d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
                <button type="submit" form="delete-faq" class="btn btn-outline-danger rounded-pill px-3 fw-semibold">
                    <i class="bi bi-trash me-2"></i>Elimina domanda
                </button>
                <div class="d-flex gap-2">
                    <a href="{{ route('admin.faqs.index') }}" class="btn btn-light rounded-pill px-4 border fw-semibold">Annulla</a>
                    <button type="submit" class="btn btn-primary rounded-pill px-4 fw-semibold">
                        <i class="bi bi-check-lg me-2"></i>Salva modifiche
                    </button>
                </div>
            </div>
        </div>
    </form>

    {{-- Form separato: un form dentro l'altro non è valido in HTML. --}}
    <form id="delete-faq" action="{{ route('admin.faqs.destroy', $faq) }}" method="POST"
          onsubmit="return confirm('Eliminare questa domanda? L\'azione è irreversibile.')">
        @csrf
        @method('DELETE')
    </form>
@endsection
