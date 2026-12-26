const assert = require('node:assert/strict');
const { chromium } = require('playwright');

const base = process.env.WORKBENCH_URL ?? 'http://127.0.0.1:8000';

async function checkGroups(container, rowRole) {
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
        assert.equal(await group.getByRole(rowRole).and(container.page().locator('button[name=selection]')).count(), 3);
        assert.deepEqual(await group.locator('.fi-quick-login-identifier').allTextContents(),
            accounts.map(account => account + '@example.test'));
    }
    assert.equal(await container.locator('input:not([type=hidden])').count(), 0);
}

function account(container, identifier, company) {
    const group = container.locator('.fi-quick-login-group')
        .filter({ has: container.page().getByRole('heading', { name: company, exact: true }) });
    return group.locator('button[name=selection]').filter({
        has: container.page().locator('.fi-quick-login-identifier').and(container.page().getByText(identifier, { exact: true })),
    });
}

async function exactAccount(container, identifier, company) {
    const row = account(container, identifier, company);
    assert.equal(await row.count(), 1);
    return row;
}

const roleDetails = row => row.locator('..').locator('.fi-quick-login-role-details');
const headerRoles = page => page.locator('.fi-quick-login-switcher > .fi-quick-login-role-details');

async function compactRoles(details, first, count) {
    assert.equal(await details.locator('.fi-quick-login-roles').innerText(), first);
    assert.deepEqual(await details.locator('.fi-quick-login-role-count').allTextContents(), count ? ['+' + count] : []);
}

async function focused(locator) {
    await locator.evaluate(el => {
        if (el !== document.activeElement) throw new Error('Expected focus on ' + el.textContent.trim());
    });
}

