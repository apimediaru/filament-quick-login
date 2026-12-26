<div class="fi-quick-login-switcher" wire:ignore>
    @isset($currentLabel)
        <div class="fi-quick-login-control"
            x-data="{
                expanded: false,
                close(restoreFocus = false) {
                    if (!this.expanded) return
                    this.expanded = false
                    if (restoreFocus) $refs.trigger.focus()
                },
                focusAccount(last) {
                    this.expanded = true
                    $nextTick(() => {
                        const rows = $refs.panel.querySelectorAll('button[name=selection]')
                        const target = rows[last ? rows.length - 1 : 0] ?? $refs.panel
                        target.focus()
                    })
                }
            }"
            x-on:focusout="if ($event.relatedTarget && !$el.contains($event.relatedTarget)) close()"
            x-on:livewire:navigate.document="close()"
            x-on:keydown.escape="if (expanded) { $event.preventDefault(); $event.stopPropagation(); close(true) }"
            x-id="['fi-quick-login-panel']"
        >
            <button type="button" class="fi-quick-login-current" x-ref="trigger"
                aria-label="{{ __('filament-quick-login::login.switch') }}"
                aria-expanded="false" x-bind:aria-expanded="expanded.toString()"
                x-bind:aria-controls="$id('fi-quick-login-panel')"
                x-on:click="expanded = !expanded; if (expanded) $nextTick(() => $refs.panel.focus())"
                x-on:keydown.down.prevent="focusAccount(false)"
                x-on:keydown.up.prevent="focusAccount(true)"
            >
                <x-heroicon-m-arrows-right-left class="fi-quick-login-swap" aria-hidden="true" />
                <span class="fi-quick-login-header-label">
                    <strong>{{ $currentLabel }}</strong>
                    @if ($currentRoles === [] && $currentIdentifier !== '')
                        <span id="fi-quick-login-current-identifier" class="fi-quick-login-identifier">{{ $currentIdentifier }}</span>
                    @endif
                </span>
            </button>
            @component('filament-quick-login::role-labels', ['labels' => $currentRoles, 'roleAccount' => $currentLabel])
            @endcomponent

            <div class="fi-quick-login-panel" x-ref="panel" x-bind:id="$id('fi-quick-login-panel')"
                x-cloak x-show="expanded" tabindex="-1" role="region" aria-label="{{ __('filament-quick-login::login.switch') }}"
                x-on:click.outside="if (!$refs.trigger.contains($event.target)) close()"
                x-on:keydown.down.self.prevent="focusAccount(false)"
                x-on:keydown.up.self.prevent="focusAccount(true)"
            >
                @include('filament-quick-login::accounts', ['switcher' => true])
            </div>
        </div>
    @endisset
</div>
