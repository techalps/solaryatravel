@extends('layouts.admin')

@section('title', 'Stagioni')

@section('content')
    <div class="dash-page-header">
        <div>
            <a href="{{ route('admin.reports.index', ['period' => 'season']) }}" class="text-decoration-none small text-muted"><i class="bi bi-arrow-left"></i> Report</a>
            <h1 class="mb-1">Stagioni</h1>
            <p class="mb-0 text-muted">Di default una stagione va dal 1° novembre al 31 ottobre. Qui puoi cambiare nome e date di ogni stagione.</p>
        </div>
    </div>

    @if (session('success'))
        <div class="alert alert-success rounded-3">{{ session('success') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger rounded-3">{{ $errors->first() }}</div>
    @endif

    <div class="dash-card mb-3">
        <div class="dash-card-body">
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr class="small text-uppercase text-muted">
                            <th>Nome</th>
                            <th style="width:180px">Inizio</th>
                            <th style="width:180px">Fine</th>
                            <th style="width:220px"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($seasons as $s)
                            <tr>
                                <td>
                                    <input type="text" name="name" form="season-{{ $s->id }}" value="{{ $s->name }}" class="form-control form-control-sm" maxlength="60" required>
                                    @if($s->isCurrent())<span class="badge bg-success-subtle text-success-emphasis mt-1">In corso</span>@endif
                                </td>
                                <td><input type="date" name="start_date" form="season-{{ $s->id }}" value="{{ $s->start_date->toDateString() }}" class="form-control form-control-sm" required></td>
                                <td><input type="date" name="end_date" form="season-{{ $s->id }}" value="{{ $s->end_date->toDateString() }}" class="form-control form-control-sm" required></td>
                                <td class="text-end">
                                    <form id="season-{{ $s->id }}" method="POST" action="{{ route('admin.reports.seasons.update', $s) }}" class="d-inline">
                                        @csrf @method('PUT')
                                        <button class="btn btn-sm btn-primary rounded-pill px-3"><i class="bi bi-save me-1"></i>Salva</button>
                                    </form>
                                    <a href="{{ route('admin.reports.index', ['period' => 'season', 'season' => $s->id]) }}" class="btn btn-sm btn-light border rounded-pill px-3">Report</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="small text-muted mt-3 mb-0">
                <i class="bi bi-info-circle me-1"></i>Le stagioni non possono sovrapporsi: se allunghi una stagione, accorcia prima quella accanto.
                Se resta un buco fra due stagioni, la stagione mancante viene creata da sola quando serve.
            </p>
        </div>
    </div>
@endsection
