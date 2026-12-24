<div class="fi-quick-login">
    <div class="fi-quick-login-bar" aria-hidden="true">
        <x-heroicon-o-arrow-right-start-on-rectangle />
        <span><x-heroicon-o-code-bracket /> local</span>
    </div>

    <fieldset class="fi-quick-login-tabs">
        <legend class="fi-sr-only">{{ __('filament-quick-login::login.method') }}</legend>
        <label>
            <input class="fi-sr-only" type="radio" name="fi-quick-login-tab" checked>
            {{ __('filament-quick-login::login.password') }}
        </label>
        <label>
            <input class="fi-sr-only" type="radio" name="fi-quick-login-tab" data-quick-login-tab>
            {{ __('filament-quick-login::login.title') }}
        </label>
    </fieldset>

    @include('filament-quick-login::accounts', ['switcher' => false])
    @include('filament-quick-login::account-styles')

    <style>
        .fi-quick-login-bar, .fi-quick-login-tabs { display: none; }

        .fi-simple-main:has(.fi-quick-login):has(form#form) {
            width: calc(100% - 2rem);
            max-width: 57rem;
            padding: 0;
            margin-block: 2rem;
            background: transparent;
            box-shadow: none;
        }

        /* Filament can render the hook directly in the schema or inside a display:contents wrapper. */
        .fi-simple-page-content:has(.fi-quick-login):has(form#form) {
            display: grid;
            grid-template-columns: minmax(0, .86fr) minmax(0, 1.14fr);
            grid-template-rows: auto 1fr auto auto auto 1fr;
            gap: 0 clamp(2rem, 5vw, 4rem);

            > .fi-simple-header, > .fi-sc, .fi-quick-login { display: contents; }

            .fi-quick-login-bar {
                grid-area: 1 / 1 / 2 / -1;
                display: flex;
                align-items: center;
                justify-content: space-between;
                border-bottom: 1px solid var(--ql-line);
                padding-bottom: 1rem;
                margin-bottom: 2.25rem;
            }
            .fi-quick-login-bar > svg {
                width: 2rem;
                height: 2rem;
                padding: .3rem;
                border-radius: .6rem;
                color: #281b07;
                background: #ffb429;
                stroke-width: 2;
            }
            .fi-quick-login-bar span {
                display: flex;
                align-items: center;
                gap: .35rem;
                font: 500 .75rem monospace;
                color: var(--ql-muted);
            }
            .fi-quick-login-bar span svg { width: 1rem; }
            .fi-simple-header .fi-logo {
                grid-area: 1 / 1 / 2 / -1;
                align-self: center;
                margin: 0 5rem 3.25rem 2.65rem;
                font-size: 1.05rem;
                text-align: start;
                overflow-wrap: anywhere;
            }
            .fi-simple-header-heading { grid-area: 3 / 1; text-align: start; }
            .fi-simple-header-subheading { grid-area: 4 / 1; text-align: start; }
            > .fi-sc > .fi-grid-col:has(form#form) { grid-area: 5 / 1; margin-top: 1.5rem; }
            .fi-quick-login-card {
                grid-area: 2 / 2 / -1 / 3;
                align-self: center;
                background: var(--ql-paper);
                border: 1px solid var(--ql-line);
                border-radius: 1rem;
                padding: 1.25rem;
                box-shadow: 0 3px 12px #00000006, 0 1px 3px #00000005;
            }
        }

        @media (max-width: 47.999rem) {
            .fi-simple-main:has(.fi-quick-login):has(form#form) {
                max-width: 28rem;
                margin-block: 1.5rem;
            }
            .fi-simple-page-content:has(.fi-quick-login):has(form#form) {
                grid-template-columns: minmax(0, 1fr);
                grid-template-rows: auto auto auto auto auto;
                .fi-quick-login-bar { margin-bottom: 1rem; }
                .fi-simple-header .fi-logo { margin-bottom: 2rem; font-size: .95rem; }
                .fi-quick-login-tabs {
                    grid-area: 2 / 1;
                    display: flex;
                    padding: .2rem;
                    border-radius: .65rem;
                    background: var(--ql-soft);
                    margin-bottom: 1rem;
                }
                .fi-quick-login-tabs label {
                    flex: 1;
                    text-align: center;
                    font-size: .8125rem;
                    font-weight: 550;
                    padding: .5rem .125rem;
                    color: var(--ql-muted);
                    border-radius: .5rem;
                    cursor: pointer;
                }
                .fi-quick-login-tabs label:has(:checked) {
                    background: var(--ql-paper);
                    color: var(--ql-ink);
                    box-shadow: 0 1px 4px #0001;
                }
                .fi-quick-login-tabs label:has(:focus-visible) { outline: 2px solid #e8a12c; }
                .fi-quick-login-card { grid-area: 3 / 1 / -1 / 2; padding: .875rem; }
                .fi-quick-login-card h2 { display: none; }
                &:not(:has([data-quick-login-tab]:checked)) .fi-quick-login-card,
                &:has([data-quick-login-tab]:checked) :is(.fi-simple-header-heading, .fi-simple-header-subheading, .fi-grid-col:has(form#form)) {
                    display: none;
                }
            }
        }
    </style>
</div>
