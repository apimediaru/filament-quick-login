const assert = require('node:assert/strict');
const { chromium } = require('playwright');

const base = process.env.WORKBENCH_URL ?? 'http://127.0.0.1:8000';

async function checkGroups(container, current) {
    const groups = container.locator('.fi-quick-login-group');
    assert.equal(await groups.count(), 3);
    const companies = [
        ['Northwind', ['alex', 'anna', 'dan']],
        ['Contoso', ['eva', 'hugo', 'leah']],
        ['Fabrikam', ['maya', 'noah', 'zoe']],
    ];
    for (const [index, [name, accounts]] of companies.entries()) {
        const group = groups.nth(index);
        assert.equal(await group.getByRole('heading', { name, exact: true }).isVisible(), true);
        assert.equal(await group.locator('button[name=selection]').count(), accounts.includes(current) ? 2 : 3);
        assert.deepEqual(await group.locator('.fi-quick-login-identifier').allTextContents(),
            accounts.map(account => account + '@example.test'));
    }
    assert.equal(await container.locator('input:not([type=hidden])').count(), 0);
}

function account(container, identifier, company) {
    const group = container.locator('.fi-quick-login-group')
        .filter({ has: container.page().getByRole('heading', { name: company, exact: true }) });
    return group.locator('li[data-identifier=' + JSON.stringify(identifier) + '] > button[name=selection]');
}

async function exactAccount(container, identifier, company) {
    const row = account(container, identifier, company);
    assert.equal(await row.count(), 1);
    return row;
}

const roleDetails = row => row.locator('..').locator('.fi-quick-login-role-details');
const headerRoles = page => page.locator('.fi-quick-login-control > .fi-quick-login-role-details');

async function compactRoles(details, first, count) {
    assert.equal(await details.locator('.fi-quick-login-roles').innerText(), first);
    assert.deepEqual(await details.locator('.fi-quick-login-role-count').allTextContents(), count ? ['+' + count] : []);
}

async function focused(locator) {
    await locator.evaluate(el => {
        if (el !== document.activeElement) throw new Error('Expected focus on ' + el.textContent.trim());
    });
}

function switchTrigger(page) {
    return page.getByRole('button', { name: 'Switch account', exact: true }).and(page.locator('[aria-controls]'));
}

function switchPanel(page) {
    return page.getByRole('region', { name: 'Switch account', exact: true });
}

async function checkMobileTrigger(trigger) {
    assert.equal(await trigger.locator('.fi-quick-login-header-label').isVisible(), false);
    assert.ok(await trigger.locator('.fi-quick-login-swap').isVisible());
    const box = await trigger.boundingBox();
    assert.ok(box.x >= 0 && box.x + box.width <= 320 && box.height >= 44 && box.height <= 64);
}

async function checkIdentifierField(browser) {
    const page = await browser.newPage();
    await page.goto(base + '/login');
    const email = page.locator('form#form input[type=email]');
    await email.evaluate(input => {
        input.type = 'tel';
        input.removeAttribute('autocomplete');
    });
    const phone = page.locator('form#form input[type=tel]');
    await phone.focus();
    await phone.and(page.locator('[aria-describedby~="fi-quick-login-shortcut"]')).waitFor();
    await phone.press('ArrowUp');
    const zoe = await exactAccount(page.locator('.fi-quick-login'), 'zoe@example.test', 'Fabrikam');
    await focused(zoe);
    await phone.evaluate(input => {
        const extra = document.createElement('input');
        extra.type = 'text';
        extra.dataset.extraIdentifier = '';
        input.after(extra);
    });
    await phone.focus();
    await phone.press('ArrowDown');
    await focused(phone);
    assert.ok(!(await phone.getAttribute('aria-describedby'))?.includes('fi-quick-login-shortcut'));
    await phone.evaluate(input => {
        input.autocomplete = 'username';
        document.querySelector('[data-extra-identifier]').autocomplete = 'username';
    });
    await phone.press('ArrowDown');
    await focused(phone);
    await phone.evaluate(input => {
        input.disabled = true;
        document.querySelector('[data-extra-identifier]').style.display = 'none';
    });
    await page.locator('form#form input[type=password]').press('ArrowDown');
    await focused(page.locator('form#form input[type=password]'));
    await page.close();
}

async function checkRolePopover(details) {
    const panel = details.locator('.fi-quick-login-role-content:popover-open');
    await panel.waitFor({ timeout: 3000 });
    assert.ok(await panel.evaluate(el => {
        const rect = el.getBoundingClientRect();
        const row = el.closest('.fi-quick-login-account').getBoundingClientRect();
        return rect.left >= 0 && rect.right <= innerWidth && rect.top >= 0 && rect.bottom <= innerHeight
            && (rect.top >= row.bottom - 1 || rect.bottom <= row.top + 1)
            && el.contains(document.elementFromPoint(rect.x + rect.width / 2, rect.y + rect.height / 2));
    }), 'the popover is visible above or below the account without clipping');
}

