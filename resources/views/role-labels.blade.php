@if ($labels !== [])
    <div class="fi-quick-login-role-details"
        x-data="{
            expanded: false,
            clipped: false,
            observer: null,
            init() {
                if ({{ count($labels) }} !== 1) return
                this.observer = new ResizeObserver(() => {
                    this.clipped = $refs.label.scrollWidth > $refs.label.clientWidth
                    if (!this.clipped) this.expanded = false
                })
                this.observer.observe($refs.label)
            },
            destroy() { this.observer?.disconnect() },
            dismiss(event) {
                if (!this.expanded) return
                event.preventDefault()
                event.stopImmediatePropagation()
                this.expanded = false
                $refs.toggle.focus()
            }
        }"
        x-id="['fi-quick-login-role-list', 'fi-quick-login-role-summary', 'fi-quick-login-role-count']"
        x-on:click.window="if (expanded && !$el.contains($event.target)) expanded = false"
        x-on:focusout="if ($event.relatedTarget && !$el.contains($event.relatedTarget)) expanded = false"
        x-on:keydown.escape="dismiss($event)"
        x-on:dropdown-escape="dismiss($event)"
    >
        <button type="button" class="fi-quick-login-role-toggle" x-ref="toggle"
            @if ($switcher ?? false) tabindex="-1" @endif
            @if (count($labels) === 1) x-bind:disabled="!clipped" @endif
            aria-label="{{ __('filament-quick-login::login.roles_for', ['account' => $roleAccount]) }}"
            x-bind:aria-controls="$id('fi-quick-login-role-list')"
            @if (count($labels) > 1)
                x-bind:aria-describedby="$id('fi-quick-login-role-summary') + ' ' + $id('fi-quick-login-role-count')"
            @else
                x-bind:aria-describedby="$id('fi-quick-login-role-summary')"
            @endif
            aria-expanded="false" x-bind:aria-expanded="expanded.toString()"
            x-on:click="expanded = !expanded; if (expanded) $nextTick(() => $refs.list.scrollIntoView({ block: 'nearest' }))"
        >
            <span class="fi-quick-login-roles" x-ref="label" x-bind:id="$id('fi-quick-login-role-summary')">{{ $labels[0] }}</span>
            @if (count($labels) > 1)
                <span class="fi-quick-login-role-count" x-bind:id="$id('fi-quick-login-role-count')">+{{ count($labels) - 1 }}</span>
            @endif
        </button>
        <ul class="fi-quick-login-role-list" x-ref="list" x-cloak x-show="expanded"
            x-bind:id="$id('fi-quick-login-role-list')" tabindex="{{ ($switcher ?? false) ? -1 : 0 }}"
            aria-label="{{ __('filament-quick-login::login.roles_for', ['account' => $roleAccount]) }}">
            @foreach ($labels as $label)
                <li>{{ $label }}</li>
            @endforeach
        </ul>
    </div>
@endif