async function checkMobileIdentity(trigger, name, organization) {
    for (const [selector, expected] of [
        ['strong', name],
        ['.fi-quick-login-current-organization', organization],
    ]) {
        const label = trigger.locator(selector);
        if (!expected) {
            assert.equal(await label.count(), 0);
            continue;
        }
        assert.ok(await label.isVisible(), selector + ' must be visible in the closed header');
        assert.equal(await label.innerText(), expected);
        assert.ok(await label.evaluate(el => el.scrollWidth <= el.clientWidth), selector + ' is clipped');
    }
    const box = await trigger.boundingBox();
    assert.ok(box.x >= 0 && box.x + box.width <= 320 && box.height <= 64);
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

        if (!isMobile) {
            await username.focus();
            await username.and(page.locator('[aria-describedby~="fi-quick-login-shortcut"]')).waitFor();
            await username.press('ArrowDown');
            await focused(northLogin);
            await page.keyboard.press('ArrowDown');
            await focused(southLogin);
        }

        const northRoles = roleDetails(northLogin);
        const southRoles = roleDetails(southLogin);
        await compactRoles(northRoles, 'Manager', 9);
        await compactRoles(southRoles, 'Dealer', 1);
        assert.equal((await northLogin.boundingBox()).height, (await southLogin.boundingBox()).height);
        assert.equal(await roleDetails(await exactAccount(login, 'anna', 'Northwind')).count(), 0);
        const counter = northRoles.getByRole('button', { name: 'Roles for Ivan Petrov · ' + north });
        if (isMobile) await counter.tap();
        else await counter.click();
        assert.equal(await counter.getAttribute('aria-expanded'), 'true');
        await northRoles.getByRole('list').waitFor();
        assert.deepEqual(await northRoles.getByRole('listitem').allTextContents(),
            ['Manager', 'Reviewer', 'Coordinator', 'Analyst', 'Dispatcher', 'Supervisor', 'Operator', 'Auditor', 'Editor', 'Observer']);
        assert.equal(new URL(page.url()).pathname, '/native/login');
        await counter.press('Escape');
        assert.equal(await counter.getAttribute('aria-expanded'), 'false');
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));

        const alexLogin = await exactAccount(login, 'alex', 'Northwind');
        const singleRole = roleDetails(alexLogin);
        const longLabel = 'An exceptionally long single role for accessibility testing';
        await compactRoles(singleRole, longLabel, 0);
        const singleToggle = singleRole.getByRole('button', { name: 'Roles for Alex Rivera · Northwind' });
        await singleToggle.locator('.fi-quick-login-roles').evaluate(el => {
            if (el.scrollWidth <= el.clientWidth) throw new Error('Expected the single label to be clipped');
        });
        if (isMobile) await singleToggle.tap();
        else await singleToggle.press('Enter');
        await singleRole.getByRole('listitem').waitFor();
        assert.equal(await singleRole.getByRole('listitem').innerText(), longLabel);
        assert.equal(new URL(page.url()).pathname, '/native/login');
        await singleToggle.press('Escape');
        await focused(singleToggle);

        await southLogin.click();
        await page.waitForURL('**/native/south-hub');
        const trigger = page.getByRole('button', { name: 'Switch account: Ivan Petrov' });
        await trigger.waitFor();
        assert.equal((await trigger.locator('.fi-quick-login-current-organization').textContent()).replace(/\s+/g, ' ').trim(), south);
        const suffix = trigger.locator('.fi-quick-login-organization-suffix');
        assert.ok(await suffix.evaluate(el => el.scrollWidth <= el.clientWidth));
        assert.match(await trigger.getAttribute('aria-describedby'), /\bfi-quick-login-current-organization\b/);
        assert.equal(await trigger.locator('.fi-quick-login-identifier').innerText(), 'ivan');
        const currentRoles = headerRoles(page);
        await compactRoles(currentRoles, 'Dealer', 1);
        await trigger.focus();
        await page.keyboard.press('Tab');
        const currentCounter = currentRoles.getByRole('button', { name: 'Roles for Ivan Petrov · ' + south });
        await focused(currentCounter);
        await currentCounter.press('Enter');
        await currentRoles.getByText('An exceptionally long role label used to check wrapping on small screens').waitFor();
        await currentCounter.press('Escape');
        await focused(currentCounter);

        const menu = page.locator('.fi-quick-login-switcher').getByRole('menu');
        await trigger.press('ArrowDown');
        await menu.waitFor();
        const northMenu = await exactAccount(menu, 'ivan', north);
        const southMenu = await exactAccount(menu, 'ivan', south);
        await focused(northMenu);
        assert.equal(await menu.locator('[aria-current=true]').count(), 1);
        assert.equal(await southMenu.getAttribute('aria-current'), 'true');
        await page.keyboard.press('ArrowDown');
        await focused(southMenu);
        await page.keyboard.press('ArrowRight');
        const menuCounter = roleDetails(southMenu).getByRole('button', { name: 'Roles for Ivan Petrov · ' + south });
        await focused(menuCounter);
        await page.keyboard.press('ArrowLeft');
        await focused(southMenu);
        await page.keyboard.press('ArrowRight');
        await page.keyboard.press('Enter');
        assert.equal(await menuCounter.getAttribute('aria-expanded'), 'true');
        assert.equal(await menu.isVisible(), true);
        await page.keyboard.press('Escape');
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
        await compactRoles(headerRoles(page), 'Manager', 9);
        assert.equal(new URL(page.url()).search, '');
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        await trigger.click();
        await menu.waitFor();
        const alexMenu = await exactAccount(menu, 'alex', 'Northwind');
        await alexMenu.focus();
        await page.keyboard.press('ArrowRight');
        const alexMenuToggle = roleDetails(alexMenu).getByRole('button', { name: 'Roles for Alex Rivera · Northwind' });
        await focused(alexMenuToggle);
        await alexMenuToggle.press('Enter');
        await roleDetails(alexMenu).getByRole('listitem').waitFor();
        await alexMenuToggle.press('Escape');
        await alexMenu.click();
        await page.waitForURL('**/native/northwind');
        const alexTrigger = page.getByRole('button', { name: 'Switch account: Alex Rivera' });
        await alexTrigger.focus();
        await page.keyboard.press('Tab');
        const alexHeaderToggle = headerRoles(page).getByRole('button', { name: 'Roles for Alex Rivera · Northwind' });
        await focused(alexHeaderToggle);
        await alexHeaderToggle.press('Enter');
        assert.equal(await headerRoles(page).getByRole('listitem').innerText(), longLabel);
        assert.equal(await menu.isVisible(), false);
        if (!isMobile) {
            await page.evaluate(() => { window.workbenchSpa = true; });
            await page.getByRole('link', { name: 'Alex-only dashboard' }).click();
            await page.waitForURL('**/native/northwind/alex-only');
            assert.equal(await page.evaluate(() => window.workbenchSpa), true);
            await alexTrigger.click();
            await menu.waitFor();
            await (await exactAccount(menu, 'ivan', south)).click();
            await page.waitForURL('**/native/south-hub');
        }
        await page.close();
    }
}

