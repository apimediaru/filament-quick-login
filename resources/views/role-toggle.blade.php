<button type="button" class="fi-quick-login-role-toggle" x-ref="toggle"
    @if (count($labels) === 1) x-bind:disabled="!clipped" @endif
    aria-label="{{ __('filament-quick-login::login.roles_for', ['account' => $roleAccount]) }}"
    @unless ($inline) x-bind:aria-controls="$id('fi-quick-login-role-list')" @endunless
    @if (count($labels) > 1)
        x-bind:aria-describedby="$id('fi-quick-login-role-summary') + ' ' + $id('fi-quick-login-role-count')"
    @else
        x-bind:aria-describedby="$id('fi-quick-login-role-summary')"
    @endif
    aria-expanded="false" x-bind:aria-expanded="expanded.toString()"
    x-on:click="expanded = !expanded; if (expanded) $nextTick(() => ($refs.list.lastElementChild ?? $refs.list).scrollIntoView({ block: 'nearest' }))"
>
    <span class="fi-quick-login-roles" x-ref="label" x-bind:id="$id('fi-quick-login-role-summary')">{{ $labels[0] }}</span>
    @if (count($labels) > 1)
        <span class="fi-quick-login-role-count" x-bind:id="$id('fi-quick-login-role-count')">+{{ count($labels) - 1 }}</span>
    @endif
    <x-heroicon-m-chevron-down class="fi-quick-login-role-chevron" aria-hidden="true" />
</button>