async function checkAccountAlignment(container) {
    const rows = await container.locator('.fi-quick-login-account').evaluateAll(accounts => accounts.map(account => {
        const box = selector => account.querySelector(selector)?.getBoundingClientRect();
        const icon = box('.fi-quick-login-end');
        const avatar = box('.fi-quick-login-avatar');
        const role = box('.fi-quick-login-role-toggle');
        const identity = box('.fi-quick-login-identity');
        return {
            fits: !role || (role.left >= identity.right && role.top < identity.bottom && role.bottom > identity.top),
            right: icon.right,
            offset: icon.top + icon.height / 2 - avatar.top - avatar.height / 2,
            gap: role ? icon.left - role.right : null,
        };
    }));
    assert.ok(rows.length > 1);
    for (const row of rows) {
        assert.ok(row.fits, 'the name and role share one line without overlap');
        assert.ok(Math.abs(row.right - rows[0].right) < 1, 'all row actions share the same right edge');
        assert.ok(Math.abs(row.offset) < 1, 'the action stays aligned with the avatar');
        assert.ok(row.gap === null || row.gap >= 8, 'role controls stay clear of the action');
    }
}

async function checkNativeTenancy(browser) {
    for (const isMobile of [false, true]) {
        const page = await browser.newPage({
            viewport: isMobile ? { width: 320, height: 568 } : { width: 1280, height: 900 },
            isMobile,
            hasTouch: isMobile,
        });
        await page.goto(base + '/native/login');
        const username = page.getByLabel('Username');
        const login = page.locator('.fi-quick-login');
        const north = 'Meridian (north-hub)';
        const south = 'Meridian (south-hub)';
        if (isMobile) await page.locator('.fi-quick-login-tabs label:has([data-quick-login-tab])').tap();
        const northLogin = await exactAccount(login, 'ivan', north);
        const southLogin = await exactAccount(login, 'ivan', south);
        await checkAccountAlignment(login);
        const hints = login.locator('.fi-quick-login-hints');
        assert.equal(await hints.isVisible(), !isMobile);
        const unavailable = login.locator('details.fi-quick-login-unavailable');
        assert.equal(await unavailable.getAttribute('open'), null);
        assert.equal(await unavailable.getByText('No access to this panel', { exact: true }).isVisible(), false);

        if (!isMobile) {
            await username.focus();
            await username.and(page.locator('[aria-describedby~="fi-quick-login-shortcut"]')).waitFor();
            await username.press('ArrowDown');
            await focused(northLogin);
            assert.equal(await hints.isVisible(), true);
            await page.keyboard.press('ArrowDown');
            await focused(southLogin);
        }

        const northRoles = roleDetails(northLogin);
        const southRoles = roleDetails(southLogin);
        await compactRoles(northRoles, 'Manager', 9);
        const name = await northLogin.boundingBox();
        const pill = await northRoles.getByRole('button').boundingBox();
        assert.ok(pill.x > name.x + name.width && pill.y < name.y + name.height && pill.height <= 17,
            'a compact role fits next to a short name');
        assert.equal(await northLogin.locator('..').locator('.fi-quick-login-avatar').innerText(), 'IP');
        assert.equal(await northRoles.locator('.fi-quick-login-roles').evaluate(el => el.scrollWidth <= el.clientWidth),
            true, 'the short role fits beside its count even on mobile');
        const longLogin = await exactAccount(login, 'elena-alias', south);
        const longName = longLogin.locator('.fi-quick-login-identity strong');
        assert.equal(await longLogin.getAttribute('title'), await longName.textContent());
        assert.ok(await longName.evaluate(el => el.scrollWidth > el.clientWidth && getComputedStyle(el).textOverflow === 'ellipsis'));
        assert.equal((await longLogin.boundingBox()).height, name.height, 'long names stay on one line');
        await compactRoles(southRoles, 'Dealer', 1);
        assert.equal((await northLogin.boundingBox()).height, (await southLogin.boundingBox()).height);
        assert.equal(await roleDetails(await exactAccount(login, 'anna', 'Northwind')).count(), 0);
        const counter = northRoles.getByRole('button', { name: 'Roles for Ivan Petrov · ivan · ' + north });
        const beforeOpening = await southLogin.boundingBox();
        if (isMobile) await counter.tap();
        else await counter.click();
        assert.equal(await counter.getAttribute('aria-expanded'), 'true');
        await northRoles.getByRole('listitem').nth(9).waitFor({ timeout: 3000 });
        assert.deepEqual(await southLogin.boundingBox(), beforeOpening, 'opening roles leaves the next row in place');
        await checkRolePopover(northRoles);
        const badges = await northRoles.getByRole('listitem').evaluateAll(items =>
            items.map(item => item.getBoundingClientRect()));
        assert.ok(badges.some((badge, index) => index && badge.left > badges[index - 1].right && badge.top === badges[index - 1].top));
        assert.ok(badges.at(-1).top > badges[0].top, 'role badges wrap onto another line');
        await checkAccountAlignment(login);
        assert.deepEqual(await northRoles.getByRole('listitem').allTextContents(),
            ['Manager', 'Reviewer', 'Coordinator', 'Analyst', 'Dispatcher', 'Supervisor', 'Operator', 'Auditor', 'Editor', 'Observer']);
        assert.equal(new URL(page.url()).pathname, '/native/login');
        const southCounter = southRoles.getByRole('button', { name: 'Roles for Ivan Petrov · ivan · ' + south });
        if (isMobile) {
            // The first popover can cover the next account on a narrow screen.
            await counter.tap();
            await northRoles.getByRole('list').waitFor({ state: 'hidden' });
            await southCounter.tap();
        } else await southCounter.press('Enter');
        assert.equal(await counter.getAttribute('aria-expanded'), 'false');
        assert.equal(await southCounter.getAttribute('aria-expanded'), 'true');
        await southCounter.press('Escape');
        await focused(southCounter);
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));

        const alexLogin = await exactAccount(login, 'alex', 'Northwind');
        const singleRole = roleDetails(alexLogin);
        const longLabel = 'Lead administrator for customer service, onboarding, and cross-department operations in the organization';
        await compactRoles(singleRole, longLabel, 0);
        const singleToggle = singleRole.getByRole('button', { name: 'Roles for Alex Rivera · alex · Northwind' });
        await singleToggle.locator('.fi-quick-login-roles').evaluate(el => {
            if (el.scrollWidth <= el.clientWidth) throw new Error('Expected the single label to be clipped');
        });
        if (isMobile) await singleToggle.tap();
        else await singleToggle.press('Enter');
        await singleToggle.and(page.locator('[aria-expanded=true]')).waitFor();
        await checkRolePopover(singleRole);
        if (!isMobile) {
            await singleToggle.press('Tab');
            await focused(singleRole.getByRole('list'));
        }
        assert.equal(await singleRole.getByRole('listitem').innerText(), longLabel);
        assert.equal(new URL(page.url()).pathname, '/native/login');
        await page.keyboard.press('Escape');
        await focused(singleToggle);

        await southLogin.click();
        await page.waitForURL('**/native/south-hub');
        const trigger = switchTrigger(page);
        await trigger.waitFor();
        const currentRoles = headerRoles(page);
        if (!isMobile) {
            assert.equal(await trigger.locator('strong').innerText(), 'Ivan Petrov');
            await compactRoles(currentRoles, 'Dealer', 1);
            await trigger.focus();
            await page.keyboard.press('Tab');
            const currentCounter = currentRoles.getByRole('button', { name: 'Roles for Ivan Petrov' });
            await focused(currentCounter);
            await currentCounter.press('Enter');
            await currentRoles.getByText('An exceptionally long role label used to check wrapping on small screens').waitFor();
            await currentCounter.press('Escape');
            await focused(currentCounter);
        } else {
            await checkMobileTrigger(trigger);
        }

        const menu = switchPanel(page);
        if (isMobile) await trigger.tap();
        else await trigger.press('ArrowDown');
        await menu.waitFor();
        assert.equal(await menu.locator('[aria-current=true]').count(), 1);
        await checkAccountAlignment(menu);
        const southMenu = menu.locator('[aria-current=true][data-identifier=ivan]');
        assert.equal(await southMenu.locator('button[name=selection]').count(), 0);
        await southMenu.getByText('Current account', { exact: true }).waitFor();
        assert.equal(await menu.getByRole('group', { name: south, exact: true }).locator('[aria-current=true]').count(), 1);
        const unavailableInMenu = menu.locator('details.fi-quick-login-unavailable');
        assert.equal(await unavailableInMenu.getAttribute('open'), null);
        assert.equal(await menu.getByText('No access to this panel', { exact: true }).isVisible(), false);
        await unavailableInMenu.locator('summary').click();
        await menu.getByText('No access to this panel', { exact: true }).waitFor();
        await menu.getByText('No available organizations', { exact: true }).waitFor();
        assert.equal(await menu.locator('[data-identifier=denied] button').count(), 0);
        assert.equal(await menu.locator('[data-identifier=no-company] button').count(), 0);

        const northMenu = await exactAccount(menu, 'ivan', north);
        await northMenu.focus();
        const menuCounter = southMenu.getByRole('button', { name: 'Roles for Ivan Petrov · ivan · ' + south });
        if (isMobile) await menuCounter.tap();
        else {
            await focused(northMenu);
            await northMenu.press('ArrowRight');
            await focused(roleDetails(northMenu).getByRole('button'));
            await page.keyboard.press('ArrowLeft');
            await focused(northMenu);
            await page.keyboard.press('ArrowDown');
            await focused(await exactAccount(menu, 'elena-with-a-long-sign-in-identifier-for-workbench', south));
            await menuCounter.focus();
            await menuCounter.press('Enter');
        }
        assert.equal(await menuCounter.getAttribute('aria-expanded'), 'true');
        await checkRolePopover(southMenu.locator('.fi-quick-login-role-details'));
        await menuCounter.press('Escape');
        assert.equal(await menuCounter.getAttribute('aria-expanded'), 'false');
        await focused(menuCounter);
        assert.equal(await menu.isVisible(), true);
        await page.keyboard.press('Escape');
        await menu.waitFor({ state: 'hidden' });
        await focused(trigger);

        await page.getByLabel('Status', { exact: true }).selectOption('closed');
        await page.waitForURL(/filters.*closed/);
        await trigger.click();
        await menu.waitFor();
        await (await exactAccount(menu, 'ivan', north)).click();
        await page.waitForURL('**/native/north-hub');
        if (!isMobile) await compactRoles(headerRoles(page), 'Manager', 9);
        assert.equal(new URL(page.url()).search, '');
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        await trigger.click();
        await menu.waitFor();
        const alexMenu = await exactAccount(menu, 'alex', 'Northwind');
        await alexMenu.focus();
        await page.keyboard.press('ArrowRight');
        const alexMenuToggle = roleDetails(alexMenu).getByRole('button', { name: 'Roles for Alex Rivera · alex · Northwind' });
        await focused(alexMenuToggle);
        await alexMenuToggle.press('Enter');
        await roleDetails(alexMenu).getByRole('listitem').waitFor();
        await alexMenuToggle.press('Escape');
        await alexMenu.click();
        await page.waitForURL('**/native/northwind');
        const alexTrigger = switchTrigger(page);
        if (!isMobile) {
            await alexTrigger.focus();
            await page.keyboard.press('Tab');
            const alexHeaderToggle = headerRoles(page).getByRole('button', { name: 'Roles for Alex Rivera' });
            await focused(alexHeaderToggle);
            await alexHeaderToggle.press('Enter');
            assert.equal(await headerRoles(page).getByRole('listitem').innerText(), longLabel);
            assert.equal(await menu.isVisible(), false);
            await page.evaluate(() => { window.workbenchSpa = true; });
            await page.getByRole('link', { name: 'Alex-only dashboard' }).click();
            await page.waitForURL('**/native/northwind/alex-only');
            assert.equal(await page.evaluate(() => window.workbenchSpa), true);
            await alexTrigger.click();
            await menu.waitFor();
            await (await exactAccount(menu, 'ivan', south)).click();
            await page.waitForURL('**/native/south-hub');
        }
        if (isMobile) await trigger.tap();
        else await trigger.press('Enter');
        await checkLongLabels(page, trigger, menu, south, isMobile);
        await page.close();
    }
}

