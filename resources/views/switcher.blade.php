<div class="fi-quick-login-switcher" wire:ignore>
    @isset($currentName)
        @php
            $description = implode(' ', array_filter([
                $currentOrganization === null ? null : 'fi-quick-login-current-organization',
                $currentRoles === [] ? null : 'fi-quick-login-current-roles',
            ]));
        @endphp
        {{-- Older Filament 5 dropdowns do not implement menu keyboard navigation. --}}
        <x-filament::dropdown placement="bottom-end" size shift width="md"
            x-on:keydown.down="if (!$refs.panel.hasAttribute('role')) {
                $event.preventDefault()
                if ($refs.panel.contains($event.target)) $focus.within($refs.panel).wrap().next()
                else { open($event); $nextTick(() => $focus.within($refs.panel).first()) }
            }"
            x-on:keydown.up="if (!$refs.panel.hasAttribute('role')) {
                $event.preventDefault()
                if ($refs.panel.contains($event.target)) $focus.within($refs.panel).wrap().previous()
                else { open($event); $nextTick(() => $focus.within($refs.panel).last()) }
            }"
            x-on:keyup="if (!$refs.panel.hasAttribute('role') && ['Enter', ' '].includes($event.key) && !$refs.panel.contains($event.target)) {
                $nextTick(() => $focus.within($refs.panel).first())
            }"
            x-on:keydown.escape="if (!$refs.panel.hasAttribute('role')) $refs.trigger.focus()"
        >
            <x-slot name="trigger">
                <button type="button" x-ref="trigger" class="fi-quick-login-current" data-color="{{ $currentGroup % 4 }}"
                    aria-label="{{ __('filament-quick-login::login.current', ['name' => $currentName]) }}"
                    @if ($description) aria-describedby="{{ $description }}" @endif>
                    <x-heroicon-m-arrows-right-left class="fi-quick-login-swap" aria-hidden="true" />
                    <span class="fi-quick-login-identity">
                        <strong>{{ $currentName }}</strong>
                        @if ($currentOrganization !== null)
                            <span id="fi-quick-login-current-organization" class="fi-quick-login-current-organization">{{ $currentOrganization }}</span>
                        @endif
                        @include('filament-quick-login::role-labels', ['labels' => $currentRoles, 'labelId' => 'fi-quick-login-current-roles'])
                    </span>
                    <x-heroicon-m-chevron-up-down class="fi-quick-login-chevron" aria-hidden="true" />
                </button>
            </x-slot>

            @include('filament-quick-login::accounts', ['switcher' => true])
        </x-filament::dropdown>

        @include('filament-quick-login::account-styles')
    @endisset
</div>
