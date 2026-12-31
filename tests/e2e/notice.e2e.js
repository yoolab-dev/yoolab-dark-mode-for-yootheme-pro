// The hint to generate again, end to end, after fixtures oldgenerated: a scheme generated from the main style and stored
// the way 0.12.0 stored it (no generation), nothing dismissed, and two more users. One part per run, each on that state:
//   dismiss - the hint stands on the admin page and in the customizer panel, in the same words; nobody without the right
//             and nothing without the CMS's token stores the dismissal; dismissed once by an administrator, it is gone
//             for the next administrator and in the panel
//   again   - "Generate again" on the admin page ends it, and it stays away after a reload
//   panel   - "Generate again" in the customizer panel ends it at once, and it stays away when the panel opens again
// Placeholders filled by run.sh: CMS (wordpress|joomla), BASE_URL, THEME_ID, EXTENSION_ID, TOGGLE_URL, PART.
async main => {
  const cms = 'CMS';
  const base = 'BASE_URL';
  const part = 'PART';
  const wording = 'A generated scheme now keeps see-through text, such as meta and muted text, as readable as in your main style. Click "Generate again" to update yours; its colours will change a little.';
  const results = [];
  const check = (name, pass, detail = '') => results.push({ name, pass: !!pass, detail: pass ? '' : String(detail) });
  const browser = main.context().browser();
  const wp = cms === 'wordpress';

  const adminPage = wp
    ? `${base}/wp-admin/themes.php?page=yoolab-darkmode`
    : `${base}/administrator/index.php?option=com_plugins&task=plugin.edit&extension_id=EXTENSION_ID`;
  const customizer = wp
    ? `${base}/wp-admin/admin-ajax.php?action=yootheme&yootheme=customizer&site=${encodeURIComponent(base + 'TOGGLE_URL')}`
    : `${base}/administrator/index.php?option=com_ajax&p=customizer&templateStyle=THEME_ID&format=html&site=${encodeURIComponent(base + 'TOGGLE_URL')}`;
  // Where the admin page speaks about the scheme: the page itself on WordPress, the row of the style on Joomla.
  const scope = page => (wp ? page.locator('.wrap') : page.locator('[data-darkmode-styles] tr[data-style="THEME_ID"]'));
  const hint = page => page.locator('[data-darkmode-hint]');
  const said = async page => ((await hint(page).count()) ? (await hint(page).first().textContent()).trim() : '');
  const generate = page => (wp ? page.locator('[data-darkmode-generate]') : page.locator('button[value="generate:THEME_ID"]'));
  const label = loc => loc.evaluate(el => (el.tagName === 'INPUT' ? el.value : el.textContent));

  // WordPress focuses the user field 200 ms after the page was read, and text typed then lands in the wrong field:
  // fill until both fields hold their text.
  async function signIn(page, user) {
    const [url, name, pass, submit] = wp
      ? [`${base}/wp-login.php`, '#user_login', '#user_pass', '#wp-submit']
      : [`${base}/administrator/index.php`, '#mod-login-username', '#mod-login-password', '#btn-login-submit'];
    await page.goto(wp && user === 'admin' ? `${base}/wp-admin/` : url);
    if (!(await page.locator(name).count())) return; // signed in by an earlier suite
    for (let i = 0; i < 30; i++) {
      await page.fill(name, user);
      await page.fill(pass, 'yootheme-local-123');
      if ((await page.inputValue(name)) === user && (await page.inputValue(pass)) === 'yootheme-local-123') break;
      await page.waitForTimeout(100);
    }
    await page.click(submit);
    await page.locator(name).waitFor({ state: 'detached', timeout: 30000 });
  }

  // The admin page, read. Joomla locks the plugin for whoever has its form open, so every look ends with "Close".
  async function look(page, read) {
    await page.goto(adminPage);
    await scope(page).waitFor({ timeout: 30000 });
    try {
      return await read(page);
    } finally {
      await leave(page);
    }
  }
  async function leave(page) {
    if (!wp && (await page.locator('.button-cancel').count())) {
      await Promise.all([page.waitForNavigation(), page.locator('.button-cancel').first().click()]);
    }
  }

  // Somebody else, in a browser of their own: signs in, does what is asked, signs nobody else out.
  async function as(user, work) {
    const context = await browser.newContext();
    try {
      const page = await context.newPage();
      await signIn(page, user);
      return await work(page);
    } finally {
      await context.close();
    }
  }

  // The customizer's panel Settings > Dark Mode, in a tab of its own: closing it skips the "leave page?" prompt.
  async function panel(work) {
    const page = await main.context().newPage();
    try {
      await page.setViewportSize({ width: 1400, height: 900 });
      await page.goto(customizer);
      await page.getByText('Settings', { exact: true }).first().click({ timeout: 60000 });
      await page.getByText('Dark Mode', { exact: true }).last().click({ timeout: 15000 });
      await page.locator('[data-darkmode-generate]').waitFor({ timeout: 15000 });
      return await work(page);
    } finally {
      await page.close({ runBeforeUnload: false });
    }
  }
  const sent = page => page.evaluate(() => window.darkmodeCustomizer?.state ?? null);

  const page = await main.context().newPage();
  try {
    await signIn(page, 'admin');

    const before = await look(page, async p => ({ hint: await said(p), row: await scope(p).innerText(), button: await label(generate(p)), dismiss: await p.locator('[data-darkmode-dismiss]').count() }));
    check('admin: a scheme generated by an older version carries the hint, in these words', before.hint === wording, before.hint || before.row.slice(0, 300));
    check('admin: the button the hint names is there, and one to dismiss it', before.button.includes('Generate again') && before.dismiss === 1, `${before.button} | dismiss buttons: ${before.dismiss}`);

    if (part === 'dismiss') {
      const inPanel = await panel(async p => ({ hint: await said(p), state: await sent(p) }));
      check('customizer: the panel carries the hint, in the same words', inPanel.hint === wording && inPanel.state?.generateAgain === true, JSON.stringify(inPanel).slice(0, 400));

      // Somebody who may not change the plugin's settings: an editor on WordPress, on Joomla a user of the group
      // Administrator, who can open the plugin's form and so sends Joomla's own token with the click.
      const refused = await as('darkmode-e2e-editor', async p => {
        if (wp) {
          const res = await p.request.post(`${base}/wp-admin/admin-post.php`, { form: { action: 'yoolab_darkmode_dismiss' } });
          return { status: res.status(), body: (await res.text()).replace(/<[^>]+>/g, ' ').trim().slice(-200) };
        }
        await p.goto(adminPage);
        await scope(p).waitFor({ timeout: 30000 });
        const [res] = await Promise.all([p.waitForNavigation(), p.locator('[data-darkmode-dismiss]').click()]);
        const answer = { status: res?.status(), body: (await p.locator('body').innerText()).slice(0, 200) };
        await p.goto(adminPage);
        await scope(p).waitFor({ timeout: 30000 });
        await leave(p);
        return answer;
      });
      check('a user without the right is refused, by name of the right, not of the token', refused.status === 403 && /not allowed/i.test(refused.body) && !/token|expired/i.test(refused.body), JSON.stringify(refused));

      const forged = wp
        ? await page.request.post(`${base}/wp-admin/admin-post.php`, { form: { action: 'yoolab_darkmode_dismiss' } })
        : await page.request.post(`${base}/administrator/index.php?option=com_ajax&plugin=darkmode&group=system&format=raw`, { form: { darkmode_action: 'dismiss:THEME_ID' } });
      const forgedBody = await forged.text();
      check('an administrator without the token of the CMS is refused', forged.status() === 403 && /expired|security token/i.test(forgedBody), `status ${forged.status()} ${forgedBody.replace(/<[^>]+>/g, ' ').trim().slice(-200)}`);

      const kept = await look(page, said);
      check('admin: the hint is still there after both', kept === wording, kept || 'no hint');
      const other = await as('darkmode-e2e-admin', p => look(p, said));
      check('admin: another administrator sees the hint too', other === wording, other || 'no hint');

      // Dismissed, by the button, with the token of the form.
      await page.goto(adminPage);
      await scope(page).waitFor({ timeout: 30000 });
      await Promise.all([page.waitForNavigation(), page.locator('[data-darkmode-dismiss]').click()]);
      await scope(page).waitFor({ timeout: 30000 });
      const after = { hint: await said(page), row: await scope(page).innerText(), button: await label(generate(page)) };
      check('admin: dismissed, the hint is gone and the scheme is as it was', after.hint === '' && /generated/i.test(after.row) && after.button.includes('Generate again'), JSON.stringify(after).slice(0, 400));
      await page.reload();
      await scope(page).waitFor({ timeout: 30000 });
      check('admin: it stays away after a reload', (await said(page)) === '' && /generated/i.test(await scope(page).innerText()), await said(page));
      await leave(page);

      const forOther = await as('darkmode-e2e-admin', p => look(p, async q => ({ hint: await said(q), row: await scope(q).innerText() })));
      check('admin: it is gone for another administrator too', forOther.hint === '' && /generated/i.test(forOther.row), JSON.stringify(forOther).slice(0, 400));
      const panelAfter = await panel(async p => ({ hint: await said(p), state: await sent(p) }));
      check('customizer: it is gone in the panel too', panelAfter.hint === '' && panelAfter.state?.generated === true && panelAfter.state?.generateAgain === false, JSON.stringify(panelAfter).slice(0, 400));
    }

    if (part === 'again') {
      await page.goto(adminPage);
      await scope(page).waitFor({ timeout: 30000 });
      await Promise.all([page.waitForNavigation(), generate(page).click()]);
      await scope(page).waitFor({ timeout: 30000 });
      const notice = await page.locator(wp ? '.wrap' : '#system-message-container').innerText();
      check('admin: "Generate again" generates', /generated from (your main style|")/i.test(notice), notice.slice(0, 300));
      check('admin: with it the hint is gone', (await said(page)) === '' && (await label(generate(page))).includes('Generate again'), await said(page));
      await page.reload();
      await scope(page).waitFor({ timeout: 30000 });
      check('admin: it stays away after a reload', (await said(page)) === '' && /generated/i.test(await scope(page).innerText()), await said(page));
      await leave(page);

      const other = await as('darkmode-e2e-admin', p => look(p, async q => ({ hint: await said(q), dismiss: await q.locator('[data-darkmode-dismiss]').count() })));
      check('admin: another administrator sees none, and nothing to dismiss', other.hint === '' && other.dismiss === 0, JSON.stringify(other));
      const inPanel = await panel(async p => ({ hint: await said(p), state: await sent(p) }));
      check('customizer: the panel has none either', inPanel.hint === '' && inPanel.state?.generated === true && inPanel.state?.generateAgain === false, JSON.stringify(inPanel).slice(0, 400));
    }

    if (part === 'panel') {
      const clicked = await panel(async p => {
        const first = await said(p);
        await p.locator('[data-darkmode-generate]').click();
        await p.waitForSelector('[data-darkmode-done], [data-darkmode-error]', { timeout: 60000 });
        return { first, then: await said(p), text: await p.locator('[data-darkmode-generate]').locator('xpath=..').innerText() };
      });
      check('customizer: the panel carries the hint', clicked.first === wording, clicked.first || 'no hint');
      check('customizer: "Generate again" generates, and the hint is gone at once', clicked.then === '' && clicked.text.includes('Generated from your saved main style'), JSON.stringify(clicked).slice(0, 500));
      const again = await panel(async p => ({ hint: await said(p), state: await sent(p) }));
      check('customizer: it stays away when the panel opens again', again.hint === '' && again.state?.generated === true && again.state?.generateAgain === false, JSON.stringify(again).slice(0, 400));
      const onAdmin = await look(page, async p => ({ hint: await said(p), row: await scope(p).innerText() }));
      check('admin: the page has none either', onAdmin.hint === '' && /generated/i.test(onAdmin.row), JSON.stringify(onAdmin).slice(0, 400));
    }
  } catch (e) {
    check('scenario completed', false, e.message);
  } finally {
    if (!page.isClosed()) await page.close({ runBeforeUnload: false });
  }

  return JSON.stringify(results);
}
