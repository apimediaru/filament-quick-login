<div class="fi-quick-login-switcher" wire:ignore>
    @isset($currentName)
        @php
            $description = implode(' ', array_filter([
                $currentIdentifier === null ? null : 'fi-quick-login-current-identifier',
                $currentOrganization === null ? null : 'fi-quick-login-current-organization',
            ]));
        @endphp
        {{-- Older Filament 5 dropdowns do not implement menu keyboard navigation. --}}
        <x-filament::dropdown placement="bottom-end" :flip="false" size shift width="md"
            x-on:keydown.down="if (!$refs.panel.hasAttribute('role')) {
                $event.preventDefault()
                if ($refs.panel.contains($event.target)) $focus.within($refs.panel).wrap().next()
                else { open($event); $nextTick(() => $refs.panel.querySelector('button[name=selection]')?.focus()) }
            }"
            x-on:keydown.up="if (!$refs.panel.hasAttribute('role')) {
                $event.preventDefault()
                if ($refs.panel.contains($event.target)) $focus.within($refs.panel).wrap().previous()
                else { open($event); $nextTick(() => [...$refs.panel.querySelectorAll('button[name=selection]')].at(-1)?.focus()) }
            }"
            x-on:keyup="if (!$refs.panel.hasAttribute('role') && ['Enter', ' '].includes($event.key) && !$refs.panel.contains($event.target)) {
                $nextTick(() => $refs.panel.querySelector('button[name=selection]')?.focus())
            }"
            x-on:keydown.escape="if (!$refs.panel.hasAttribute('role')) $refs.trigger.focus()"
        >
            <x-slot name="trigger">
                <button type="button" x-ref="trigger" class="fi-quick-login-current" data-color="{{ $currentGroup % 4 }}"
                    aria-label="{{ __('filament-quick-login::login.current', ['name' => $currentName]) }}"
                    @if ($description !== '') aria-describedby="{{ $description }}" @endif>
                    <x-heroicon-m-arrows-right-left class="fi-quick-login-swap" aria-hidden="true" />
                    <span class="fi-quick-login-identity">
                        <strong>{{ $currentName }}</strong>
                        @if ($currentIdentifier !== null)
                            <span id="fi-quick-login-current-identifier" class="fi-quick-login-identifier">{{ $currentIdentifier }}</span>
                        @endif
                        @if ($currentOrganization !== null)
                            <span id="fi-quick-login-current-organization" class="fi-quick-login-current-organization">
                                <span class="fi-quick-login-organization-name">{{ $currentOrganization }}</span>
                                @if ($currentOrganizationSuffix !== null)
                                    <span class="fi-quick-login-organization-suffix">{{ $currentOrganizationSuffix }}</span>
                                @endif
                            </span>
                        @endif
                    </span>
                    <x-heroicon-m-chevron-up-down class="fi-quick-login-chevron" aria-hidden="true" />
                </button>
            </x-slot>

            @include('filament-quick-login::accounts', ['switcher' => true])
        </x-filament::dropdown>
        @include('filament-quick-login::role-labels', [
            'labels' => $currentRoles,
            'roleAccount' => implode(' · ', array_filter([
                $currentName,
                implode(' ', array_filter([$currentOrganization, $currentOrganizationSuffix])),
            ])),
        ])
    @endisset
</div>