async function checkSparseLogin(browser) {
    const page = await browser.newPage({ viewport: { width: 1440, height: 900 }, colorScheme: 'dark' });
    await page.goto(base + '/plain/login');
    await page.locator('html.dark').waitFor({ state: 'attached' });
    const checkAlignment = async () => {
        const logo = await page.locator('.fi-simple-header .fi-logo').boundingBox();
        const heading = await page.locator('.fi-quick-login-card h2').boundingBox();
        assert.ok(Math.abs(logo.y - heading.y) <= 2, 'the two columns start at the same height');
        assert.equal(await page.locator('.fi-simple-page-content').evaluate(el => getComputedStyle(el).alignItems), 'start');
        assert.equal(await page.locator('.fi-quick-login').evaluate(el => getComputedStyle(el).alignContent), 'start');
    };
    await checkAlignment();
    await page.getByLabel('Email address').fill('zoe@example.test');
    await page.locator('form#form input[type=password]').fill('incorrect-demo-password');
    await page.getByRole('button', { name: 'Sign in', exact: true }).click();
    await page.locator('form#form [data-validation-error]').first().waitFor();
    await checkAlignment();
    await page.locator('details.fi-quick-login-unavailable summary').click();
    assert.equal(await page.getByText('Account not found', { exact: true }).evaluate(el => getComputedStyle(el).opacity), '1');
    await page.close();
}

