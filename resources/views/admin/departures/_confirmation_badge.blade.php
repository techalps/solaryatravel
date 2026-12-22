{{-- Badge stato partenza. Variabili: $departure, opzionale $depStatus. --}}
@php
    $depStatus ??= app(\App\Services\DepartureConfirmationService::class)->status($departure);
@endphp
@if($departure->isCancelled())
    <span class="badge rounded-pill bg-danger-subtle text-danger-emphasis"><i class="bi bi-x-octagon me-1"></i>Annullata</span>
@elseif($depStatus['required'])
    @if($depStatus['confirmed'])
        <span class="badge rounded-pill bg-success-subtle text-success-emphasis">
            <i class="bi bi-check-circle me-1"></i>Partenza confermata{{ $depStatus['manual'] && ! $depStatus['reached'] ? ' (a mano)' : '' }} · {{ $depStatus['participants'] }}/{{ $depStatus['minimum'] }}
        </span>
    @else
        <span class="badge rounded-pill bg-warning-subtle text-warning-emphasis">
            <i class="bi bi-hourglass-split me-1"></i>Sotto il minimo · {{ $depStatus['participants'] }}/{{ $depStatus['minimum'] }}
        </span>
    @endif
@endif
