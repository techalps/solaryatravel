<div>
    <div class="tg-tour-about-sidebar booking-widget mb-30">
        <h4 class="tg-tour-about-title title-2 mb-15">{{ __('tours.booking.book_this_tour') }}</h4>

        @php
            $availableDateKeys = array_keys($availableDates ?? []);
            $hasPicker = !empty($availableDateKeys);
            $timesForSelected = $selectedDate ? ($availableDates[$selectedDate] ?? []) : [];
            $needsTimePicker = $selectedDate && count($timesForSelected) > 1;
        @endphp

        {{-- Date picker --}}
        @if($hasPicker)
            <span class="tg-tour-about-sidebar-title d-inline-block mb-5">{{ __('tours.booking.date') }}</span>
            <div class="tg-booking-form-parent-inner mb-15" wire:ignore>
                <div class="tg-tour-about-date p-relative">
                    <input id="booking-date-input"
                           class="input"
                           type="text"
                           placeholder="{{ __('tours.booking.select_date') }}"
                           value="{{ $selectedDate }}"
                           data-available-dates='@json($availableDateKeys)'
                           data-confirmed-dates='@json(array_keys($this->confirmedSlots))'
                           data-current="{{ $selectedDate }}"
                           autocomplete="off"
                           readonly>
                    <span class="calender" style="color:var(--tg-theme-primary)">
                        <svg width="16" height="16" viewBox="0 0 16 16" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M11.1111 1V3.80003M4.88888 1V3.80003M1 6.59992H15M2.55556 2.39988H13.4444C14.3036 2.39988 15 3.02668 15 3.79989V13.6C15 14.3732 14.3036 15 13.4444 15H2.55556C1.69645 15 1 14.3732 1 13.6V3.79989C1 3.02668 1.69645 2.39988 2.55556 2.39988Z" stroke="currentColor" stroke-width="1.1" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    </span>
                    <span class="angle"><i class="fa-sharp fa-solid fa-angle-down"></i></span>
                </div>
            </div>

            @if(!empty($this->confirmedSlots))
                <div class="bk-confirmed-legend small text-muted mb-10">
                    <span class="bk-confirmed-dot"></span>{{ __('tours.booking.departure_confirmed') }}
                </div>
            @endif

            {{-- Time picker (solo se >1 orario disponibile per la data scelta) --}}
            @if($needsTimePicker)
                <div class="tg-tour-about-time d-flex align-items-center flex-wrap mb-15">
                    <span class="time me-2">{{ __('tours.booking.time') }}</span>
                    @foreach($timesForSelected as $t)
                        <div class="form-check me-3 m-0">
                            <input class="form-check-input" type="radio" id="time-{{ $t }}" wire:click="pickTime('{{ $t }}')" @checked($selectedTime === $t)>
                            <label class="form-check-label" for="time-{{ $t }}">{{ $t }}
                                @if(in_array($t, $this->confirmedSlots[$selectedDate] ?? [], true))
                                    <span class="bk-confirmed-tag" title="{{ __('tours.booking.departure_confirmed') }}"><i class="fa-solid fa-circle-check"></i></span>
                                @endif
                            </label>
                        </div>
                    @endforeach
                </div>
            @endif

            {{-- Hint per quando manca data --}}
            @if(!$selectedDate)
                <div class="tg-tour-about-border-doted mb-15"></div>
                <p class="text-muted small text-center py-2 mb-0">
                    <i class="fa-regular fa-hand-pointer me-1"></i>
                    {{ __('tours.booking.date_hint') }}
                </p>
            @endif
        @endif

        @if(!$hasPicker && !$departure)
            <div class="alert alert-warning small">{{ __('tours.booking.no_departures') }}</div>
        @endif

        {{-- Form principale (solo quando partenza risolta) --}}
        @if($departure)
            @php $depStatus = $this->departureStatus; @endphp
            @if($depStatus && $depStatus['required'])
                @if($depStatus['confirmed'])
                    <div class="bk-dep-badge is-confirmed mb-10"><i class="fa-solid fa-circle-check me-1"></i>{{ __('tours.booking.departure_confirmed') }}</div>
                @else
                    <div class="bk-dep-badge is-pending mb-10"><i class="fa-solid fa-hourglass-half me-1"></i>{{ __('tours.booking.departure_not_guaranteed') }}</div>
                @endif
            @endif
            <div class="tg-tour-about-border-doted mb-15"></div>

            {{-- Partecipanti: Adulti + Bambini --}}
            <div class="tg-tour-about-tickets-wrap mb-15">
                <span class="tg-tour-about-sidebar-title d-inline-block mb-10">{{ __('tours.booking.participants') }}</span>

                @php $maxSeats = $this->maxSeats; @endphp

                {{-- Disponibilità posti per questa partenza --}}
                @if($maxSeats !== null)
                    @if($maxSeats <= 0)
                        <div class="alert alert-danger small py-2 mb-10">
                            <i class="fa-solid fa-circle-exclamation me-1"></i>
                            {!! __('tours.booking.sold_out', [
                                'whatsapp' => '<a href="'.e(\App\Support\WhatsApp::businessLink()).'" target="_blank" rel="noopener">'.__('tours.detail.whatsapp').'</a>',
                                'email' => '<a href="mailto:'.e(config('mail.from.address')).'">'.__('tours.detail.email').'</a>',
                            ]) !!}
                        </div>
                    @else
                        <div class="bk-seats-left small text-muted mb-10">
                            <i class="fa-regular fa-chair me-1"></i>
                            {!! __('tours.booking.seats_left', ['count' => '<strong>'.e($maxSeats).'</strong>']) !!}
                        </div>

                        {{-- Dettaglio posti per ogni catamarano --}}
                        @php $cats = $this->catamaranAvailability; @endphp
                        @if(count($cats) > 1)
                            <div class="bk-cat-avail mb-10">
                                @foreach($cats as $c)
                                    <span class="bk-cat-chip {{ $c['free'] <= 0 ? 'is-full' : '' }}">
                                        <i class="fa-solid fa-sailboat me-1"></i>{{ $c['name'] }}
                                        <em>{{ __('tours.booking.seats_of', ['free' => $c['free'], 'capacity' => $c['capacity']]) }}</em>
                                    </span>
                                @endforeach
                            </div>
                        @endif
                    @endif
                @endif

                {{-- Avviso: gruppo distribuito su più catamarani (sopra i partecipanti) --}}
                @php $largestFree = $this->largestSingleFree; @endphp
                @if($largestFree !== null && $this->totalSelected > $largestFree && (!$this->maxSeats || $this->totalSelected <= $this->maxSeats))
                    <div class="alert alert-info small py-2 mb-10">
                        <i class="fa-solid fa-people-group me-1"></i>
                        {!! __('tours.booking.split_notice', [
                            'count' => '<strong>'.e($this->totalSelected).'</strong>',
                            'free' => e($largestFree),
                        ]) !!}
                    </div>
                @endif

                {{-- Adulti --}}
                <div class="tg-tour-about-tickets mb-15">
                    <div class="tg-tour-about-tickets-adult">
                        <span>{{ __('tours.booking.adults') }}</span>
                        <p class="mb-0">{{ __('tours.booking.adults_hint') }} <span>€{{ number_format($this->adultUnitPrice, 0, ',', '.') }}</span></p>
                    </div>
                    <div class="bk-stepper">
                        <button type="button" wire:click="decrementAdults" @disabled($adultsCount <= 1) aria-label="{{ __('tours.booking.decrease') }}">−</button>
                        <span class="qty">{{ $adultsCount }}</span>
                        <button type="button" class="plus" wire:click="incrementAdults" @disabled($this->capacityReached) aria-label="{{ __('tours.booking.increase') }}">+</button>
                    </div>
                </div>

                @if($this->childBrackets->isNotEmpty())
                    {{-- Bambini --}}
                    <div class="tg-tour-about-tickets mb-10">
                        <div class="tg-tour-about-tickets-adult">
                            <span>{{ __('tours.booking.children') }}</span>
                            <p class="mb-0"><span class="text-muted small fw-normal">{{ __('tours.booking.children_hint') }}</span></p>
                        </div>
                        <div class="bk-stepper">
                            <button type="button" wire:click="removeChild" @disabled(count($children) <= 0) aria-label="{{ __('tours.booking.decrease') }}">−</button>
                            <span class="qty">{{ count($children) }}</span>
                            <button type="button" class="plus" wire:click="addChild" @disabled($this->capacityReached) aria-label="{{ __('tours.booking.increase') }}">+</button>
                        </div>
                    </div>

                    <div class="bk-reductions-info small text-muted mb-10">
                        <i class="fa-regular fa-circle-info me-1"></i>
                        {{ __('tours.booking.reductions') }}
                        @foreach($this->childBrackets as $b)
                            <span class="bk-reduction-chip">
                                {{ tdb($b, 'label') }}
                                <em class="text-nowrap">
                                    @if($b->max_age !== null && $b->min_age)
                                        ({{ $b->min_age }}–{{ $b->max_age }})
                                    @elseif($b->max_age !== null)
                                        (≤ {{ $b->max_age }})
                                    @else
                                        (≥ {{ $b->min_age }})
                                    @endif
                                </em>
                                · €{{ number_format((float) $b->price * (float) $departure->price_modifier, 0, ',', '.') }}
                            </span>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- Extras: quantità libera (fino ai passeggeri / al massimo dell'extra) --}}
            @if($this->addons->isNotEmpty())
                @php $addonQty = $this->addonQuantities; @endphp
                <div class="tg-tour-about-border-doted mb-15"></div>
                <div class="tg-tour-about-extra mb-15">
                    <span class="tg-tour-about-sidebar-title mb-10 d-inline-block">{{ __('tours.booking.addons_title') }}</span>
                    <div class="tg-filter-list">
                        <ul class="list-unstyled mb-0">
                            @foreach($this->addons as $addon)
                                @php
                                    $qty = $addonQty[$addon->id] ?? 0;
                                    $maxQty = $addon->maxQuantityFor($this->totalSelected);
                                    $priceLabel = match ($addon->price_type) { 'per_person' => __('tours.booking.per_person'), 'per_unit' => __('tours.booking.per_unit'), default => __('tours.booking.per_booking') };
                                @endphp
                                <li wire:key="addon-{{ $addon->id }}" class="bk-addon-row">
                                    @if($maxQty <= 1)
                                        <div class="checkbox d-flex align-items-center">
                                            <input class="tg-checkbox" type="checkbox" id="addon-{{ $addon->id }}" wire:click="toggleAddon({{ $addon->id }})" @checked($qty > 0)>
                                            <label for="addon-{{ $addon->id }}" class="tg-label ms-2 mb-0">
                                                {{ tdb($addon, 'name') }}
                                                <small class="d-block text-muted">€{{ number_format((float) $addon->price, 2, ',', '.') }} {{ $priceLabel }}</small>
                                            </label>
                                        </div>
                                    @else
                                        <div class="bk-addon-name">
                                            {{ tdb($addon, 'name') }}
                                            <small class="d-block text-muted">€{{ number_format((float) $addon->price, 2, ',', '.') }} {{ $priceLabel }}</small>
                                        </div>
                                        <div class="bk-stepper">
                                            <button type="button" wire:click="decrementAddon({{ $addon->id }})" @disabled($qty <= 0) aria-label="{{ __('tours.booking.decrease') }}">−</button>
                                            <span class="qty">{{ $qty }}</span>
                                            <button type="button" class="plus" wire:click="incrementAddon({{ $addon->id }})" @disabled($qty >= $maxQty) aria-label="{{ __('tours.booking.increase') }}">+</button>
                                        </div>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endif

            {{-- Garanzia cancellazione: facoltativa, ma vale per TUTTI i passeggeri --}}
            @if($guarantee = $this->guaranteeAddon)
                @php
                    $guaranteeLine = collect($this->pricing['addon_lines'] ?? [])->firstWhere('is_guarantee', true);
                    $guaranteeOn = $guaranteeLine !== null;
                    $guaranteeCount = $guaranteeLine['quantity'] ?? (int) ($this->pricing['counting_seats'] ?? $this->totalSelected);
                @endphp
                <div class="tg-tour-about-border-doted mb-15"></div>
                <div class="bk-guarantee mb-15 {{ $guaranteeOn ? 'is-on' : '' }}">
                    <div class="checkbox d-flex align-items-start">
                        <input class="tg-checkbox mt-1" type="checkbox" id="addon-guarantee" wire:click="toggleGuarantee" @checked($guaranteeOn)>
                        <label for="addon-guarantee" class="tg-label ms-2 mb-0">
                            <strong><i class="fa-solid fa-shield-halved me-1"></i>{{ __('tours.booking.guarantee_label') }}</strong>
                            <small class="d-block">{{ __('tours.booking.guarantee_price', [
                                'price' => '€'.number_format((float) $guarantee->price, 2, ',', '.'),
                                'count' => $guaranteeCount,
                                'total' => '€'.number_format((float) $guarantee->price * $guaranteeCount, 2, ',', '.'),
                            ]) }}</small>
                        </label>
                    </div>
                    <p class="small text-muted mb-0 mt-1">
                        {{ __('tours.booking.guarantee_hint', ['hours' => \App\Support\Settings::guaranteeHours()]) }}
                        <a href="{{ route('terms') }}#cancellazione" target="_blank" rel="noopener">{{ __('tours.booking.cancellation_policy_link') }}</a>
                    </p>
                </div>
            @endif

            {{-- Riepilogo prezzi --}}
            @if($this->totalSelected > 0)
                <div class="tg-tour-about-border-doted mb-15"></div>
                <div class="bk-summary-mini mb-15">
                    @foreach($this->pricing['brackets'] ?? [] as $line)
                        <div class="bk-summary-line">
                            <span>{{ tdb($line['label']) }} × {{ $line['count'] }}</span>
                            <span>€{{ number_format($line['line_total'], 2, ',', '.') }}</span>
                        </div>
                    @endforeach
                    @foreach($this->pricing['addon_lines'] ?? [] as $line)
                        @php $lineAddon = $line['is_guarantee'] ? $this->guaranteeAddon : $this->addons->firstWhere('id', $line['addon_id']); @endphp
                        <div class="bk-summary-line">
                            <span>{{ $lineAddon ? tdb($lineAddon, 'name') : $line['name'] }} × {{ $line['quantity'] }}</span>
                            <span>€{{ number_format($line['total_price'], 2, ',', '.') }}</span>
                        </div>
                    @endforeach
                    @if(($this->pricing['discount_amount'] ?? 0) > 0)
                        <div class="bk-summary-line discount">
                            <span><i class="fa-solid fa-tag me-1"></i>{{ __('tours.booking.discount') }}</span>
                            <span>− €{{ number_format($this->pricing['discount_amount'], 2, ',', '.') }}</span>
                        </div>
                    @endif
                </div>
            @endif

            {{-- Discount --}}
            <div class="mb-15">
                <label class="bk-label">{{ __('tours.booking.discount_code') }}</label>
                <div class="d-flex gap-2">
                    <input type="text" wire:model="discountCode" class="bk-input flex-grow-1" placeholder="{{ __('tours.booking.discount_placeholder') }}" @disabled($discountValid)>
                    @if($discountValid)
                        <button type="button" wire:click="removeDiscount" class="btn btn-light border rounded-pill px-3" title="{{ __('tours.booking.discount_remove') }}"><i class="fa-solid fa-xmark"></i></button>
                    @else
                        <button type="button" wire:click="applyDiscount" class="btn btn-outline-primary rounded-pill px-3">{{ __('tours.booking.discount_apply') }}</button>
                    @endif
                </div>
                @if($discountFeedback)
                    <small class="d-block mt-1 {{ $discountValid ? 'text-success' : 'text-danger' }}">{{ $discountFeedback }}</small>
                @endif
            </div>

            <div class="tg-tour-about-border-doted mb-15"></div>

            {{-- Customer fields --}}
            <span class="tg-tour-about-sidebar-title d-inline-block mb-10"><i class="fa-regular fa-user text-primary me-1"></i>{{ __('tours.booking.customer_title') }}</span>
            <div class="row g-2 mb-10">
                <div class="col-6">
                    <input type="text" wire:model.live.debounce.300ms="customer_first_name" class="bk-input" placeholder="{{ __('tours.booking.first_name') }}">
                    @error('customer_first_name') <small class="text-danger d-block mt-1">{{ $message }}</small> @enderror
                </div>
                <div class="col-6">
                    <input type="text" wire:model.live.debounce.300ms="customer_last_name" class="bk-input" placeholder="{{ __('tours.booking.last_name') }}">
                    @error('customer_last_name') <small class="text-danger d-block mt-1">{{ $message }}</small> @enderror
                </div>
                <div class="col-12">
                    <input type="email" wire:model="customer_email" class="bk-input" placeholder="{{ __('tours.booking.email') }}">
                    @error('customer_email') <small class="text-danger d-block mt-1">{{ $message }}</small> @enderror
                </div>
                <div class="col-12">
                    <input type="tel" wire:model="customer_phone" class="bk-input" placeholder="{{ __('tours.booking.phone') }}">
                    @error('customer_phone') <small class="text-danger d-block mt-1">{{ $message }}</small> @enderror
                </div>
                <div class="col-12">
                    <textarea wire:model="special_requests" class="bk-textarea" rows="2" placeholder="{{ __('tours.booking.special_requests') }}"></textarea>
                </div>
                {{-- Documento dell'intestatario (adulto #1). Obbligatorio come per tutti. --}}
                <div class="col-12">
                    @include('livewire.public._document-fields', ['group' => 'adults', 'idx' => 0])
                </div>
            </div>

            {{-- Dati degli altri passeggeri (nome/cognome + documento), dopo l'intestatario. --}}
            @if($adultsCount > 1 || count($children) > 0)
                <div class="tg-tour-about-border-doted mb-15"></div>
                <span class="tg-tour-about-sidebar-title d-inline-block mb-10"><i class="fa-solid fa-users text-primary me-1"></i>{{ __('tours.booking.passengers_title') }}</span>

                {{-- Adulti aggiuntivi (il primo è l'intestatario, già sopra) --}}
                @if($adultsCount > 1)
                    <div class="bk-children-wrap mb-15">
                        @for ($i = 1; $i < $adultsCount; $i++)
                            <div class="bk-child-row" wire:key="adult-{{ $i }}">
                                <div class="bk-child-row-head">
                                    <span class="bk-child-num">{{ __('tours.booking.adult_n', ['n' => $i + 1]) }}</span>
                                </div>
                                <div class="row g-2">
                                    <div class="col-6">
                                        <input type="text" wire:model.blur="adults.{{ $i }}.first_name" class="bk-input" placeholder="{{ __('tours.booking.first_name') }}">
                                        @error('adults.'.$i.'.first_name') <small class="text-danger d-block mt-1">{{ $message }}</small> @enderror
                                    </div>
                                    <div class="col-6">
                                        <input type="text" wire:model.blur="adults.{{ $i }}.last_name" class="bk-input" placeholder="{{ __('tours.booking.last_name') }}">
                                        @error('adults.'.$i.'.last_name') <small class="text-danger d-block mt-1">{{ $message }}</small> @enderror
                                    </div>
                                </div>
                                @include('livewire.public._document-fields', ['group' => 'adults', 'idx' => $i])
                            </div>
                        @endfor
                    </div>
                @endif

                {{-- Bambini (data di nascita + nome/cognome + documento) --}}
                @if($this->childBrackets->isNotEmpty() && count($children) > 0)
                    <div class="bk-children-wrap mb-15">
                        @foreach($this->resolvedChildren as $c)
                            @php $idx = $c['index']; @endphp
                            <div class="bk-child-row" wire:key="child-{{ $idx }}">
                                <div class="bk-child-row-head">
                                    <span class="bk-child-num">{{ __('tours.booking.child_n', ['n' => $idx + 1]) }}</span>
                                    <button type="button" wire:click="removeChild({{ $idx }})" class="bk-child-remove" title="{{ __('tours.booking.discount_remove') }}"><i class="fa-solid fa-xmark"></i></button>
                                </div>
                                <div class="row g-2 mb-2">
                                    <div class="col-6">
                                        <input type="text" wire:model.blur="children.{{ $idx }}.first_name" class="bk-input" placeholder="{{ __('tours.booking.first_name') }}">
                                        @error('children.'.$idx.'.first_name') <small class="text-danger d-block mt-1">{{ $message }}</small> @enderror
                                    </div>
                                    <div class="col-6">
                                        <input type="text" wire:model.blur="children.{{ $idx }}.last_name" class="bk-input" placeholder="{{ __('tours.booking.last_name') }}">
                                        @error('children.'.$idx.'.last_name') <small class="text-danger d-block mt-1">{{ $message }}</small> @enderror
                                    </div>
                                </div>
                                <label class="bk-label">{{ __('tours.booking.dob') }} <span class="text-danger">*</span></label>
                                <input type="date" wire:model.live="children.{{ $idx }}.dob" class="bk-input" max="{{ now()->toDateString() }}">
                                @if($c['error'])
                                    <small class="text-danger d-block mt-1"><i class="fa-solid fa-triangle-exclamation me-1"></i>{{ $c['error'] }}</small>
                                @elseif($c['ready'])
                                    <div class="bk-child-resolved">
                                        <i class="fa-solid fa-check-circle me-1"></i>
                                        <strong>{{ tdb($c['bracket'], 'label') }}</strong> ({{ __('tours.booking.child_years', ['age' => $c['age']]) }})
                                        <span class="text-primary fw-bold">€{{ number_format($c['unit_price'], 0, ',', '.') }}</span>
                                    </div>
                                @elseif($c['dob'] === '')
                                    <small class="text-muted d-block mt-1"><i class="fa-regular fa-circle-info me-1"></i>{{ __('tours.booking.dob_hint') }}</small>
                                @endif
                                @include('livewire.public._document-fields', ['group' => 'children', 'idx' => $idx])
                            </div>
                        @endforeach
                    </div>
                @endif
            @endif

            {{-- Crea account (solo ospiti non loggati) --}}
            @guest
                <div class="bk-account-box mb-15">
                    <div class="form-check mb-0">
                        <input class="form-check-input" type="checkbox" wire:model.live="wantsAccount" id="bk-wants-account">
                        <label class="form-check-label small fw-semibold" for="bk-wants-account">
                            <i class="fa-solid fa-user-plus text-primary me-1"></i>{{ __('tours.booking.wants_account') }}
                        </label>
                    </div>
                    @if($wantsAccount)
                        <div class="row g-2 mt-2">
                            <div class="col-12">
                                <small class="text-muted d-block mb-2">{!! __('tours.booking.account_email_note', ['email' => '<strong>'.e($customer_email ?: __('tours.booking.account_email_fallback')).'</strong>']) !!}</small>
                            </div>
                            <div class="col-sm-6">
                                <input type="password" wire:model="accountPassword" class="bk-input" placeholder="{{ __('tours.booking.password') }}" autocomplete="new-password">
                                @error('accountPassword') <small class="text-danger d-block mt-1">{{ $message }}</small> @enderror
                            </div>
                            <div class="col-sm-6">
                                <input type="password" wire:model="accountPassword_confirmation" class="bk-input" placeholder="{{ __('tours.booking.password_confirm') }}" autocomplete="new-password">
                            </div>
                        </div>
                    @endif
                </div>
            @endguest

            {{-- Total --}}
            <div class="tg-tour-about-coast d-flex align-items-center flex-wrap justify-content-between mb-5">
                <span class="tg-tour-about-sidebar-title d-inline-block">{{ __('tours.booking.total') }}</span>
                <h5 class="total-price mb-0">€{{ number_format($this->pricing['total_amount'] ?? 0, 2, ',', '.') }}</h5>
            </div>
            <div class="text-end text-muted small mb-15" style="font-size:.78rem">{{ __('tours.booking.vat_included') }}</div>

            @php
                // L'acconto si propone solo se attivo E la partenza è abbastanza
                // lontana da poter incassare il saldo in tempo (vedi
                // Settings::depositAvailableFor).
                $depositOn = $this->depositAvailable;
                $bankOn = \App\Support\Settings::bankTransferEnabled();
                $total = (float) ($this->pricing['total_amount'] ?? 0);
                $depAmount = round($total * \App\Support\Settings::depositPercentage() / 100, 2);
                $balanceDays = \App\Support\Settings::balanceDueDays();
            @endphp

            {{-- Scelta acconto / intero --}}
            @if($depositOn)
                <div class="bk-pay-box mb-15">
                    <div class="small fw-semibold mb-2"><i class="fa-solid fa-wallet text-primary me-1"></i>{{ __('tours.booking.pay_now_title') }}</div>
                    <label class="bk-pay-opt">
                        <input type="radio" wire:model="paymentChoice" value="full">
                        <span>{{ __('tours.booking.pay_full') }} · <strong>€{{ number_format($total, 2, ',', '.') }}</strong></span>
                    </label>
                    <label class="bk-pay-opt">
                        <input type="radio" wire:model="paymentChoice" value="deposit">
                        <span>{{ __('tours.booking.pay_deposit', ['percent' => \App\Support\Settings::depositPercentage()]) }} · <strong>€{{ number_format($depAmount, 2, ',', '.') }}</strong>
                            <span class="text-muted d-block" style="font-size:.76rem">{{ trans_choice('tours.booking.balance_due_days', $balanceDays, ['days' => $balanceDays]) }}</span></span>
                    </label>
                </div>

                {{-- Avviso saldo: visibile solo se il cliente sceglie l'acconto. --}}
                @if($paymentChoice === 'deposit')
                    <div class="bk-balance-notice mb-15">
                        <i class="fa-solid fa-triangle-exclamation me-1"></i>
                        {{ trans_choice('tours.booking.balance_notice', $balanceDays, [
                            'days' => $balanceDays,
                            'amount' => '€'.number_format($total - $depAmount, 2, ',', '.'),
                        ]) }}
                    </div>
                @endif
            @endif

            {{-- Scelta metodo: carta / bonifico istantaneo --}}
            @if($bankOn)
                @php $bankExpiryHours = \App\Support\Settings::bankTransferExpiryHours(); @endphp
                <div class="bk-pay-box mb-15">
                    <div class="small fw-semibold mb-2"><i class="fa-solid fa-credit-card text-primary me-1"></i>{{ __('tours.booking.payment_method') }}</div>
                    <label class="bk-pay-opt">
                        <input type="radio" wire:model="paymentMethod" value="card">
                        <span>{{ __('tours.booking.pay_card') }} <span class="text-muted">{{ __('tours.booking.pay_card_hint') }}</span></span>
                    </label>
                    <label class="bk-pay-opt">
                        <input type="radio" wire:model="paymentMethod" value="bank_transfer">
                        <span>{{ __('tours.booking.pay_bank') }}
                            <span class="text-muted d-block" style="font-size:.76rem">{{ __('tours.booking.pay_bank_hint', ['hours' => $bankExpiryHours.'h']) }}</span></span>
                    </label>
                </div>
            @endif

            {{-- Minimo partecipanti: prima del pagamento il cliente sa se la
                 partenza è già garantita. Se non lo è, l'avviso spiega quanti
                 ne mancano e offre WhatsApp per trovarne una confermata. --}}
            @if($depStatus && $depStatus['required'])
                @if($depStatus['confirmed'])
                    <div class="bk-min-notice is-confirmed mb-15">
                        <i class="fa-solid fa-circle-check me-1"></i>
                        <strong>{{ __('tours.booking.departure_confirmed') }}.</strong>
                        {{ __('tours.booking.departure_confirmed_hint') }}
                    </div>
                @else
                    <div class="bk-min-notice is-pending mb-15">
                        <strong class="d-block mb-1"><i class="fa-solid fa-triangle-exclamation me-1"></i>{{ __('tours.booking.departure_not_guaranteed') }}</strong>
                        <span class="d-block mb-1">{{ __('tours.booking.departure_not_guaranteed_text', [
                            'participants' => $depStatus['participants'],
                            'min' => $depStatus['minimum'],
                            'missing' => $depStatus['missing'],
                        ]) }}</span>
                        <span class="d-block mb-2">{{ \App\Support\Settings::minParticipantsNotice($depStatus['minimum']) }}</span>
                        @if($wa = $this->confirmedDepartureWhatsappLink)
                            <a href="{{ $wa }}" target="_blank" rel="noopener" class="bk-wa-btn">
                                <i class="fa-brands fa-whatsapp me-1"></i>{{ __('tours.booking.departure_whatsapp_cta') }}
                            </a>
                        @endif
                    </div>
                @endif
            @endif

            {{-- Prenotazione a 0€: visibile solo all'agenzia AUTORIZZATA (il
                 permesso si abilita agenzia per agenzia dalle impostazioni admin).
                 Il conteggio dei posti omaggio riverifica il permesso lato server,
                 quindi non basta manomettere il campo per ottenere lo sconto. --}}
            @if($this->canBookComplimentary())
                <div class="bk-doc-block mb-15 p-2 rounded" style="background:#fff8e6;border:1px solid #f3d98b">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" wire:model.live="complimentary" id="bk-complimentary">
                        <label class="form-check-label small fw-semibold" for="bk-complimentary">
                            <i class="fa-solid fa-gift text-warning me-1"></i>Prenotazione omaggio (0 €)
                        </label>
                    </div>
                    @if($complimentary)
                        <input type="text" wire:model.blur="complimentaryReason" class="bk-input mt-2"
                               maxlength="200" placeholder="Motivo dell'omaggio (facoltativo)">
                        <small class="d-block text-muted mt-1" style="font-size:.75rem">
                            I posti occupano comunque la barca. Nessun pagamento verrà richiesto al cliente
                            e su questa prenotazione non maturano provvigioni.
                        </small>
                    @endif
                </div>
            @endif

            {{-- Terms --}}
            {{-- I documenti si aprono in un modale invece che in una pagina nuova.
                 Erano <a href> dentro la <label> della checkbox: cliccandoli il
                 browser attivava la checkbox (comportamento standard della label)
                 e il link non si apriva mai. Il modale evita anche di far uscire
                 il cliente dal form a metà compilazione. --}}
            <div class="form-check mb-15">
                <input class="form-check-input" type="checkbox" wire:model="terms" id="bk-terms">
                <label class="form-check-label small" for="bk-terms">
                    {!! __('tours.booking.accept_terms', [
                        'terms' => '<button type="button" class="bk-legal-link" data-legal="terms">'.__('tours.booking.accept_terms_terms').'</button>',
                        'privacy' => '<button type="button" class="bk-legal-link" data-legal="privacy">'.__('tours.booking.accept_terms_privacy').'</button>',
                    ]) !!}
                </label>
                @error('terms') <small class="d-block text-danger">{{ $message }}</small> @enderror
            </div>

            @if($errorMessage)
                <div class="alert alert-danger small mb-15">{{ $errorMessage }}</div>
            @endif

            <button type="button" class="tg-btn tg-btn-switch-animation w-100" wire:click="requestSubmit" wire:loading.attr="disabled" wire:target="requestSubmit,submit,confirmSplit" @disabled($this->hasChildrenWithErrors || $adultsCount < 1 || ($this->maxSeats !== null && ($this->maxSeats <= 0 || $this->totalSelected > $this->maxSeats)))>
                <span wire:loading.remove wire:target="requestSubmit,submit,confirmSplit">
                    <i class="fa-solid fa-lock me-2"></i>{{ __('tours.booking.submit') }}
                </span>
                <span wire:loading wire:target="requestSubmit,submit,confirmSplit">
                    <i class="fa-solid fa-spinner fa-spin me-2"></i>{{ __('tours.booking.submitting') }}
                </span>
            </button>

            {{-- Modale: il gruppo verrà diviso su più catamarani --}}
            @if($showSplitModal)
                <div class="bk-modal-overlay" wire:key="split-modal">
                    <div class="bk-modal" role="dialog" aria-modal="true">
                        <div class="bk-modal-head">
                            <i class="fa-solid fa-triangle-exclamation"></i>
                            <h5>{{ __('tours.booking.split_modal_title') }}</h5>
                        </div>
                        <div class="bk-modal-body">
                            <p>
                                {!! __('tours.booking.split_modal_text', [
                                    'seats' => '<strong>'.e($this->totalSelected).'</strong>',
                                    'boats' => '<strong>'.e($this->splitCatamaransCount).'</strong>',
                                ]) !!}
                            </p>
                            <p class="text-muted small mb-0">
                                {{ __('tours.booking.split_modal_hint') }}
                            </p>
                        </div>
                        <div class="bk-modal-actions">
                            <button type="button" class="tg-btn w-100" wire:click="confirmSplit" wire:loading.attr="disabled" wire:target="confirmSplit">
                                <i class="fa-solid fa-check me-2"></i>{{ __('tours.booking.split_modal_continue') }}
                            </button>
                            <button type="button" class="bk-modal-btn-outline w-100" wire:click="closeSplitModal">
                                <i class="fa-solid fa-calendar-day me-2"></i>{{ __('tours.booking.split_modal_change_date') }}
                            </button>
                            @if ($waSplitLink = \App\Support\WhatsApp::businessLink())
                                <a href="{{ $waSplitLink }}" target="_blank" rel="noopener" class="bk-modal-btn-wa w-100">
                                    <i class="fa-brands fa-whatsapp me-2"></i>{{ __('tours.booking.split_modal_whatsapp') }}
                                </a>
                            @endif
                        </div>
                    </div>
                </div>
            @endif

            <small class="d-block text-muted text-center mt-2" style="font-size:.78rem">
                <i class="fa-solid fa-shield-alt me-1"></i>{{ __('tours.booking.secure_payment') }}
            </small>
        @endif

        {{-- Modali documenti legali. Il contenuto arriva dagli stessi partial
             delle pagine /termini-condizioni e /privacy-policy: un solo testo
             da aggiornare, nessuna copia che diverge. Restano in italiano
             anche nelle altre lingue (sono testi contrattuali). --}}
        <div class="bk-legal-overlay" id="bk-legal-terms" hidden>
            <div class="bk-legal-modal" role="dialog" aria-modal="true" aria-labelledby="bk-legal-terms-title">
                <div class="bk-legal-head">
                    <h5 id="bk-legal-terms-title">Termini e Condizioni</h5>
                    <button type="button" class="bk-legal-close" data-legal-close aria-label="{{ __('common.a11y.close') }}">&times;</button>
                </div>
                <div class="bk-legal-body legal-page">
                    @include('pages.partials._terms-body')
                </div>
            </div>
        </div>

        <div class="bk-legal-overlay" id="bk-legal-privacy" hidden>
            <div class="bk-legal-modal" role="dialog" aria-modal="true" aria-labelledby="bk-legal-privacy-title">
                <div class="bk-legal-head">
                    <h5 id="bk-legal-privacy-title">Privacy Policy</h5>
                    <button type="button" class="bk-legal-close" data-legal-close aria-label="{{ __('common.a11y.close') }}">&times;</button>
                </div>
                <div class="bk-legal-body legal-page">
                    @include('pages.partials._privacy-body')
                </div>
            </div>
        </div>
    </div>

    {{-- Styles --}}
    <style>
        .booking-widget .bk-input { border-radius: 50px; padding: .55rem 1rem; border: 1.5px solid #eef0f3; width: 100%; background: #fff; font-size: .88rem; }
        .booking-widget .bk-input:focus { outline: none; border-color: var(--tg-theme-secondary); box-shadow: 0 0 0 3px rgba(var(--tg-theme-secondary-rgb, 124,55,255),.12); }
        .booking-widget .bk-textarea { border-radius: 14px; padding: .65rem 1rem; border: 1.5px solid #eef0f3; width: 100%; font-size: .88rem; resize: vertical; }
        .booking-widget .bk-textarea:focus { outline: none; border-color: var(--tg-theme-secondary); box-shadow: 0 0 0 3px rgba(var(--tg-theme-secondary-rgb, 124,55,255),.12); }
        .booking-widget .bk-account-box { background: #f8fafc; border: 1.5px solid #eef0f3; border-radius: 14px; padding: .75rem 1rem; }
        .booking-widget .bk-pay-box { background: #f8fafc; border: 1.5px solid #eef0f3; border-radius: 14px; padding: .75rem 1rem; }
        .booking-widget .bk-pay-opt { display: flex; align-items: flex-start; gap: .55rem; padding: .4rem 0; font-size: .88rem; cursor: pointer; }
        .booking-widget .bk-pay-opt input { margin-top: .2rem; }
        .booking-widget .bk-label { font-size: .78rem; font-weight: 600; color: #0E1B33; margin-bottom: .35rem; display: block; }
        .booking-widget .bk-min-notice { background: #fff8e6; border: 1px solid #ffe39a; border-radius: 12px; padding: .6rem .8rem; font-size: .8rem; color: #6b4e00; line-height: 1.45; }
        /* Avviso scadenza saldo: più marcato del min-notice perché è un impegno
           di pagamento che il cliente deve notare prima di confermare. */
        .booking-widget .bk-balance-notice { background: #fff4e5; border: 1px solid #ffcf99; border-radius: 12px; padding: .65rem .85rem; font-size: .82rem; color: #7a4a00; line-height: 1.5; font-weight: 500; }
        .booking-widget .bk-balance-notice i { color: #e07b00; }

        .booking-widget .bk-stepper { display: inline-flex; align-items: center; background: #f4f4f4; border-radius: 50px; padding: 3px; gap: 4px; }
        .booking-widget .bk-stepper button { width: 26px; height: 26px; border-radius: 50%; border: 0; background: #fff; color: #0E1B33; font-weight: 700; font-size: 1rem; line-height: 1; display: inline-flex; align-items: center; justify-content: center; }
        .booking-widget .bk-stepper button:disabled { opacity: .3; cursor: not-allowed; }
        .booking-widget .bk-stepper button.plus { background: var(--tg-theme-secondary); color: #fff; }
        .booking-widget .bk-stepper .qty { min-width: 22px; text-align: center; font-weight: 700; font-size: .9rem; color: #0E1B33; }

        /* Link ai documenti legali dentro la label della checkbox.
           Sono <button> e non <a>: dentro una <label for=...> il click su un
           link attiva la checkbox invece di seguirlo. L'arancione e' il
           secondario del tema, con fallback se la variabile non c'e'. */
        .bk-legal-link {
            background: none; border: 0; padding: 0; font: inherit; cursor: pointer;
            color: var(--tg-theme-secondary, #ff7d2c);
            text-decoration: underline; text-underline-offset: 2px;
        }
        .bk-legal-link:hover { filter: brightness(.88); }
        .bk-legal-link:focus-visible { outline: 2px solid var(--tg-theme-secondary, #ff7d2c); outline-offset: 2px; border-radius: 3px; }

        /* Modale documenti legali */
        .bk-legal-overlay { position: fixed; inset: 0; background: rgba(14,27,51,.55); display: flex; align-items: center; justify-content: center; z-index: 1090; padding: 1rem; }
        .bk-legal-overlay[hidden] { display: none; }
        .bk-confirmed-legend { display: flex; align-items: center; gap: 6px; margin-top: -8px; }
        .bk-confirmed-dot { width: 8px; height: 8px; border-radius: 50%; background: #16a34a; display: inline-block; }
        .bk-confirmed-tag { color: #16a34a; margin-left: 2px; }
        .flatpickr-calendar.bk-fp-theme .flatpickr-day.bk-confirmed-day { position: relative; }
        .flatpickr-calendar.bk-fp-theme .flatpickr-day.bk-confirmed-day::after { content: ''; position: absolute; left: 50%; bottom: 3px; width: 5px; height: 5px; margin-left: -2.5px; border-radius: 50%; background: #16a34a; }
        .bk-dep-badge { display: inline-flex; align-items: center; font-size: .8rem; font-weight: 600; border-radius: 50px; padding: 4px 10px; }
        .bk-dep-badge.is-confirmed { background: rgba(22,163,74,.1); color: #15803d; }
        .bk-dep-badge.is-pending { background: rgba(245,158,11,.12); color: #b45309; }
        .bk-min-notice.is-confirmed { background: rgba(22,163,74,.08); border-color: rgba(22,163,74,.3); color: #166534; }
        .bk-min-notice.is-pending { background: rgba(245,158,11,.08); border-color: rgba(245,158,11,.35); color: #92400e; }
        .bk-wa-btn { display: inline-flex; align-items: center; background: #25D366; color: #fff !important; border-radius: 50px; padding: 6px 14px; font-weight: 600; font-size: .85rem; text-decoration: none; }
        .bk-wa-btn:hover { background: #1ebe5a; }
        .bk-addon-row { display: flex; align-items: center; justify-content: space-between; gap: 10px; }
        .bk-addon-row + .bk-addon-row { margin-top: 8px; }
        .bk-addon-name { line-height: 1.25; }
        .bk-guarantee { border: 1px solid rgba(2,132,199,.25); background: rgba(2,132,199,.05); border-radius: 12px; padding: 10px 12px; }
        .bk-guarantee.is-on { border-color: rgba(22,163,74,.45); background: rgba(22,163,74,.06); }
        .bk-legal-modal { background: #fff; border-radius: 18px; max-width: 760px; width: 100%; max-height: 85vh; display: flex; flex-direction: column; box-shadow: 0 20px 60px rgba(0,0,0,.25); overflow: hidden; }
        .bk-legal-head { display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding: 1rem 1.25rem; border-bottom: 1px solid #eef0f3; }
        .bk-legal-head h5 { margin: 0; font-size: 1.05rem; font-weight: 700; color: #0E1B33; }
        .bk-legal-close { background: none; border: 0; font-size: 1.6rem; line-height: 1; color: #64748b; cursor: pointer; padding: 0 .25rem; }
        .bk-legal-close:hover { color: #0E1B33; }
        /* Il corpo scorre: i documenti sono lunghi e il modale non deve uscire dallo schermo. */
        .bk-legal-body { padding: 1rem 1.25rem 1.5rem; overflow-y: auto; font-size: .88rem; line-height: 1.6; color: #0E1B33; }
        .bk-legal-body h2 { font-size: 1rem; font-weight: 700; margin: 1.2rem 0 .5rem; }
        .bk-legal-body h3 { font-size: .92rem; font-weight: 700; margin: 1rem 0 .4rem; }
        .bk-legal-body p { margin-bottom: .6rem; }

        /* Modale split catamarani */
        .bk-modal-overlay { position: fixed; inset: 0; background: rgba(14,27,51,.55); display: flex; align-items: center; justify-content: center; z-index: 1080; padding: 1rem; }
        .bk-modal { background: #fff; border-radius: 18px; max-width: 420px; width: 100%; box-shadow: 0 20px 60px rgba(0,0,0,.25); overflow: hidden; }
        .bk-modal-head { display: flex; align-items: center; gap: .6rem; padding: 1rem 1.25rem; background: #fff8e6; color: #6b4e00; }
        .bk-modal-head i { font-size: 1.3rem; }
        .bk-modal-head h5 { margin: 0; font-size: 1.05rem; font-weight: 700; }
        .bk-modal-body { padding: 1rem 1.25rem; font-size: .9rem; color: #0E1B33; line-height: 1.5; }
        .bk-modal-body p { margin-bottom: .6rem; }
        .bk-modal-actions { padding: 0 1.25rem 1.25rem; display: flex; flex-direction: column; gap: .55rem; }
        .bk-modal-btn-outline { display: inline-flex; align-items: center; justify-content: center; padding: .6rem 1rem; border-radius: 50px; border: 1.5px solid #e2e8f0; background: #fff; color: #0E1B33; font-weight: 600; font-size: .9rem; text-decoration: none; }
        .bk-modal-btn-outline:hover { background: #f4f4f4; }
        .bk-modal-btn-wa { display: inline-flex; align-items: center; justify-content: center; padding: .6rem 1rem; border-radius: 50px; border: 0; background: #25D366; color: #fff; font-weight: 600; font-size: .9rem; text-decoration: none; }
        .bk-modal-btn-wa:hover { background: #1ebe57; color: #fff; }

        .booking-widget .bk-summary-mini { background: #fafafa; border-radius: 10px; padding: .65rem .85rem; }
        .booking-widget .bk-summary-line { display: flex; justify-content: space-between; padding: .2rem 0; font-size: .85rem; color: #0E1B33; }
        .booking-widget .bk-summary-line.discount { color: #198754; }

        .booking-widget .tg-tour-about-coast .total-price { font-size: 22px; }
        .booking-widget .tg-btn { background: var(--tg-theme-secondary); color: #fff; padding: 14px 22px; font-weight: 600; }
        .booking-widget .tg-btn:hover { background: var(--tg-theme-secondary); filter: brightness(.85); color: #fff; }
        .booking-widget .tg-btn:disabled { opacity: .5; cursor: not-allowed; }
        .booking-widget .tg-tour-about-extra .tg-filter-list ul li { padding: .35rem 0; }

        /* Disponibilità per catamarano */
        .booking-widget .bk-cat-avail { display: flex; flex-wrap: wrap; gap: .35rem; }
        .booking-widget .bk-cat-chip {
            display: inline-flex; align-items: center; gap: .15rem;
            background: #f1f5f9; color: #334155; border: 1px solid #e2e8f0;
            border-radius: 50px; padding: 3px 11px; font-size: .74rem; font-weight: 600;
        }
        .booking-widget .bk-cat-chip em { font-style: normal; font-weight: 500; opacity: .75; }
        .booking-widget .bk-cat-chip.is-full { background: #fef2f2; color: #b91c1c; border-color: #fecaca; opacity: .8; }

        .booking-widget .bk-reductions-info { line-height: 1.7; }
        .booking-widget .bk-reduction-chip {
            display: inline-block; background: color-mix(in srgb, var(--tg-theme-secondary) 10%, #fff); color: var(--tg-theme-secondary); border-radius: 50px;
            padding: 2px 10px; font-size: .72rem; font-weight: 600;
            margin-right: .25rem; margin-bottom: .2rem;
        }
        .booking-widget .bk-reduction-chip em { font-style: normal; opacity: .7; font-weight: 500; }

        .booking-widget .bk-children-wrap { display: flex; flex-direction: column; gap: .65rem; }
        .booking-widget .bk-child-row {
            border: 1.5px solid #eef0f3; border-radius: 14px; padding: .65rem .75rem; background: #fafafa;
        }
        .booking-widget .bk-child-row-head {
            display: flex; align-items: center; justify-content: space-between; margin-bottom: .35rem;
        }
        .booking-widget .bk-child-num { font-weight: 700; font-size: .82rem; color: #0E1B33; }
        .booking-widget .bk-child-remove {
            background: transparent; border: 0; color: #6c757d; padding: 0 .25rem;
            cursor: pointer; transition: color .15s; font-size: .85rem;
        }
        .booking-widget .bk-child-remove:hover { color: #dc3545; }
        .booking-widget .bk-child-resolved {
            margin-top: .5rem; padding: .4rem .6rem; background: #f0fdf4; border: 1px solid #bbf7d0;
            border-radius: 10px; font-size: .8rem; color: #14532d;
            display: flex; align-items: center; gap: .35rem; flex-wrap: wrap;
        }
        .booking-widget .bk-child-resolved strong { color: #0E1B33; }

        /* Time radios as pill chips */
        .booking-widget .tg-tour-about-time .form-check {
            display: inline-flex; align-items: center; gap: .35rem;
        }
        .booking-widget .tg-tour-about-time .form-check-input {
            margin: 0; transform: none;
        }

        /* Flatpickr theme override (purple) */
        .flatpickr-calendar.bk-fp-theme .flatpickr-day.selected,
        .flatpickr-calendar.bk-fp-theme .flatpickr-day.selected:hover { background: var(--tg-theme-secondary); border-color: var(--tg-theme-secondary); }
        .flatpickr-calendar.bk-fp-theme .flatpickr-day.today:not(.selected) { border-color: var(--tg-theme-secondary); color: var(--tg-theme-secondary); }
        .flatpickr-calendar.bk-fp-theme .flatpickr-day.flatpickr-disabled { text-decoration: line-through; opacity: .35; }
    </style>

    {{-- Flatpickr init for date input --}}
    @if(!empty($availableDates))
        <script>
            (function () {
                function initBookingDatePicker() {
                    const el = document.getElementById('booking-date-input');
                    if (!el || typeof flatpickr === 'undefined') return;
                    if (el._fp) return; // già inizializzato
                    const dates = JSON.parse(el.dataset.availableDates || '[]');
                    if (dates.length === 0) return;
                    el._fp = flatpickr(el, {
                        enable: dates,
                        minDate: 'today',
                        maxDate: dates[dates.length - 1],
                        dateFormat: 'Y-m-d',
                        disableMobile: true,
                        defaultDate: el.dataset.current || null,
                        // Nomi di mesi/giorni: dal locale globale impostato in
                        // layouts/public.blade.php (flatpickr.localize).
                        //
                        // Niente altInput qui: il campo è readonly e stilizzato
                        // dal template (.input dentro un wrapper wire:ignore);
                        // altInput lo nasconderebbe sostituendolo con un clone
                        // non stilizzato. Il valore mostrato resta Y-m-d, come
                        // prima di questo intervento.
                        // Pallino verde sulle date con una partenza già confermata.
                        onDayCreate: function (dObj, dStr, fp, dayElem) {
                            const confirmed = JSON.parse(el.dataset.confirmedDates || '[]');
                            if (confirmed.length && confirmed.indexOf(fp.formatDate(dayElem.dateObj, 'Y-m-d')) !== -1) {
                                dayElem.classList.add('bk-confirmed-day');
                                dayElem.title = @json(__('tours.booking.departure_confirmed'));
                            }
                        },
                        onChange: function (selectedDates, dateStr) {
                            if (window.Livewire && dateStr) {
                                @this.call('pickDate', dateStr);
                            }
                        },
                    });
                    el._fp.calendarContainer && el._fp.calendarContainer.classList.add('bk-fp-theme');
                }
                if (document.readyState !== 'loading') {
                    initBookingDatePicker();
                } else {
                    document.addEventListener('DOMContentLoaded', initBookingDatePicker);
                }
                document.addEventListener('livewire:navigated', initBookingDatePicker);
                document.addEventListener('livewire:update', initBookingDatePicker);
            })();
        </script>
    @endif

    {{-- Apertura/chiusura dei modali legali. Fuori dall'@if del datepicker:
         la checkbox dei termini c'e' sempre, anche senza calendario. Delega
         sul document, cosi' sopravvive ai re-render di Livewire senza doversi
         riagganciare. --}}
    <script>
        (function () {
            if (window.__bkLegalModals) return; // una volta sola per pagina
            window.__bkLegalModals = true;

            function apri(tipo) {
                const el = document.getElementById('bk-legal-' + tipo);
                if (!el) return;
                el.hidden = false;
                document.body.style.overflow = 'hidden'; // niente scroll dietro al modale
                const chiudi = el.querySelector('[data-legal-close]');
                chiudi && chiudi.focus();
            }

            function chiudiTutti() {
                document.querySelectorAll('.bk-legal-overlay').forEach(function (el) { el.hidden = true; });
                document.body.style.overflow = '';
            }

            document.addEventListener('click', function (e) {
                const trigger = e.target.closest('.bk-legal-link');
                if (trigger) {
                    e.preventDefault();
                    apri(trigger.dataset.legal);
                    return;
                }
                // Chiusura: pulsante X, oppure click sullo sfondo fuori dal riquadro.
                if (e.target.closest('[data-legal-close]') || e.target.classList.contains('bk-legal-overlay')) {
                    chiudiTutti();
                }
            });

            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') chiudiTutti();
            });
        })();
    </script>
</div>