async function checkPlainPanel(browser) {
    for (const isMobile of [false, true]) {
        const page = await browser.newPage({
            viewport: isMobile ? { width: 320, height: 568 } : { width: 1440, height: 900 },
            isMobile,
            hasTouch: isMobile,
        });
        await page.goto(base + '/login');
        if (isMobile) await page.locator('.fi-quick-login-tabs label:has([data-quick-login-tab])').tap();
        await (await exactAccount(page.locator('.fi-quick-login'), 'zoe@example.test', 'Fabrikam')).click();
        const avatar = page.locator('.fi-topbar .fi-user-menu-trigger');
        const trigger = switchTrigger(page);
        await trigger.waitFor();
        if (isMobile) await avatar.tap();
        else await avatar.click();
        const link = page.getByText('Single-account panel', { exact: true });
        await link.waitFor();
        assert.equal(await switchPanel(page).isVisible(), false);
        const dark = page.getByRole('menuitemradio', { name: 'Enable dark theme' });
        await dark.click();
        await page.locator('html.dark').waitFor({ state: 'attached' });
        if (!(await link.isVisible())) await avatar.click();
        await link.click();
        await page.waitForURL('**/plain');
        assert.equal(await page.locator('html.dark').count(), 1);
        if (isMobile) await trigger.tap();
        else await trigger.press('Enter');
        const panel = switchPanel(page);
        await panel.getByText('No other available accounts', { exact: true }).waitFor();
        assert.equal(await panel.getByText('No other available accounts', { exact: true }).count(), 1);
        assert.equal(await panel.locator('[aria-current=true]').count(), 1);
        assert.equal(await panel.locator('button[name=selection]').count(), 0);
        assert.notEqual(await panel.locator('details.fi-quick-login-unavailable').getAttribute('open'), null);
        await panel.getByText('Account not found', { exact: true }).waitFor();
        await panel.getByText('zoe@example.test', { exact: true }).waitFor();
        assert.equal(await panel.locator('.fi-quick-login-hints').isVisible(), !isMobile);
        assert.deepEqual(await panel.locator('kbd').allTextContents(), ['Esc']);
        await page.keyboard.press('Escape');
        await focused(trigger);
        await page.close();
    }
}

