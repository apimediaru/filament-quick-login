@php
    $label = $account['name'] ?? $account['identifier'];
    $distinctIdentifier = $label !== $account['identifier'] && $account['identifier'] !== '';
    $identifierId = $headingId.'-account-'.$loop->index;
    $description = implode(' ', array_filter([
        $distinctIdentifier ? $identifierId : null,
        $group['name'] !== null ? $headingId : null,
    ]));
@endphp
<li class="fi-quick-login-account" data-identifier="{{ $account['identifier'] }}" @if ($account['current']) aria-current="true" @endif>
    <span class="fi-quick-login-avatar" aria-hidden="true">{{ mb_substr(\Illuminate\Support\Str::initials($label, true), 0, 2) }}</span>
    @if ($account['selection'] !== null)
        <button class="fi-quick-login-row" type="submit" name="selection" value="{{ $account['selection'] }}"
            aria-label="{{ $label }}" title="{{ $label }}"
            @if ($description !== '') aria-describedby="{{ $description }}" @endif
        >
    @else
        <div class="fi-quick-login-account-label" title="{{ $label }}">
    @endif
        <span class="fi-quick-login-identity">
            <strong>{{ $label }}</strong>
        </span>
        @if ($account['current'])
            <x-heroicon-m-check class="fi-quick-login-end" aria-hidden="true" />
            <span class="fi-sr-only">{{ __('filament-quick-login::login.active') }}</span>
        @elseif ($account['selection'] !== null)
            <x-heroicon-m-arrow-right-end-on-rectangle class="fi-quick-login-end" aria-hidden="true" />
        @endif
    @if ($account['selection'] !== null)
        </button>
    @else
        </div>
    @endif
    @if ($distinctIdentifier)
        <span class="fi-quick-login-identifier" id="{{ $identifierId }}">{{ $account['identifier'] }}</span>
    @endif
    @component('filament-quick-login::role-labels', [
        'labels' => $account['roles'],
        'roleAccount' => implode(' · ', array_filter([$label, $distinctIdentifier ? $account['identifier'] : null, $group['name']], filled(...))),
    ])
    @endcomponent
    @if ($account['hint'] !== null)
        <small class="fi-quick-login-unavailable-reason">{{ $account['hint'] }}</small>
    @endif
</li>
