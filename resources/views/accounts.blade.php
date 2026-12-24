<form method="post" action="{{ $action }}" class="fi-quick-login-card" aria-labelledby="fi-quick-login-heading"
    @if ($switcher)
        x-bind:role="$refs.panel.hasAttribute('role') ? null : 'menu'"
        x-on:submit="$refs.query.value = window.location.search.slice(1)"
    @else
        x-data x-on:keydown.down.prevent="$focus.wrap().next()" x-on:keydown.up.prevent="$focus.wrap().previous()"
        x-on:keydown.window="
            if (($event.key === 'ArrowDown' || $event.key === 'ArrowUp')
                && !$event.defaultPrevented && !$event.isComposing
                && !$event.altKey && !$event.ctrlKey && !$event.metaKey && !$event.shiftKey
                && ($event.target === document.body
                    || ($event.target.matches('form#form input[type=email]') && !$event.target.value)
                    || $event.target.matches('[data-quick-login-tab]:checked'))
                && $el.getClientRects().length && $el.querySelector('button:enabled')) {
                $event.preventDefault()
                if ($event.key === 'ArrowDown') $focus.first()
                else $focus.last()
            }
        "
    @endif
>
    @csrf
    @if ($switcher)
        <input type="hidden" name="query" value="{{ $query }}" x-ref="query">
    @endif

    <h2 id="fi-quick-login-heading">{{ $switcher ? __('filament-quick-login::login.switch') : __('filament-quick-login::login.title') }}</h2>

    <div class="fi-quick-login-groups" @if ($switcher) role="none" @endif>
        @foreach ($groups as $group)
            @php($headingId = 'fi-quick-login-group-'.$loop->index)
            <div class="fi-quick-login-group" data-color="{{ $loop->index % 4 }}"
                @if ($group['name'] !== null) role="group" aria-labelledby="{{ $headingId }}"
                @elseif ($switcher) role="none" @endif>
                @if ($group['name'] !== null)
                    <h3 id="{{ $headingId }}" class="fi-quick-login-organization">
                        {{ $group['name'] }}
                        <span aria-hidden="true">{{ count($group['accounts']) }}</span>
                    </h3>
                @endif
                <ul class="fi-quick-login-accounts" @if ($switcher) role="none" @endif>
                    @foreach ($group['accounts'] as $account)
                        <li @if ($switcher) role="none" @endif>
                            <button class="fi-quick-login-row"
                                @if ($account['selection'] !== null)
                                    type="submit" name="selection" value="{{ $account['selection'] }}"
                                @else
                                    type="button" disabled
                                @endif
                                @if ($switcher) role="menuitem" tabindex="-1" @endif
                                @if ($account['current']) aria-current="true" @endif
                            >
                                <span class="fi-quick-login-avatar" aria-hidden="true">{{ mb_substr(\Illuminate\Support\Str::initials($account['name'] ?: $account['email'], true), 0, 2) }}</span>
                                <span class="fi-quick-login-identity">
                                    @if ($account['name'] && $account['name'] !== $account['email'])
                                        <strong>{{ $account['name'] }}</strong>
                                    @endif
                                    <span class="fi-quick-login-email">{{ $account['email'] }}</span>
                                    @if ($account['hint'])
                                        <small>{{ $account['hint'] }}</small>
                                    @endif
                                </span>
                                @include('filament-quick-login::role-labels', ['labels' => $account['roles']])
                                @if ($account['current'])
                                    <x-heroicon-m-check class="fi-quick-login-end" aria-hidden="true" />
                                @else
                                    <x-heroicon-m-arrow-turn-down-left class="fi-quick-login-end" aria-hidden="true" />
                                @endif
                            </button>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </div>

    <div class="fi-quick-login-hints" aria-hidden="true">
        <span><kbd>↑</kbd><kbd>↓</kbd> {{ __('filament-quick-login::login.select') }}</span>
        <span><kbd>↵</kbd> {{ __('filament-quick-login::login.enter') }}</span>
        @if ($switcher)
            <span><kbd>Esc</kbd> {{ __('filament-quick-login::login.close') }}</span>
        @endif
    </div>
</form>
