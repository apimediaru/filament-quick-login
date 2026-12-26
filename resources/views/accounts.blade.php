<form method="post" action="{{ $action }}" class="fi-quick-login-card" aria-labelledby="fi-quick-login-heading"
    x-data="{
        describedField: null,
        rows() { return [...$el.querySelectorAll('button[name=selection]:enabled')] },
        identifierField() {
            const inputs = [...document.querySelectorAll('form#form input')]
                .filter(input => !input.matches(':disabled, [readonly]')
                    && input.getClientRects().length && getComputedStyle(input).visibility === 'visible'
                    && !input.closest('[inert], [aria-hidden=true]'))
            const preferred = inputs.filter(input => input.autocomplete === 'username')
            if (preferred.length) return preferred.length === 1 ? preferred[0] : null
            const fallback = inputs.filter(input => ['email', 'tel', 'text'].includes(input.type))
            return fallback.length === 1 ? fallback[0] : null
        },
        describeShortcut() {
            const field = this.identifierField()
            const id = 'fi-quick-login-shortcut'
            for (const input of new Set([this.describedField, field])) {
                if (!input) continue
                const ids = new Set((input.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean))
                if (input === field && $el.getClientRects().length && this.rows().length) ids.add(id)
                else ids.delete(id)
                if (ids.size) input.setAttribute('aria-describedby', [...ids].join(' '))
                else input.removeAttribute('aria-describedby')
            }
            this.describedField = field
        },
        focusRow(event) {
            if (event.defaultPrevented || event.isComposing || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return
            const rows = this.rows()
            if (!rows.length) return
            const row = event.target.closest('.fi-quick-login-account')?.querySelector('button[name=selection]:enabled')
            const next = event.key === 'ArrowDown'
            let index = rows.indexOf(row)
            if (index < 0) index = next ? -1 : 0
            event.preventDefault()
            event.stopPropagation()
            rows[(index + (next ? 1 : -1) + rows.length) % rows.length].focus()
        },
        focusRoles(event) {
            const account = event.target.closest('.fi-quick-login-account')
            const target = event.key === 'ArrowRight' && event.target.matches('.fi-quick-login-row')
                ? account?.querySelector('.fi-quick-login-role-toggle:enabled')
                : event.key === 'ArrowLeft' && event.target.closest('.fi-quick-login-role-details')
                    ? account?.querySelector('.fi-quick-login-row:enabled') : null
            if (!target) return
            event.preventDefault()
            event.stopPropagation()
            target.focus()
        }
    }"
    x-on:keydown.down="if (!$event.target.matches('.fi-quick-login-role-list')) focusRow($event)"
    x-on:keydown.up="if (!$event.target.matches('.fi-quick-login-role-list')) focusRow($event)"
    @if ($switcher)
        x-on:submit="$refs.query.value = window.location.search.slice(1)"
        x-on:keydown.left="focusRoles($event)" x-on:keydown.right="focusRoles($event)"
    @else
        x-init="$nextTick(() => describeShortcut())"
        x-on:resize.window="describeShortcut()"
        x-on:focusin.window="if ($event.target.matches('form#form input')) describeShortcut()"
        x-on:change.window="if ($event.target.matches('[name=fi-quick-login-tab]')) $nextTick(() => describeShortcut())"
        x-on:keydown.window="
            if (['ArrowDown', 'ArrowUp'].includes($event.key) && $el.getClientRects().length
                && ($event.target === document.body || ($event.target === identifierField() && !$event.target.value)
                    || $event.target.matches('[data-quick-login-tab]:checked'))) focusRow($event)
        "
    @endif
>
    @csrf
    @if ($switcher)
        <input type="hidden" name="query" value="{{ $query }}" x-ref="query">
    @endif

    <h2>
        <span id="fi-quick-login-heading">
            {{ $switcher ? __('filament-quick-login::login.switch') : __('filament-quick-login::login.title') }}
        </span>
        @unless ($switcher)
            <x-filament::badge color="gray" icon="heroicon-m-code-bracket" aria-hidden="true">local</x-filament::badge>
        @endunless
    </h2>

    <div class="fi-quick-login-groups">
        @foreach ($groups as $group)
            @php($headingId = 'fi-quick-login-group-'.$loop->index)
            <div class="fi-quick-login-group" data-color="{{ $loop->index % 4 }}"
                @if ($group['name'] !== null) role="group" aria-labelledby="{{ $headingId }}" @endif>
                @if ($group['name'] !== null)
                    <h3 id="{{ $headingId }}" class="fi-quick-login-organization">
                        {{ $group['name'] }}
                        <span aria-hidden="true">{{ count($group['accounts']) }}</span>
                    </h3>
                @endif
                <ul class="fi-quick-login-accounts">
                    @foreach ($group['accounts'] as $account)
                        @if ($switcher)
                            @include('filament-quick-login::switcher-account')
                            @continue
                        @endif
                        <li class="fi-quick-login-account">
                            <button class="fi-quick-login-row"
                                @if ($account['selection'] !== null)
                                    type="submit" name="selection" value="{{ $account['selection'] }}"
                                    @if ($group['name'] !== null) aria-describedby="{{ $headingId }}" @endif
                                @else
                                    type="button" disabled
                                @endif
                            >
                                <span class="fi-quick-login-avatar" aria-hidden="true">{{ mb_substr(\Illuminate\Support\Str::initials($account['name'] ?: $account['identifier'], true), 0, 2) }}</span>
                                <span class="fi-quick-login-identity">
                                    @if ($account['name'] && $account['name'] !== $account['identifier'])
                                        <strong>{{ $account['name'] }}</strong>
                                    @endif
                                    <span class="fi-quick-login-identifier">{{ $account['identifier'] }}</span>
                                    @if ($account['hint'])
                                        <small>{{ $account['hint'] }}</small>
                                    @endif
                                </span>
                                @if ($account['selection'] !== null)
                                    <x-heroicon-m-arrow-right-end-on-rectangle class="fi-quick-login-end" aria-hidden="true" />
                                @endif
                            </button>
                            @include('filament-quick-login::role-labels', [
                                'labels' => $account['roles'],
                                'roleAccount' => implode(' · ', array_filter([$account['name'] ?? $account['identifier'], $group['name']])),
                            ])
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </div>

    @unless ($switcher)
        <span id="fi-quick-login-shortcut" hidden>{{ __('filament-quick-login::login.shortcut') }}</span>
    @endunless
    @php($hasChoices = collect($groups)->pluck('accounts')->collapse()->contains(fn ($account) => $account['selection'] !== null))
    @if ($switcher && !$hasChoices)
        <p class="fi-quick-login-empty">{{ __('filament-quick-login::login.no_alternatives') }}</p>
    @endif
    @if ($switcher || $hasChoices)
        <div class="fi-quick-login-hints" aria-hidden="true">
            @if ($hasChoices)
                <span><kbd>↑</kbd><kbd>↓</kbd> {{ $switcher ? __('filament-quick-login::login.select') : __('filament-quick-login::login.select_account') }}</span>
                <span><kbd>↵</kbd> {{ $switcher ? __('filament-quick-login::login.switch_to') : __('filament-quick-login::login.enter') }}</span>
            @endif
            @if ($switcher)
                <span><kbd>Esc</kbd> {{ __('filament-quick-login::login.close') }}</span>
            @endif
        </div>
    @endif
</form>
