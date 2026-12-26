@if ($labels !== [])
    @php($inline = $inline ?? false)
    <div class="fi-quick-login-role-details"
        x-data="{
            expanded: false,
            clipped: false,
            observer: null,
            init() {
                if ({{ count($labels) }} !== 1) return
                this.observer = new ResizeObserver(() => {
                    if (this.expanded) return
                    this.clipped = $refs.label.scrollWidth > $refs.label.clientWidth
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
    >
        @if ($inline)
            <ul class="fi-quick-login-role-list" x-ref="list"
                aria-label="{{ __('filament-quick-login::login.roles_for', ['account' => $roleAccount]) }}">
                <li>
                    @include('filament-quick-login::role-toggle')
                </li>
                @foreach (array_slice($labels, 1) as $label)
                    <li x-cloak x-show="expanded">{{ $label }}</li>
                @endforeach
            </ul>
        @else
            @include('filament-quick-login::role-toggle')
            <div class="fi-quick-login-role-content" x-ref="list" x-cloak x-show="expanded">
                <ul class="fi-quick-login-role-list" x-bind:id="$id('fi-quick-login-role-list')" tabindex="0"
                    aria-label="{{ __('filament-quick-login::login.roles_for', ['account' => $roleAccount]) }}">
                    @foreach ($labels as $label)
                        <li>{{ $label }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
@endif
