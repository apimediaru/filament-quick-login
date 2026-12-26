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
    @if ($account['selection'] !== null)
        <button class="fi-quick-login-row" type="submit" name="selection" value="{{ $account['selection'] }}"
            @if ($description !== '') aria-describedby="{{ $description }}" @endif
        >{{ $label }}</button>
    @else
        <strong class="fi-quick-login-account-label">{{ $label }}</strong>
    @endif
    @component('filament-quick-login::role-labels', [
        'labels' => $account['roles'],
        'roleAccount' => implode(' · ', array_filter([$label, $distinctIdentifier ? $account['identifier'] : null, $group['name']], filled(...))),
        'inline' => true,
    ])
        @if ($distinctIdentifier)
            <span class="fi-quick-login-identifier" id="{{ $identifierId }}">{{ $account['identifier'] }}</span>
        @endif
    @endcomponent
    @if ($account['current'])
        <x-heroicon-m-check class="fi-quick-login-end" aria-hidden="true" />
        <span class="fi-sr-only">{{ __('filament-quick-login::login.active') }}</span>
    @endif
    @if ($account['hint'] !== null)
        <small class="fi-quick-login-unavailable-reason">{{ $account['hint'] }}</small>
    @endif
</li>