async function main() {
    const browser = await chromium.launch();
    try {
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
        assert.equal(await loginAccounts.locator('.fi-quick-login-avatar').first().innerText(), 'AR');
        await checkGroups(loginAccounts, 'button');
        const alexLogin = await exactAccount(loginAccounts, 'alex@example.test', 'Northwind');
        const annaLogin = await exactAccount(loginAccounts, 'anna@example.test', 'Northwind');
        const alexRoles = roleDetails(alexLogin);
        await compactRoles(alexRoles, 'Administrator', 1);
        await compactRoles(roleDetails(annaLogin), 'Administrator', 0);
        const loginCounter = alexRoles.getByRole('button', { name: 'Roles for Alex Rivera · Northwind' });
        await alexLogin.focus();
        await desktop.keyboard.press('Tab');
        await focused(loginCounter);
        await loginCounter.press('Enter');
        assert.equal(await loginCounter.getAttribute('aria-expanded'), 'true');
        await alexRoles.getByRole('list').waitFor();
        assert.deepEqual(await alexRoles.getByRole('listitem').allTextContents(), ['Administrator', 'Reviewer']);
        assert.equal(new URL(desktop.url()).pathname, '/login');
        await loginCounter.press('Escape');
        await focused(loginCounter);
        await desktop.keyboard.press('Shift+Tab');
        await focused(alexLogin);
        await alexLogin.press('Enter');
        const alex = desktop.getByRole('button', { name: 'Switch account: Alex Rivera' });
        await alex.waitFor();
        assert.equal(await alex.locator('.fi-quick-login-current-organization').innerText(), 'Northwind');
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
        const header = desktop.getByRole('menu');
        const alexRow = header.getByRole('menuitem', { name: /Alex Rivera/ });
        const annaRow = header.getByRole('menuitem', { name: /Anna Chen/ });
        await header.waitFor();
        await checkGroups(header, 'menuitem');
        await compactRoles(roleDetails(annaRow), 'Administrator', 0);
        await desktop.waitForFunction(() => document.activeElement?.textContent.includes('Alex Rivera'));
        await desktop.keyboard.press('ArrowDown');
        assert.equal(await annaRow.evaluate(el => el === document.activeElement), true);
        await desktop.keyboard.press('ArrowUp');
        assert.equal(await alexRow.evaluate(el => el === document.activeElement), true);
        await desktop.keyboard.press('Escape');
        await header.waitFor({ state: 'hidden' });
        assert.equal(await alex.evaluate(el => el === document.activeElement), true);

        const restrictedUrl = desktop.url();
        await alex.focus();
        await desktop.keyboard.press('Enter');
        await header.waitFor();
        await desktop.keyboard.press('ArrowDown');
        const [forbidden] = await Promise.all([
            desktop.waitForResponse(response => response.url() === restrictedUrl && response.request().isNavigationRequest()),
            desktop.waitForEvent('load'),
            desktop.keyboard.press('Enter'),
        ]);
        assert.equal(forbidden.status(), 403);
        assert.equal(desktop.url(), restrictedUrl);

        await desktop.goto(base + '/');
        const anna = desktop.getByRole('button', { name: 'Switch account: Anna Chen' });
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
        await checkGroups(mobileAccounts, 'button');
        assert.ok(await mobileAccounts.locator('.fi-quick-login-end').first().isVisible());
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

        const zoe = mobile.getByRole('button', { name: 'Switch account: Zoe Novak' });
        await zoe.waitFor();
        await checkMobileIdentity(zoe, 'Zoe Novak', 'Fabrikam');
        await zoe.click();
        const mobileMenu = mobile.getByRole('menu');
        await mobileMenu.waitFor();
        const menuBox = await mobileMenu.boundingBox();
        assert.ok(menuBox.x >= 0 && menuBox.x + menuBox.width <= 320, 'header menu fits the narrow viewport');
        assert.ok(menuBox.y >= 0 && menuBox.y + menuBox.height <= 568, 'header menu fits the short viewport: ' + JSON.stringify(menuBox));
        await checkGroups(mobileMenu, 'menuitem');
        await mobileMenu.getByRole('menuitem', { name: /Alex Rivera/ }).click();
        const mobileAlex = mobile.getByRole('button', { name: 'Switch account: Alex Rivera' });
        await mobileAlex.waitFor();
        await checkMobileIdentity(mobileAlex, 'Alex Rivera', 'Northwind');
        await compactRoles(headerRoles(mobile), 'Administrator', 1);
        // Workbench has no searchable resources. Reserve space like Filament's global search.
        await mobile.locator('.fi-topbar-end').evaluate(bar => {
            const field = document.createElement('input');
            field.className = 'fi-global-search';
            field.type = 'search';
            field.style.cssText = 'width: 18rem; min-width: 0; flex: 0 1 auto';
            bar.prepend(field);
        });
        await checkMobileIdentity(mobileAlex, 'Alex Rivera', 'Northwind');
        await compactRoles(headerRoles(mobile), 'Administrator', 1);
        const avatarBox = await mobile.locator('.fi-topbar .fi-user-menu-trigger').boundingBox();
        assert.ok(avatarBox.x + avatarBox.width <= (await mobileAlex.boundingBox()).x);
        assert.ok((await mobile.locator('.fi-topbar input[type=search]').boundingBox()).width > 0);


        await mobileAlex.click();
        await mobileMenu.waitFor();
        const lastRow = mobileMenu.getByRole('menuitem', { name: /Zoe Novak/ });
        await lastRow.scrollIntoViewIfNeeded();
        assert.ok(await mobileMenu.evaluate(el => el.scrollTop > 0), 'the mobile menu scrolls to the final account');
        await lastRow.tap();
        await zoe.waitFor();
        await checkMobileIdentity(zoe, 'Zoe Novak', 'Fabrikam');

        await checkNativeTenancy(browser);
        await checkIdentifierField(browser);
        console.log('Workbench switcher, native tenancy and identifier shortcuts passed on desktop and at 320px.');
    } finally {
        await browser.close();
    }
}

main().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