async function checkLongLabels(page, trigger, menu, south, isMobile) {
    await menu.waitFor();
    const identifier = 'elena-with-a-long-sign-in-identifier-for-workbench';
    const name = 'Elena Alexandra Konstantinova de la Rivera';
    const role = 'An exceptionally long primary role for the organization';
    const selection = await exactAccount(menu, identifier, south);
    await (await exactAccount(menu, 'elena-alias', south)).waitFor();
    assert.equal(await selection.getAttribute('aria-describedby').then(async description => {
        return page.locator('#' + description.split(' ')[0]).innerText();
    }), identifier);
    if (isMobile) await selection.tap();
    else await selection.click();
    await page.waitForURL('**/native/south-hub');
    if (!isMobile) {
        const primary = trigger.getByText(name, { exact: true });
        assert.ok(await primary.evaluate(el => el.scrollWidth > el.clientWidth));
        const roles = headerRoles(page);
        assert.ok(await roles.locator('.fi-quick-login-roles').evaluate(el => el.scrollWidth > el.clientWidth));
        assert.equal(await roles.locator('.fi-quick-login-role-count').innerText(), '+1');
        assert.ok((await trigger.boundingBox()).height <= 48);
        await roles.getByRole('button').click();
        await roles.getByRole('listitem').getByText(role, { exact: true }).waitFor();
        await roles.getByRole('button').press('Escape');
    }
    if (isMobile) await trigger.tap();
    else await trigger.press('Enter');
    const active = menu.locator('[aria-current=true]');
    await active.getByText(name, { exact: true }).waitFor();
    await active.getByText(identifier, { exact: true }).waitFor();
    const longAccount = await active.getByText(name, { exact: true }).boundingBox();
    const summary = await active.locator('.fi-quick-login-roles').boundingBox();
    const badge = await active.locator('.fi-quick-login-role-count').boundingBox();
    assert.ok(summary.x > longAccount.x + longAccount.width && summary.y < longAccount.y + longAccount.height,
        'the current account keeps its role next to the truncated name');
    assert.ok(badge.x >= summary.x + summary.width && badge.y < summary.y + summary.height, 'the counter stays beside the role');
    assert.ok(badge.width < 25 && badge.height < 18, 'the visible counter is compact');
    if (isMobile) {
        await active.getByRole('button').tap();
        await active.getByRole('listitem').getByText(role, { exact: true }).waitFor();
        assert.equal(await menu.locator('.fi-quick-login-hints').isVisible(), false);
    }
    assert.ok(await menu.evaluate(el => el.scrollWidth <= el.clientWidth));
}

async function checkRolePlacement(browser) {
    const page = await browser.newPage({ viewport: { width: 980, height: 570 } });
    try {
        await page.goto(base + '/native/login');
        const list = page.locator('.fi-quick-login-list');
        const first = list.locator('.fi-quick-login-role-toggle').first();
        const panel = list.locator(':popover-open');
        await first.click();
        await panel.waitFor();
        await list.evaluate(el => el.scrollTop = el.scrollHeight);
        await panel.waitFor({ state: 'hidden', timeout: 3000 });

        const last = list.locator('[data-identifier=alex] .fi-quick-login-role-toggle');
        await list.evaluate(el => el.scrollTop = 0);
        await last.scrollIntoViewIfNeeded();
        await last.click();
        await panel.waitFor();
        const box = await panel.boundingBox();
        assert.ok(box.y + box.height <= (await last.boundingBox()).y, 'roles open upward at the lower edge');
        await last.click();
        await panel.waitFor({ state: 'hidden' });
    } finally {
        await page.close();
    }
}

