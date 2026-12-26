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
            positionList() {
                const button = $refs.toggle.getBoundingClientRect()
                const account = $el.closest('.fi-quick-login-account')?.getBoundingClientRect()
                const row = account && account.height < innerHeight / 2 ? account : button
                const container = $el.closest('.fi-quick-login-panel, .fi-quick-login-list')?.getBoundingClientRect()
                if (!button.width || button.bottom <= Math.max(0, container?.top ?? 0)
                    || button.top >= Math.min(innerHeight, container?.bottom ?? innerHeight)) {
                    this.expanded = false
                    return
                }

                const panel = $refs.list
                const margin = 12
                const below = innerHeight - row.bottom - margin
                const above = row.top - margin
                const up = below < panel.scrollHeight + 2 && above > below
                panel.style.maxHeight = Math.max(0, up ? above : below) + 'px'
                panel.style.top = (up ? row.top - panel.offsetHeight : row.bottom) + 'px'
                const rightLimit = document.documentElement.clientWidth - panel.offsetWidth - margin
                panel.style.left = Math.max(margin, Math.min(button.left, rightLimit)) + 'px'
            },
            dismiss(event) {
                if (!this.expanded) return
                event.preventDefault()
                event.stopImmediatePropagation()
                this.expanded = false
                $refs.toggle.focus()
            }
        }"
        x-id="['fi-quick-login-role-list', 'fi-quick-login-role-summary', 'fi-quick-login-role-count']"
        x-effect="
            if (expanded) {
                $refs.list.showPopover()
                positionList()
            } else if ($refs.list.matches(':popover-open')) {
                $refs.list.hidePopover()
            }
        "
        x-on:resize.window="if (expanded) positionList()"
        x-on:scroll.window.capture="if (expanded && !$refs.list.contains($event.target)) positionList()"
        x-on:click.window="if (expanded && !$el.contains($event.target)) expanded = false"
        x-on:focusout="if ($event.relatedTarget && !$el.contains($event.relatedTarget)) expanded = false"
        x-on:keydown.escape="dismiss($event)"
    >
        <button type="button" class="fi-quick-login-role-toggle" x-ref="toggle"
            @if (count($labels) === 1) x-bind:disabled="!clipped" @endif
            aria-label="{{ __('filament-quick-login::login.roles_for', ['account' => $roleAccount]) }}"
            x-bind:aria-controls="$id('fi-quick-login-role-list')"
            @if (count($labels) > 1)
                x-bind:aria-describedby="$id('fi-quick-login-role-summary') + ' ' + $id('fi-quick-login-role-count')"
            @else
                x-bind:aria-describedby="$id('fi-quick-login-role-summary')"
            @endif
            aria-expanded="false" x-bind:aria-expanded="expanded.toString()"
            x-on:click="$refs.toggle.focus({ preventScroll: true }); expanded = !expanded"
        >
            <span class="fi-quick-login-roles" x-ref="label" x-bind:id="$id('fi-quick-login-role-summary')">{{ $labels[0] }}</span>
            @if (count($labels) > 1)
                <span class="fi-quick-login-role-count" x-bind:id="$id('fi-quick-login-role-count')">+{{ count($labels) - 1 }}</span>
            @endif
            <x-heroicon-m-chevron-down class="fi-quick-login-role-chevron" aria-hidden="true" />
        </button>
        <div class="fi-quick-login-role-content" x-ref="list" popover="manual">
            <strong aria-hidden="true">{{ __('filament-quick-login::login.roles') }} <span>{{ count($labels) }}</span></strong>
            <ul class="fi-quick-login-role-list" x-bind:id="$id('fi-quick-login-role-list')" tabindex="0"
                aria-label="{{ __('filament-quick-login::login.roles_for', ['account' => $roleAccount]) }}">
                @foreach ($labels as $label)
                    <li>{{ $label }}</li>
                @endforeach
            </ul>
        </div>
    </div>
@endif
