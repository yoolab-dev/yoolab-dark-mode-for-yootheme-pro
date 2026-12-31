// What a visitor reaches with the keyboard and with assistive technology, on a page with the plugin's three switches (in
// the header, as an icon, as three buttons) and ordinary content in the theme's four section styles (fixture mode a11y).
// run.sh runs this on that page with the plugin off (MODE without: the measure; what is wrong there is the theme's or the
// content's, and is only told), then with the plugin on:
//   MODE second    - the dark style is one the site owner designed (customizer.e2e.js captured it). Looked at in the light
//                    and in the dark style. What axe says about the colours of that dark style is told, not counted.
//   MODE generated - the dark style is the plugin's work (generate.e2e.js made it), so its colours count too. The light
//                    style is the one of MODE second, and is not looked at again.
// The plugin may add its switches, and nothing else: no finding for axe, no other stop for the Tab key, no lost focus ring.
// run.sh fills the page's address, MODE, WANTED (the browser), AXE_PATH and what the run without the plugin saw.
async main => {
  const url = 'BASE_URL' + 'TOGGLE_URL';
  const mode = 'MODE', before = BEFORE_JSON;
  const ours = '[data-darkmode-toggle]'; // a switch of the plugin
  // Known defects, each with its reason: [rule of axe, selector of the elements, why]. They are told in every run and not
  // counted. Take a line out when the plugin has dealt with it.
  const inverse = ['.uk-section-primary', '.uk-section-secondary', '.uk-card-primary', '.uk-card-secondary'];
  const known = [
    ['color-contrast', inverse.flatMap(on => [`${on} .uk-text-meta`, `${on} .uk-text-muted`]).join(', '),
      'the generated style brings a see-through text colour closer to a surface that is dark in the main style (white at 40 % becomes dark at 40 %): ColorRemap maps each colour alone, without what is behind it'],
  ];
  // What axe says about colours. In a dark style of the owner's design that is the owner's to judge.
  const colours = ['color-contrast', 'link-in-text-block'];
  const sizes = { desktop: { width: 1280, height: 800 }, mobile: { width: 390, height: 800 } };
  const schemes = { without: ['light'], second: ['light', 'dark'], generated: ['dark'] }[mode];
  const results = [], notes = [], seen = {};
  const check = (name, pass, detail = '') => results.push({ name, pass: !!pass, detail: pass ? '' : typeof detail === 'string' ? detail : JSON.stringify(detail) });
  const browser = main.context().browser();
  // A runner that quietly falls back to Chrome would record a test that never ran.
  const agent = await main.evaluate(() => navigator.userAgent);
  check('a11y: runs in WANTED', (/Firefox\//.test(agent) ? 'firefox' : /Chrome\//.test(agent) ? 'chrome' : 'webkit') === 'WANTED', agent);
  const until = (page, timeout, test, value) => page.waitForFunction(test, value, { timeout, polling: 20 }).then(() => true, () => false);

  // A new visitor's page, with axe-core in it (not as a script element: a Content-Security-Policy does not stop this).
  // Reduced motion: the switch applies at once; header.e2e.js looks at the cross-fade.
  async function open(viewport, colorScheme) {
    const context = await browser.newContext({ viewport, colorScheme, reducedMotion: 'reduce' });
    await context.addInitScript({ path: 'AXE_PATH' });
    // What the page is when the parser reaches <body>: nothing was painted before that.
    await context.addInitScript(() => {
      new MutationObserver((_, observer) => {
        if (!document.body) return;
        observer.disconnect();
        const media = id => (l => l && (l.sheet?.media.mediaText || l.media))(document.getElementById(id));
        window.e2eAtBody = { scheme: document.documentElement.getAttribute('data-color-scheme'), base: media('darkmode-base'), alt: media('darkmode-alt') };
      }).observe(document, { childList: true, subtree: true });
    });
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', e => errors.push(e.message));
    await page.goto(url, { waitUntil: 'load' });
    return { context, page, errors };
  }

  // UIkit sets its elements up over some frames: finished is the page that has not changed for a tenth of a second.
  async function finished(page) {
    await until(page, 8000, () => document.readyState === 'complete' && window.UIkit && window.UIkit._initialized !== false);
    await page.evaluate(() => new Promise(done => {
      const finish = () => { observer.disconnect(); done(); };
      const observer = new MutationObserver(() => { clearTimeout(quiet); quiet = setTimeout(finish, 100); });
      let quiet = setTimeout(finish, 100);
      observer.observe(document.documentElement, { subtree: true, childList: true, attributes: true });
      setTimeout(finish, 3000);
    }));
  }

  // The element that has the focus: its number on this page, what it is for assistive technology, how the focus shows on it.
  const focused = page => page.evaluate(ours => {
    const el = document.activeElement;
    if (!el || el === document.body || el === document.documentElement) return null;
    const stops = window.e2eStops ??= [];
    const n = stops.includes(el) ? stops.indexOf(el) : stops.push(el) - 1;
    const style = getComputedStyle(el), box = el.getBoundingClientRect();
    const name = (el.getAttribute('aria-label') || el.textContent || el.getAttribute('title') || '').trim().replace(/\s+/g, ' ').slice(0, 40);
    return {
      n, ours: !!el.closest(ours), tag: el.localName, name, href: el.getAttribute('href') ?? '',
      role: el.getAttribute('role') ?? el.localName, checked: el.getAttribute('aria-checked') ?? '',
      group: (g => g ? `${g.getAttribute('role')} "${g.getAttribute('aria-label')}"` : '')(el.parentElement?.closest('[role="radiogroup"]')),
      ring: [style.outlineStyle, style.outlineWidth, style.outlineColor, style.outlineOffset, style.boxShadow].join(' '),
      shown: box.width > 0 && box.height > 0 && el.checkVisibility({ opacityProperty: true, visibilityProperty: true }) && style.outlineStyle !== 'none' && parseFloat(style.outlineWidth) > 0,
    };
  }, ours);
  const what = s => `${s.tag} "${s.name}"${s.href && ` ${s.href}`}`;

  // Tab, on a page that was just loaded, until the focus leaves the page or is back at the first element. Once per page:
  // a second walk does not start at the top again in every browser.
  async function walk(page) {
    const stops = [];
    let end = 'no end after 100 elements';
    while (stops.length < 100) {
      await page.keyboard.press('Tab');
      await until(page, 500, n => (window.e2eStops ?? [])[n] !== document.activeElement, stops.at(-1)?.n ?? -1); // Firefox moves the focus a moment after the key
      const stop = await focused(page);
      if (!stop || stop.n === stops[0]?.n) { end = ''; break; }
      if (stops.some(s => s.n === stop.n)) { end = `after ${what(stops.at(-1))} the focus is on ${what(stop)} again`; break; }
      stops.push(stop);
    }
    return { stops, end };
  }

  // axe-core, every rule it runs by default and the size of what a finger must hit (WCAG 2.2, 2.5.8). A finding is named by
  // its rule and by the place of its element: tag names from the body down, each with its number among the siblings of that
  // tag. The plugin's switches are not counted as siblings: the place is the same with the plugin off. (A header that is
  // there for the switch alone is a <header>: it moves no other element's place.)
  const audit = page => page.evaluate(async ([ours, known]) => {
    const place = el => {
      const steps = [];
      for (let node = el; node.parentElement && node !== document.body; node = node.parentElement) {
        steps.unshift(`${node.localName}:${[...node.parentElement.children].filter(c => c.localName === node.localName && (c === node || !c.matches(ours))).indexOf(node) + 1}`);
      }
      return steps.join(' ');
    };
    const found = await window.axe.run(document, { resultTypes: ['violations'], elementRef: true, rules: { 'target-size': { enabled: true } } });
    return {
      rules: found.passes.length + found.violations.length,
      violations: found.violations.flatMap(v => v.nodes.map(node => ({
        rule: v.id, impact: v.impact, help: v.help, at: node.element ? place(node.element) : node.target.join(' '), html: node.html.replace(/\s+/g, ' ').slice(0, 120),
        ours: !!node.element?.closest(ours),
        known: known.find(([rule, selector]) => rule === v.id && node.element?.matches(selector))?.[2] ?? '',
        // What axe measured, for a finding about colours: the text, what is behind it, their ratio.
        ...(d => ({ ratio: d?.contrastRatio ?? null, colours: d?.fgColor ? `${d.fgColor} on ${d.bgColor}, ${d.contrastRatio}:1, wanted ${d.expectedContrastRatio}` : d?.contrastRatio ? `${d.contrastRatio}:1` : '' }))(node.any.find(c => c.data?.contrastRatio)?.data),
      }))),
    };
  }, [ours, known]);
  const added = (now, was) => now.filter(v => !was.some(w => w.rule === v.rule && w.at === v.at));
  // Colours that the page without the plugin has too close as well, and that are closer now by more than 0.5 of ratio: the
  // measure of the plugin's own contrast check (ContrastReport) for a pair that got worse.
  const closer = (now, was) => now.filter(v => v.ratio !== null && was.some(w => w.rule === v.rule && w.at === v.at && w.ratio !== null && v.ratio < w.ratio - 0.5));
  const told = list => list.map(v => `${v.rule} (${v.impact}): ${v.html}${v.colours && ` [${v.colours}]`}`);

  // The plugin on the page: the style in use, the three switches as assistive technology has them, where the focus is.
  const plugin = page => page.evaluate(() => {
    const active = document.activeElement;
    const visible = el => el.getClientRects().length > 0;
    const media = id => (l => l && (l.sheet?.media.mediaText || l.media))(document.getElementById(id));
    const header = [...document.querySelectorAll('.darkmode-toggle--header [data-darkmode-cycle]')].find(visible);
    const icon = document.querySelector('#e2e-icon [data-darkmode-cycle]');
    const radios = [...document.querySelectorAll('#e2e-segmented [role="radio"]')];
    const style = active ? getComputedStyle(active) : null;
    return {
      api: !!window.darkmode, switches: [...document.querySelectorAll('[data-darkmode-toggle]')].filter(visible).length,
      pref: document.documentElement.getAttribute('data-color-scheme-pref'), scheme: document.documentElement.getAttribute('data-color-scheme'),
      base: media('darkmode-base'), alt: media('darkmode-alt'), atBody: window.e2eAtBody ?? null,
      header: header?.getAttribute('aria-label') ?? null, icon: icon?.getAttribute('aria-label') ?? null,
      radios: radios.map(r => `${r.getAttribute('data-darkmode-pref')}:${r.getAttribute('aria-checked')}:${r.tabIndex}`).join(' '),
      on: active === header ? 'header' : active === icon ? 'icon' : radios.includes(active) ? `radio ${active.getAttribute('data-darkmode-pref')}` : active?.localName ?? 'nothing',
      ring: !!style && style.outlineStyle !== 'none' && parseFloat(style.outlineWidth) > 0,
    };
  });
  // A key, and the page after it: the focus has moved (Firefox moves it a moment after the key), or the choice is the wanted one.
  async function key(page, name, pref) {
    const from = await page.evaluateHandle(() => document.activeElement);
    await page.keyboard.press(name);
    if (pref) await until(page, 1000, pref => document.documentElement.getAttribute('data-color-scheme-pref') === pref, pref);
    else await until(page, 500, from => document.activeElement !== from, from);
    return plugin(page);
  }
  // Tab until the focus is on that switch.
  async function reach(page, target, most) {
    for (let n = 0; n < most; n++) if ((await key(page, 'Tab')).on === target) return true;
    return false;
  }
  const radio = pref => ['light', 'dark', 'auto'].map(p => `${p}:${p === pref}:${p === pref ? 0 : -1}`).join(' ');

  // The switches with the keyboard alone, on a page of its own (a second walk does not start at the top again in every
  // browser): what a key does, what assistive technology is told, where the focus stays. A step that did not get where it
  // wanted ends this: the next key would act on another element.
  async function operate(viewport, os, name) {
    const { context, page } = await open(viewport, os);
    await finished(page);
    const start = await plugin(page);
    check(`${name}: a new visitor's switches say Auto`, start.pref === 'auto' && start.header === 'Color scheme: Auto' && start.icon === 'Color scheme: Auto' && start.radios === radio('auto'), start);
    const there = await reach(page, 'header', 30);
    check(`${name}: Tab reaches the header's switch`, there, await plugin(page));
    if (there) {
      const light = await key(page, 'Enter', 'light');
      const dark = await key(page, 'Space', 'dark');
      check(`${name}: Enter sets Light, the switch says so and keeps the focus`, light.pref === 'light' && light.scheme === 'light' && light.header === 'Color scheme: Light' && light.on === 'header', light);
      check(`${name}: Space sets Dark, every switch says so, the focus stays and shows in the dark style`,
        dark.pref === 'dark' && dark.scheme === 'dark' && dark.alt === 'all' && dark.header === 'Color scheme: Dark' && dark.icon === 'Color scheme: Dark' && dark.radios === radio('dark') && dark.on === 'header' && dark.ring, dark);
      const group = await reach(page, 'radio dark', 10);
      const entered = await plugin(page);
      check(`${name}: Tab enters the three buttons at the chosen one, and the focus shows`, group && entered.ring, entered);
      if (group) {
        const auto = await key(page, 'ArrowRight', 'auto');
        const left = await key(page, 'Tab');
        const back = await key(page, 'Shift+Tab');
        check(`${name}: the right arrow chooses Auto and takes the focus there, the page follows the system`, auto.pref === 'auto' && auto.scheme === os && auto.radios === radio('auto') && auto.on === 'radio auto' && auto.header === 'Color scheme: Auto', auto);
        check(`${name}: the three buttons are one stop: Tab leaves them, Shift+Tab comes back to the chosen one`, !left.on.startsWith('radio') && back.on === 'radio auto', { left: left.on, back: back.on });
      }
    }
    await context.close();
  }

  for (const [size, viewport] of Object.entries(sizes)) {
    const was = before?.[size];
    for (const scheme of schemes) {
      const name = mode === 'without' ? `a11y without the plugin, ${size}` : `a11y ${mode} style, ${scheme}, ${size}`;
      const { context, page, errors } = await open(viewport, scheme);
      await finished(page);
      const state = await plugin(page);
      const { stops, end } = await walk(page);
      const found = await audit(page);
      check(`${name}: axe looked at the page`, found.rules > 0, found.rules);
      check(`${name}: the walk with Tab has an end, nothing holds the focus`, end === '' && stops.length > 0, end || 'no element takes the focus');
      check(`${name}: no script error`, errors.length === 0, errors);

      if (mode === 'without') {
        check(`${name}: the page carries nothing of the plugin`, !state.api && state.switches === 0 && state.alt === null && state.scheme === null, state);
        const rules = {};
        for (const v of found.violations) rules[v.rule] = { ...v, times: (rules[v.rule]?.times ?? 0) + 1 };
        for (const v of Object.values(rules)) notes.push(`${name}: axe, ${v.rule} (${v.impact}), ${v.times} times: ${v.help}`);
        const dim = stops.filter(s => !s.shown);
        if (dim.length) notes.push(`${name}: no outline shows the focus on ${dim.length} of ${stops.length} elements: ${[...new Set(dim.map(s => s.tag))].join(', ')}`);
        seen[size] = { stops: stops.map(({ tag, name, href, ring, shown }) => ({ tag, name, href, ring, shown })), violations: found.violations.map(({ rule, at, ratio }) => ({ rule, at, ratio })) };
        await context.close();
        continue;
      }

      // The style: chosen before anything is painted, and the one the visitor's system asks for.
      const sheet = scheme === 'dark' ? state.alt === 'all' && state.base === 'not all' : state.base === 'all' && state.alt === 'not all';
      check(`${name}: the page shows the ${scheme} style, with the three switches`, state.api && state.scheme === scheme && sheet && state.switches === 3, state);
      check(`${name}: no flash, the style is chosen before <body> is read`, state.atBody?.scheme === scheme && (scheme === 'dark' ? state.atBody.alt === 'all' : state.atBody.base === 'all'), state.atBody);

      // The walk: the elements of the page without the plugin, in their order, and the three switches.
      const theirs = stops.filter(s => !s.ours), mine = stops.filter(s => s.ours);
      const same = theirs.length === was.stops.length && theirs.every((s, n) => s.tag === was.stops[n].tag && s.href === was.stops[n].href && s.name === was.stops[n].name);
      check(`${name}: Tab reaches the same elements in the same order as without the plugin`, same, { without: was.stops.map(what), with: theirs.map(what) });
      // In the dark style the colours of an outline are others: there, only that it shows.
      const look = s => scheme === 'light' ? `${s.shown ? 'shown' : 'not shown'}, ${s.ring}` : s.shown ? 'shown' : 'not shown';
      const other = same ? theirs.filter((s, n) => look(s) !== look(was.stops[n])) : [];
      check(`${name}: the focus shows on each element as without the plugin`, other.length === 0, other.map(s => `${what(s)}: ${look(s)}`));
      const roles = mine.map(s => `${s.role} "${s.name}"${s.checked && ` checked ${s.checked}`}${s.group && ` in ${s.group}`}`);
      check(`${name}: Tab reaches the three switches, each with a role, a name and its state`,
        JSON.stringify(roles) === JSON.stringify(['button "Color scheme: Auto"', 'button "Color scheme: Auto"', 'radio "Auto" checked true in radiogroup "Color scheme"']), roles);
      check(`${name}: the focus shows on each switch`, mine.every(s => s.shown), mine.filter(s => !s.shown).map(s => `${what(s)}: ${s.ring}`));

      // axe: nothing more than without the plugin, and in the dark style no colours closer than there. The colours of a dark
      // style the owner designed are told only.
      const more = added(found.violations, was.violations), worse = scheme === 'dark' ? closer(found.violations, was.violations) : [];
      const owners = v => mode === 'second' && scheme === 'dark' && colours.includes(v.rule);
      const counted = [...more, ...worse].filter(v => !v.known && !owners(v));
      check(`${name}: nothing more for axe than without the plugin${scheme === 'dark' ? ', and no colours closer than there' : ''}`, counted.length === 0, told(counted));
      for (const [rule, , why] of known) {
        const list = [...more, ...worse].filter(v => v.known === why);
        if (list.length) notes.push(`${name}: known, ${rule} on ${list.length} elements: ${why}. Measured: ${[...new Set(list.map(v => v.colours))].join(' · ')}`);
      }
      const judged = [...more, ...worse].filter(v => !v.known && owners(v)), tint = list => list.filter(v => colours.includes(v.rule)).length;
      if (scheme === 'dark') notes.push(`${name}: axe finds ${tint(found.violations)} colours too close: ${tint(more)} where the page without the plugin has none, ${worse.length} closer than there by more than 0.5 (that page: ${tint(was.violations)})`);
      if (judged.length) notes.push(`${name}: the owner's style, for the owner to judge${judged.some(v => v.ours) ? `, ${judged.filter(v => v.ours).length} on a switch` : ''}: ${[...new Set(told(judged))].slice(0, 4).join(' · ')}`);

      await context.close();
      await operate(viewport, scheme, name);
    }
  }
  return JSON.stringify({ results, notes, seen: mode === 'without' ? seen : undefined });
}
