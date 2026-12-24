<style>
    .fi-simple-page-content:has(.fi-quick-login), .fi-quick-login-switcher {
        --ql-ink: #191c21;
        --ql-muted: #606570;
        --ql-paper: #fff;
        --ql-line: #e4e4e7;
        --ql-soft: color-mix(in srgb, var(--ql-ink) 6%, transparent);
        --ql-accent: #8962df;
        color: var(--ql-ink);
    }
    .dark :is(.fi-simple-page-content:has(.fi-quick-login), .fi-quick-login-switcher) {
        --ql-ink: #f3f3f5;
        --ql-muted: #b0b0bc;
        --ql-paper: #1c1c20;
        --ql-line: #37373e;
    }
    :is(.fi-quick-login-current, .fi-quick-login-group)[data-color="1"] { --ql-accent: #00a48d; }
    :is(.fi-quick-login-current, .fi-quick-login-group)[data-color="2"] { --ql-accent: #3886ee; }
    :is(.fi-quick-login-current, .fi-quick-login-group)[data-color="3"] { --ql-accent: #dc7050; }

    .fi-quick-login-card { min-width: 0; font-size: .875rem; line-height: 1.4; }
    .fi-quick-login-card h2 { font-size: 1.125rem; font-weight: 650; letter-spacing: -.025em; margin-bottom: 1.125rem; }
    .fi-quick-login-group + .fi-quick-login-group { margin-top: .875rem; }
    .fi-quick-login-organization {
        display: flex;
        align-items: center;
        gap: .45rem;
        margin-bottom: .35rem;
        font-size: .8rem;
        font-weight: 650;
        overflow-wrap: anywhere;
    }
    .fi-quick-login-organization::before {
        content: "";
        width: .5rem;
        height: .5rem;
        border-radius: 50%;
        background: var(--ql-accent);
        flex: none;
    }
    .fi-quick-login-organization span { font-size: .72rem; color: var(--ql-muted); font-weight: 500; }
    .fi-quick-login-organization::after { content: ""; flex: 1; height: 1px; background: var(--ql-line); }
    .fi-quick-login-accounts { margin-inline: -.5rem; }
    .fi-quick-login-row, .fi-quick-login-current {
        display: flex;
        align-items: center;
        gap: .65rem;
        border-radius: .625rem;
        text-align: start;
        padding: .5rem;
        cursor: pointer;
        color: var(--ql-ink);
    }
    .fi-quick-login-row { width: 100%; min-height: 3.5rem; }
    .fi-quick-login-row:disabled { opacity: .65; cursor: not-allowed; }
    .fi-quick-login-row:enabled:is(:hover, :focus-visible), .fi-quick-login-current:hover {
        background: color-mix(in srgb, var(--ql-accent) 10%, transparent);
    }
    :is(.fi-quick-login-row, .fi-quick-login-current):focus-visible {
        outline: 2px solid var(--ql-accent);
        outline-offset: -2px;
    }
    .fi-quick-login-avatar {
        flex: none;
        display: grid;
        place-items: center;
        width: 2.125rem;
        height: 2.125rem;
        border-radius: 50%;
        font-size: .75rem;
        font-weight: 650;
        background: color-mix(in srgb, var(--ql-accent) 16%, var(--ql-paper));
        color: color-mix(in srgb, var(--ql-accent) 60%, var(--ql-ink));
    }
    .fi-quick-login-identity { flex: 1; min-width: 0; overflow-wrap: anywhere; }
    .fi-quick-login-identity strong { display: block; font-size: .875rem; font-weight: 600; letter-spacing: -.012em; }
    .fi-quick-login-email, .fi-quick-login-current-organization, .fi-quick-login-roles, .fi-quick-login-identity small {
        color: var(--ql-muted);
        font-size: .75rem;
        font-weight: 400;
    }
    .fi-quick-login-email, .fi-quick-login-identity small { display: block; }
    .fi-quick-login-row > .fi-quick-login-roles { max-width: 32%; text-align: end; overflow-wrap: anywhere; }
    .fi-quick-login-end { flex: none; width: 1rem; opacity: 0; color: var(--ql-muted); }
    .fi-quick-login-row:enabled:is(:hover, :focus-visible) .fi-quick-login-end { opacity: 1; }
    .fi-quick-login-row[aria-current] .fi-quick-login-end { opacity: 1; color: var(--ql-accent); }

    .fi-quick-login-hints {
        display: flex;
        gap: 1rem;
        border-top: 1px solid var(--ql-line);
        margin-top: .75rem;
        padding-top: .875rem;
        color: var(--ql-muted);
        font-size: .75rem;
    }
    .fi-quick-login-hints span { display: flex; align-items: center; gap: .3rem; }
    .fi-quick-login-hints kbd {
        font: 500 .7rem/1.125rem monospace;
        min-width: 1.25rem;
        padding-inline: .25rem;
        text-align: center;
        border: 1px solid var(--ql-line);
        box-shadow: 0 1px 0 var(--ql-line);
        border-radius: .3rem;
    }

    .fi-quick-login-switcher .fi-dropdown-panel {
        width: min(26rem, calc(100vw - 2rem));
        max-height: 75dvh;
        padding: 1rem 1.25rem;
        background: var(--ql-paper);
        border-radius: .875rem;
    }
    .fi-quick-login-switcher { margin-inline-start: .5rem; }
    .fi-quick-login-current { padding-block: .25rem; line-height: 1.4; }
    .fi-quick-login-current .fi-quick-login-swap { display: none; }
    .fi-quick-login-current-organization::before {
        content: "";
        display: inline-block;
        vertical-align: .1em;
        width: .45rem;
        height: .45rem;
        margin-inline-end: .25rem;
        border-radius: 50%;
        background: var(--ql-accent);
    }
    .fi-quick-login-current > svg { width: 1rem; color: var(--ql-muted); }
    .fi-quick-login-current-organization + .fi-quick-login-roles::before { content: " · "; }
    .fi-quick-login-current .fi-quick-login-identity { max-width: min(17rem, 22vw); }
    .fi-quick-login-current .fi-quick-login-identity,
    .fi-quick-login-current strong { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

    @media (max-width: 47.999rem) {
        .fi-quick-login-hints, .fi-quick-login-current .fi-quick-login-chevron { display: none; }
        .fi-quick-login-switcher { flex-shrink: 0; }
        .fi-topbar-end:has(~ .fi-quick-login-switcher) { min-width: 0; gap: .5rem; }
        .fi-topbar-end:has(~ .fi-quick-login-switcher) .fi-user-menu { flex-shrink: 0; }
        .fi-quick-login-current {
            max-width: 100%;
            padding: .25rem .375rem;
            gap: .375rem;
            line-height: 1.3;
            background: var(--ql-soft);
        }
        .fi-quick-login-current .fi-quick-login-swap { display: block; flex: none; }
        .fi-topbar-end:has(.fi-global-search) ~ .fi-quick-login-switcher .fi-quick-login-swap { display: none; }
        .fi-quick-login-current .fi-quick-login-identity { max-width: min(44vw, 14rem); }
        .fi-quick-login-current :is(.fi-quick-login-current-organization, .fi-quick-login-roles) {
            display: block;
            overflow: hidden;
            text-overflow: ellipsis;
            font-size: .6875rem;
        }
        .fi-quick-login-current .fi-quick-login-roles::before { content: none; }
        .fi-quick-login-switcher .fi-dropdown-panel { padding: .875rem; }
        .fi-quick-login-row { gap: .45rem; }
        .fi-quick-login-identity strong { font-size: .8125rem; }
        .fi-quick-login-avatar { width: 1.875rem; height: 1.875rem; }
        .fi-quick-login-row > .fi-quick-login-roles { font-size: .7rem; }
        .fi-quick-login-row:not([aria-current]) .fi-quick-login-end { display: none; }
    }
</style>
