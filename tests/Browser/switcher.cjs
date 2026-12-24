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
        assert.equal(await group.getByRole(rowRole).count(), 3);
        assert.deepEqual(await group.locator('.fi-quick-login-email').allTextContents(),
            accounts.map(account => account + '@example.test'));
    }
    assert.equal(await container.locator('input:not([type=hidden])').count(), 0);
}

async function checkMobileIdentity(trigger, name, organization, roles) {
    for (const [selector, expected] of [
        ['strong', name],
        ['.fi-quick-login-current-organization', organization],
        ['.fi-quick-login-roles', roles],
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
        const expectFocus = name => loginAccounts.getByRole('button', { name })
            .and(desktop.locator(':focus')).waitFor({ timeout: 1500 });
        await email.and(desktop.locator(':focus')).waitFor({ timeout: 3000 });
        await email.and(desktop.locator('[aria-describedby~="fi-quick-login-shortcut"]')).waitFor({ timeout: 2000 });
        const cdp = await desktop.context().newCDPSession(desktop);
        const { nodes } = await cdp.send('Accessibility.getFullAXTree');
        assert.match(nodes.find(node => node.role.value === 'textbox' && node.name.value === 'Email address').description.value, /empty email field/i);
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
        assert.equal(await loginAccounts.getByRole('button', { name: /Alex Rivera/ })
            .locator('.fi-quick-login-roles').innerText(), 'Administrator, Reviewer');
        assert.equal(await loginAccounts.getByRole('button', { name: /Anna Chen/ })
            .locator('.fi-quick-login-roles').innerText(), 'Administrator');
        await loginAccounts.getByRole('button', { name: /Alex Rivera/ }).click();
        const alex = desktop.getByRole('button', { name: 'Switch account: Alex Rivera' });
        await alex.waitFor();
        assert.equal(await alex.locator('.fi-quick-login-current-organization').innerText(), 'Northwind');
        assert.equal(await alex.locator('.fi-quick-login-roles').innerText(), 'Administrator, Reviewer');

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
        assert.equal(await annaRow.locator('.fi-quick-login-roles').innerText(), 'Administrator');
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
        assert.equal(await anna.locator('.fi-quick-login-roles').innerText(), 'Administrator');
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
        const focused = mobile.locator(':focus');
        const mobileAlexRow = mobileAccounts.getByRole('button', { name: /Alex Rivera/ });
        await mobile.keyboard.press('ArrowDown');
        await mobileAlexRow.and(focused).waitFor({ timeout: 1500 });
        await mobile.keyboard.press('Shift+Tab');
        await mobile.keyboard.press('Tab');
        await mobileAlexRow.and(focused).waitFor();
        await mobile.keyboard.press('ArrowDown');
        await mobileAccounts.getByRole('button', { name: /Anna Chen/ }).and(focused).waitFor();
        await mobile.keyboard.press('ArrowUp');
        await mobileAlexRow.and(focused).waitFor();
        await mobile.keyboard.press('ArrowUp');
        await mobileAccounts.getByRole('button', { name: /Zoe Novak/ }).and(focused).waitFor();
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
        assert.ok(menuBox.y >= 0 && menuBox.y + menuBox.height <= 568, 'header menu fits the short viewport');
        await checkGroups(mobileMenu, 'menuitem');
        await mobileMenu.getByRole('menuitem', { name: /Alex Rivera/ }).click();
        const mobileAlex = mobile.getByRole('button', { name: 'Switch account: Alex Rivera' });
        await mobileAlex.waitFor();
        await checkMobileIdentity(mobileAlex, 'Alex Rivera', 'Northwind', 'Administrator, Reviewer');
        // Workbench has no searchable resources. Reserve space like Filament's global search.
        await mobile.locator('.fi-topbar-end').evaluate(bar => {
            const field = document.createElement('input');
            field.className = 'fi-global-search';
            field.type = 'search';
            field.style.cssText = 'width: 18rem; min-width: 0; flex: 0 1 auto';
            bar.prepend(field);
        });
        await checkMobileIdentity(mobileAlex, 'Alex Rivera', 'Northwind', 'Administrator, Reviewer');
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

        console.log('Workbench switcher passed on desktop and at 320px.');
    } finally {
        await browser.close();
    }
}

main().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