async function checkHeaderLayout(browser) {
    const page = await browser.newPage({ viewport: { width: 768, height: 720 } });
    try {
        await page.goto(base + '/login');
        const login = page.locator('.fi-quick-login');
        await (await exactAccount(login, 'alex@example.test', 'Northwind')).click();
        const trigger = switchTrigger(page);
        const roles = headerRoles(page);
        const roleToggle = roles.getByRole('button');
        const counter = roles.locator('.fi-quick-login-role-count');
        const summary = roles.locator('.fi-quick-login-roles');
        const search = page.getByRole('searchbox');
        const menu = switchPanel(page);

        await trigger.waitFor();
        const name = await trigger.locator('strong').boundingBox();
        const role = await summary.boundingBox();
        assert.ok(Math.abs(name.x - role.x) < 1 && role.y >= name.y + name.height - 1,
            'the top bar role is aligned below the name');
        assert.ok(await roleToggle.evaluate(el => getComputedStyle(el).boxShadow === 'none'));
        const originalRole = await summary.textContent();
        // Stress the header sizing with the long label from the audit.
        await summary.evaluate(label => {
            label.textContent = 'Старший администратор по обработке обращений клиентов и взаимодействию с операционными отделами организации';
        });
        assert.ok(await summary.evaluate(label => label.scrollWidth > label.clientWidth), 'the long role is clipped');
        assert.equal(await counter.innerText(), '+1');
        const counterBox = await counter.boundingBox();
        assert.ok(counterBox.x >= 0 && counterBox.x + counterBox.width <= 768, 'the role counter stays in the viewport');
        assert.ok(await search.evaluate(input => {
            const style = getComputedStyle(input);
            return input.clientWidth > parseFloat(style.paddingLeft) + parseFloat(style.paddingRight);
        }), 'the search input has room for text');
        await search.fill('Northwind');
        await page.locator('.fi-global-search').getByText('Northwind', { exact: true }).waitFor();

        await trigger.press('Enter');
        await menu.waitFor();
        const menuBox = await menu.boundingBox();
        assert.ok(menuBox.x >= 0 && menuBox.x + menuBox.width <= 768, 'the switcher stays in the viewport');
        await roleToggle.click();
        await roles.getByRole('listitem').getByText(originalRole, { exact: true }).waitFor();
        await menu.waitFor({ state: 'hidden' });
        await roleToggle.press('Escape');
        await focused(roleToggle);

        await roleToggle.press('Enter');
        await roles.getByRole('list').waitFor();
        await trigger.click();
        await menu.waitFor();
        await roles.getByRole('list').waitFor({ state: 'hidden' });
    } finally {
        await page.close();
    }
}

async function main() {
    const browser = await chromium.launch();
    try {
        await checkRolePlacement(browser);
        await checkHeaderLayout(browser);
        const desktop = await browser.newPage({ viewport: { width: 1280, height: 900 } });
        await desktop.goto(base + '/login');
        const card = desktop.locator('.fi-simple-main');
        const panel = desktop.locator('.fi-quick-login');
        const cardBox = await card.boundingBox();
        const panelBox = await panel.boundingBox();
        assert.ok(Math.abs(panelBox.width - cardBox.width / 2) <= 1, 'quick login occupies half the card');
        assert.ok(Math.abs(panelBox.height - cardBox.height) <= 1, 'both halves share the full card height');
        const passwordForm = desktop.locator('form#form');
        const loginAccounts = desktop.locator('.fi-quick-login-groups');
        const email = passwordForm.locator('input[type=email]');
        const expectFocus = name => loginAccounts.getByRole('button', { name }).and(loginAccounts.locator('button[name=selection]'))
            .and(desktop.locator(':focus')).waitFor({ timeout: 1500 });
        await email.and(desktop.locator(':focus')).waitFor({ timeout: 3000 });
        await email.and(desktop.locator('[aria-describedby~="fi-quick-login-shortcut"]')).waitFor({ timeout: 2000 });
        const cdp = await desktop.context().newCDPSession(desktop);
        const { nodes } = await cdp.send('Accessibility.getFullAXTree');
        assert.match(nodes.find(node => node.role.value === 'textbox' && node.name.value === 'Email address').description.value, /empty sign-in field/i);
        await cdp.detach();
        await desktop.keyboard.press('ArrowDown');
        await expectFocus(/Alex Rivera/);
        await desktop.keyboard.press('ArrowDown');
        await expectFocus(/Anna Chen/);
        await desktop.setViewportSize({ width: 768, height: 540 });
        await email.focus();
        await desktop.keyboard.press('ArrowUp');
        await expectFocus(/Zoe Novak/);
        await desktop.keyboard.press('ArrowDown');
        await expectFocus(/Alex Rivera/);
        const firstGroup = await loginAccounts.locator('h3').first().boundingBox();
        const firstAccount = await loginAccounts.locator('button').first().boundingBox();
        assert.ok(firstGroup.y >= (await loginAccounts.boundingBox()).y && firstGroup.y + firstGroup.height <= firstAccount.y);
        await desktop.setViewportSize({ width: 1280, height: 900 });
        await email.fill('someone@example.test');
        await desktop.keyboard.press('ArrowDown');
        assert.ok(await email.evaluate(el => el === document.activeElement));
        await email.fill('');
        const password = passwordForm.locator('input[type=password]');
        await password.press('ArrowUp');
        assert.ok(await password.evaluate(el => el === document.activeElement));
        await password.blur();
        await desktop.keyboard.press('ArrowDown');
        await expectFocus(/Alex Rivera/);
        const passwordBox = await passwordForm.boundingBox();
        const accountBox = await loginAccounts.boundingBox();
        assert.ok(accountBox.x >= passwordBox.x + passwordBox.width, 'desktop forms are side by side');
        // Earlier Filament 5 releases insert the hook directly into the schema.
        await desktop.locator('.fi-quick-login').evaluate(login => {
            if (login.parentElement.matches('.fi-sc-liberated')) login.parentElement.replaceWith(login);
        });
        const directBox = await loginAccounts.boundingBox();
        assert.ok(directBox.x >= passwordBox.x + passwordBox.width, 'direct hook stays beside the password form');
        await checkGroups(loginAccounts);
        await checkAccountAlignment(loginAccounts);
        const alexLogin = await exactAccount(loginAccounts, 'alex@example.test', 'Northwind');
        const annaLogin = await exactAccount(loginAccounts, 'anna@example.test', 'Northwind');
        const alexRoles = roleDetails(alexLogin);
        await compactRoles(alexRoles, 'Administrator', 1);
        await compactRoles(roleDetails(annaLogin), 'Administrator', 0);
        const loginCounter = alexRoles.getByRole('button', { name: 'Roles for Alex Rivera · alex@example.test · Northwind' });
        await alexLogin.focus();
        await desktop.keyboard.press('Tab');
        await focused(loginCounter);
        await loginCounter.press('Enter');
        assert.equal(await loginCounter.getAttribute('aria-expanded'), 'true');
        await alexRoles.getByText('Reviewer', { exact: true }).waitFor();
        assert.deepEqual(await alexRoles.getByRole('listitem').allTextContents(), ['Administrator', 'Reviewer']);
        assert.equal(new URL(desktop.url()).pathname, '/login');
        await loginCounter.press('Escape');
        await focused(loginCounter);
        await desktop.keyboard.press('Shift+Tab');
        await focused(alexLogin);
        await alexLogin.press('Enter');
        const alex = switchTrigger(desktop);
        await alex.waitFor();
        assert.equal(await alex.locator('strong').innerText(), 'Alex Rivera');
        await compactRoles(headerRoles(desktop), 'Administrator', 1);

        // Navigate through Filament SPA and verify the document was preserved.
        await desktop.evaluate(() => { window.workbenchSpa = true; });
        await desktop.getByRole('link', { name: 'Alex-only dashboard' }).click();
        await desktop.waitForURL('**/alex-only');
        assert.equal(await desktop.evaluate(() => window.workbenchSpa), true);

        const status = desktop.getByLabel('Status', { exact: true });
        await status.selectOption('closed');
        await desktop.waitForURL(/filters.*status.*closed/);
        const draft = desktop.getByLabel('Unsaved note');
        await draft.fill('belongs to Alex');

        await alex.focus();
        await desktop.keyboard.press('ArrowDown');
        const header = switchPanel(desktop);
        const alexRow = header.getByRole('button', { name: 'Alex Rivera', exact: true });
        const annaRow = header.getByRole('button', { name: 'Anna Chen', exact: true });
        await header.waitFor();
        await checkGroups(header, 'alex');
        await compactRoles(roleDetails(annaRow), 'Administrator', 0);
        await focused(annaRow);
        await desktop.keyboard.press('ArrowUp');
        await focused(await exactAccount(header, 'zoe@example.test', 'Fabrikam'));
        await desktop.keyboard.press('ArrowDown');
        await focused(annaRow);
        await desktop.keyboard.press('Escape');
        await header.waitFor({ state: 'hidden' });
        assert.equal(await alex.evaluate(el => el === document.activeElement), true);

        const restrictedUrl = desktop.url();
        await alex.focus();
        await desktop.keyboard.press('Enter');
        await header.and(desktop.locator(':focus')).waitFor();
        await desktop.keyboard.press('ArrowDown');
        await annaRow.and(desktop.locator(':focus')).waitFor();
        const [forbidden] = await Promise.all([
            desktop.waitForResponse(response => response.url() === restrictedUrl && response.request().isNavigationRequest()),
            desktop.waitForEvent('load'),
            desktop.keyboard.press('Enter'),
        ]);
        assert.equal(forbidden.status(), 403);
        assert.equal(desktop.url(), restrictedUrl);

        await desktop.goto(base + '/');
        const anna = switchTrigger(desktop);
        await anna.waitFor();
        await compactRoles(headerRoles(desktop), 'Administrator', 0);
        await Promise.all([
            desktop.waitForResponse(response => response.request().method() === 'POST' && response.url().includes('/livewire')),
            desktop.evaluate(() => window.Livewire.dispatch('refresh-topbar')),
        ]);
        await status.selectOption('open');
        await desktop.waitForURL(/filters.*status.*open/);
        await draft.fill('belongs to Anna');
        const filteredUrl = desktop.url();
        await anna.click();
        await Promise.all([
            desktop.waitForResponse(response => response.url() === filteredUrl && response.request().isNavigationRequest()),
            alexRow.click(),
        ]);
        await alex.waitFor();
        assert.equal(desktop.url(), filteredUrl);
        assert.equal(await status.inputValue(), 'open');
        assert.equal(await draft.inputValue(), '');
        assert.equal(await desktop.evaluate(() => window.workbenchSpa), undefined);

        const mobile = await browser.newPage({ viewport: { width: 320, height: 568 }, isMobile: true, hasTouch: true });
        await mobile.goto(base + '/login');
        const mobileAccounts = mobile.locator('.fi-quick-login-groups');
        assert.equal(await mobile.locator('form#form').isVisible(), true);
        assert.equal(await mobileAccounts.isVisible(), false);
        await mobile.locator('form#form input[type=email]').press('ArrowDown');
        assert.equal(await mobileAccounts.isVisible(), false);
        const methods = mobile.locator('.fi-quick-login-tabs');
        assert.ok((await methods.locator('label').first().boundingBox()).height >= 44);
        await mobile.keyboard.press('Shift+Tab');
        await mobile.getByRole('radio', { name: 'Password' }).and(mobile.locator(':focus')).waitFor({ timeout: 2000 });
        await mobile.keyboard.press('ArrowRight');
        await mobile.keyboard.press('Tab');
        await mobileAccounts.locator('button').first().and(mobile.locator(':focus')).waitFor({ timeout: 2000 });
        await mobile.keyboard.press('Shift+Tab');
        await mobile.keyboard.press('ArrowLeft');
        await mobile.keyboard.press('Tab');
        await mobile.locator('form#form input[type=email]:focus').waitFor({ timeout: 2000 });
        await mobile.keyboard.press('Shift+Tab');
        await mobile.keyboard.press('ArrowRight');
        await mobileAccounts.waitFor();
        assert.equal(await mobile.locator('form#form').isVisible(), false);
        await checkGroups(mobileAccounts);
        assert.ok(await mobile.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        const mobileFocus = mobile.locator(':focus');
        const mobileAlexRow = await exactAccount(mobileAccounts, 'alex@example.test', 'Northwind');
        await mobile.keyboard.press('ArrowDown');
        await mobileAlexRow.and(mobileFocus).waitFor({ timeout: 1500 });
        await mobile.keyboard.press('Shift+Tab');
        await mobile.keyboard.press('Tab');
        await mobileAlexRow.and(mobileFocus).waitFor();
        await mobile.keyboard.press('ArrowDown');
        await (await exactAccount(mobileAccounts, 'anna@example.test', 'Northwind')).and(mobileFocus).waitFor();
        await mobile.keyboard.press('ArrowUp');
        await mobileAlexRow.and(mobileFocus).waitFor();
        await mobile.keyboard.press('ArrowUp');
        await (await exactAccount(mobileAccounts, 'zoe@example.test', 'Fabrikam')).and(mobileFocus).waitFor();
        assert.ok(await mobile.evaluate(() => window.scrollY > 0), 'login scrolls to the final account');
        await mobile.keyboard.press('Enter');

        const zoe = switchTrigger(mobile);
        await zoe.waitFor();
        await checkMobileTrigger(zoe);
        await zoe.tap();
        const mobileMenu = switchPanel(mobile);
        await mobileMenu.waitFor();
        const menuBox = await mobileMenu.boundingBox();
        assert.ok(menuBox.x >= 0 && menuBox.x + menuBox.width <= 320, 'header menu fits the narrow viewport');
        assert.ok(menuBox.y >= 0 && menuBox.y + menuBox.height <= 568, 'header menu fits the short viewport: ' + JSON.stringify(menuBox));
        await checkGroups(mobileMenu, 'zoe');
        await (await exactAccount(mobileMenu, 'alex@example.test', 'Northwind')).tap();
        const mobileAlex = switchTrigger(mobile);
        await mobileAlex.waitFor();
        await checkMobileTrigger(mobileAlex);
        const search = mobile.getByRole('searchbox');
        await search.fill('Northwind');
        await mobile.locator('.fi-global-search').getByText('Northwind', { exact: true }).waitFor();
        const avatarBox = await mobile.locator('.fi-topbar .fi-user-menu-trigger').boundingBox();
        assert.ok(avatarBox.x + avatarBox.width <= (await mobileAlex.boundingBox()).x);
        assert.ok((await search.boundingBox()).width > 0);
        assert.ok(await mobile.evaluate(() => document.documentElement.scrollWidth <= innerWidth));

        await mobileAlex.tap();
        await mobileMenu.waitFor();
        const lastRow = await exactAccount(mobileMenu, 'zoe@example.test', 'Fabrikam');
        await lastRow.scrollIntoViewIfNeeded();
        assert.ok(await mobileMenu.evaluate(el => el.scrollTop > 0), 'the mobile menu scrolls to the final account');
        await lastRow.tap();
        await zoe.waitFor();
        await checkMobileTrigger(zoe);

        await checkNativeTenancy(browser);
        await checkPlainPanel(browser);
        await checkSparseLogin(browser);
        await checkIdentifierField(browser);
        console.log('Workbench switcher, native tenancy and identifier shortcuts passed on desktop and at 768px and 320px.');
    } finally {
        await browser.close();
    }
}

main().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
