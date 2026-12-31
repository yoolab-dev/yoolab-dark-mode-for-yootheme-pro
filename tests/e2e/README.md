# e2e checks

`run.sh` drives a browser with `playwright-cli run-code` through this repository's own lab, the five sites at the same time,
each in its own session `darkmode-e2e-<site>` (`.playwright/` keeps them apart from other projects). It installs the plugin,
resets its state before each suite, and removes state, files and the test page at the end. Meanwhile PHP must report
nothing about the plugin; on the two sites with the newest PHP that includes deprecations and notices.

```bash
npm ci                       # axe-core, pinned in package-lock.json
tests/e2e/lab/setup.sh       # once: WordPress :8960, Joomla 6 :8961, Joomla 5.4 :8962, on PHP 8.4 with YOOtheme Pro;
                             # WordPress on PHP 8.6 :8963 and Joomla 6 on PHP 8.5 :8964
tests/e2e/run.sh [wordpress|joomla|joomla54|wordpress-php86|joomla-php85|all]
tests/e2e/lab/compose.sh down -v   # removes the lab
```

- YOOtheme Pro is commercial: `lab/compose.sh` looks for its zips in the nearest `yootheme/` folder above the repository, or in
  `YOOTHEME_ZIPS`.
- `DARKMODE_E2E_HEADED=1` shows the browser window. `PLAYWRIGHT_CLI` takes another program with the same commands, for
  Firefox and WebKit; `BROWSER` then names the browser it drives (`firefox`, `webkit`), and `a11y.e2e.js` fails when it
  finds itself in another one.
- On a fresh lab the first opening of the customizer can time out; run it again.
- `faults.py` breaks the installed copy, file by file and function by function, on the five sites, and checks what
  visitors and the administrator still see. `upgrade.sh` installs the last release, updates it and lets the CMS install
  a later one (WordPress, Joomla 6, Joomla 5.4); on Joomla it first checks that the installer refuses a site one patch
  below the minimum of its line. Before that it generates a scheme with the last release and updates: the stored scheme,
  its file and the sheet visitors get must stay byte for byte, the hint to generate again must show, and "Generate
  again" must end it and change the sheet. `works.py` prepares a site for these and for a load test, and says when the
  plugin is not installed.

## What runs

1. `fixtures.php reset`: no state, plus a test page `darkmode-e2e-toggle` holding both toggle variants.
2. `admin.e2e.js` (10 checks), which uses the real admin screen and captures the site's current
   style:
   - before any capture, the toggle is not rendered;
   - empty state;
   - a POST without a nonce is refused;
   - capture, and the "still the captured one" warning;
   - the alternate link appears on the front end;
   - the captured copy of the site's real sheet has no relative `url()` left, and one of its fonts
     loads (the copy is served from another directory than YOOtheme's);
   - remove, after which the front end is inert.
3. `fixtures.php synthetic`, which captures a small synthetic alternate sheet through `SheetStore`,
   so the active style of the site is never changed.
4. `front.e2e.js` (32 checks), each in a fresh browser context:
   - auto with OS light and with OS dark;
   - live OS switch, and the `darkmode:change` detail;
   - an explicit choice overrides the OS and survives a reload;
   - no unstyled first paint: a saved "dark" on an OS in light mode, with the alternate sheet slowed
     down by 1.5 s, still paints only after that sheet has loaded;
   - an explicit choice ignores later OS changes;
   - **no flash**: the scheme and the active sheet are already set when the parser inserts `<body>`;
   - JavaScript disabled, with OS dark and with OS light: the media queries alone select the sheet;
   - blocked `localStorage`;
   - toggle assets load only on pages that contain a toggle;
   - icon button: aria-label follows the preference, clicks cycle light → dark → auto, one icon
     is visible at a time;
   - three buttons: stay in sync with the other toggle, aria-checked and roving tabindex, the
     owner's label, icon and label on one line whatever the stylesheet order, ArrowRight/ArrowLeft select and focus the option and wrap around, the choice
     survives a reload;
   - JavaScript disabled: the toggles stay hidden;
   - **axe-core** (WCAG 2.x A/AA) on both toggles, in light and in dark. In dark, `color-contrast`
     is off because the synthetic sheet only swaps a few colours;
   - inverse logo, in light, dark, and no JavaScript with OS dark. The test injects YOOtheme's
     header-logo markup instead of changing the site's logo settings.
5. `builder.e2e.js` (8 checks), in the real YOOtheme customizer, in its own tab:
   - the customizer preview carries none of the scheme-switching head tags;
   - the element library lists "Color Scheme Toggle" with its icon;
   - "Add Element" inserts it (builder tree and live preview);
   - "Show labels" is disabled for the icon button and enabled for three buttons;
   - an edited label reaches the live preview before saving;
   - "Save Layout" persists, and the public page then renders one more toggle, as three buttons,
     with the edited label.
6. `fixtures lightweight` (the synthetic colours on top of the site's real main sheet, as a captured
   style is: a diff of a few-rule sheet never transfers less, and the plugin refuses it), then
   `lightweight.e2e.js` (12 checks), through the real settings page:
   - the first admin view pairs the capture with the main style: no false "saved again" warning;
   - "Use lightweight mode" is offered, and turns the mode on;
   - the front end links the diff (`data-mode="diff"`), which holds only changed colours, scoped to
     the alternate scheme;
   - auto with OS dark and OS light, explicit light over OS dark, the toggle: the base sheet stays on
     and only the diff switches;
   - JavaScript disabled, with OS dark and with OS light;
   - "Use the full sheet" links the full alternate sheet again.
7. `fixtures reset` again, then `customizer.e2e.js` (9 checks): capture from inside the customizer
   (v2), in its own tab, through the real UI:
   - in *Style*, another variant of the current style is picked (not saved);
   - *Settings* lists "Dark Mode"; its Capture button succeeds and names the picked style;
   - the tab is closed without saving;
   - the front end links the captured sheet for the dark scheme; the sheet has YOOtheme's header,
     local Google Fonts (no `@import` of fonts.googleapis.com) and no relative `url()`, and one of
     its fonts loads;
   - the main style on disk is byte-identical to before (nothing was saved);
   - the dark scheme renders the captured style (body colour differs from light);
   - the admin page shows the capture paired at once (no "still the captured one" warning);
   - the same route, replayed without the customizer's CSRF token, is refused and the capture stays.
8. `fixtures a11y`, then `a11y.e2e.js`: the keyboard and assistive technology. The fixture keeps the style that
   `customizer.e2e.js` just captured, sets the header option and gives the test page ordinary content in the theme's
   four section styles: a heading, text with a link, muted and meta text, a label, a field, five button styles and
   three card styles. The checks run at 1280 px and at 390 px, each on a new visitor's page:
   - **without the plugin** (9 checks): the measure. What axe-core finds there, and where no outline shows the focus,
     is the theme's or the content's: printed as `note`, never counted;
   - **second style** (69 checks), in the light and in the dark style:
     - the style is the one the visitor's system asks for, chosen before `<body>` is read;
     - Tab reaches the same elements in the same order as without the plugin, and the focus shows on each as there;
     - Tab reaches the three switches (header, icon, three buttons as one stop), each with a role, a name and its
       state, and an outline shows the focus on each;
     - axe-core, every rule it runs by default plus `target-size` (WCAG 2.2): nothing more than without the plugin.
       In the dark style, what axe says about colours is the owner's to judge: printed as `note`;
     - the keyboard alone: Tab to the header's switch, Enter sets Light, Space sets Dark, every switch says so and the
       focus stays where it was and shows; Tab enters the three buttons at the chosen one, the right arrow chooses
       Auto, Tab leaves the group and Shift+Tab comes back.
9. `fixtures reset` again, then `generate.e2e.js` (13 checks): the automatic variant, with no
   second style:
   - the admin page offers "Generate automatically" before any capture, and shows a success message;
   - the front end links the generated sheet for the dark scheme;
   - in dark, the page background is dark (luminance < 0.05) and the body text keeps its contrast;
   - the main style on disk is byte-identical to before;
   - the admin page says "generated" and offers "Generate again";
   - a scheme generated now carries no hint to generate again, on the admin page and in the customizer;
   - in the customizer, *Settings → Dark Mode → Generate again* succeeds and shows the generated
     status; the sheet has about the main sheet's size and no relative `url()`;
   - the route, replayed without the customizer's CSRF token, is refused.
10. `fixtures a11y` again, then `a11y.e2e.js` on the **generated style** (35 checks), in the dark style: the same
    checks as for a second style, and here the colours count, because the style is the plugin's work. A finding of axe
    about colours fails the run when the page without the plugin has none at that element, or when the two colours are
    closer there by more than 0.5 of ratio (the measure of the plugin's own contrast check). Known defects are listed
    at the top of `a11y.e2e.js`, each with its reason; they are printed as `note` in every run.
11. `fixtures oldgenerated`, then `notice.e2e.js`, three times (11, 7 and 6 checks): the hint to generate again. The
    fixture generates a scheme and stores it the way 0.12.0 did, without a generation, with nothing dismissed, and adds
    an administrator and a user who may sign in to the admin area but not change the plugin's settings (WordPress: an
    editor; Joomla: the group Administrator). Every other fixture mode removes the two users again.
    - **dismiss:** the admin page and the customizer panel carry the hint, in the same words, with "Generate again"
      and "Dismiss" beside it; the user without the right is refused (403, for the right, not the token) and so is an
      administrator without the CMS's token, and the hint stays; the other administrator sees it too; after "Dismiss"
      it is gone, also after a reload, for the other administrator and in the panel, and the scheme is as it was;
    - **again:** "Generate again" on the admin page generates and ends the hint, also after a reload, for the other
      administrator and in the panel;
    - **panel:** "Generate again" in the customizer panel ends it at once, also when the panel opens again and on the
      admin page.
12. `fixtures lowcontrast` (the synthetic sheet plus `.uk-text-emphasis` and `.uk-text-muted` near
   black on its near-black page), then `contrast.e2e.js` (6 checks):
   - the admin page offers "Check contrast" and computes nothing until asked;
   - the report lists both pairs (`#151515` and `#202020` on `#101214`), with their selectors and
     the main style's ratio;
   - *Settings → Dark Mode → Check contrast* in the customizer gives the same total and pairs;
   - the check changes nothing (the alternate sheet is byte-identical);
   - the route, replayed without the customizer's CSRF token, is refused.
13. `fixtures darkimages` (the synthetic sheet, plus generated solid-colour images and, on the test
    page, an Image with a dark JPEG, an Image with the same light JPEG and a dark SVG, a Panel with a
    dark JPEG and an Image without a dark image), then `darkimages.e2e.js` (16 checks):
    - markup: each element carries its own dark image, resized by YOOtheme, with the dark WebP
      `srcset` on the `<source>`; next to a dark SVG the light `<source>`s get an empty dark `srcset`;
      the image without a dark image is untouched;
    - saved choice "dark" and auto + OS dark: the dark images are shown and loaded, the plain one
      stays; the light files of swapped (lazy) images are never downloaded;
    - auto + OS light: no dark file is downloaded; switching to dark and back swaps live;
    - builder: editing the Image element shows *Dark Mode Image* right after *Image*, with its value.
14. `fixtures header` (the synthetic sheet, plus the native header option set to *Navbar End* in
    *Layout → Header* and *Layout → Mobile*), then `header.e2e.js` (9 checks):
    - one toggle per header in the page; on desktop and at 390 px each sits in its header, laid out
      as a navbar item, visible, with Auto offered; clicks cycle light > dark > auto (mobile: switch);
    - with motion allowed, the switch runs through a view transition and `darkmode:change` fires
      with the DOM already switched.
    Every other fixture mode removes the header option again.

WordPress total: 252 checks.

Browser contexts in `front`, `lightweight`, `a11y`, `darkimages` and `header` use reduced motion, so a
switch applies synchronously and the checks can read the result right after a click.

### Joomla (262 checks)

- `joomla-fixtures.php`: plain PHP with prepared `mysqli` inside the container. It uses the site's
  default YOOtheme style and a test article holding both toggles.
- `admin-joomla.e2e.js` (9 checks):
  - before any capture, the toggle is not rendered;
  - the options page lists the style;
  - a POST to `com_ajax` without the form token is refused;
  - capture redirects back to the options page with a message;
  - the "still the captured one" warning;
  - the alternate link appears on the front end;
  - the captured copy has no relative `url()` left, and one of its fonts loads;
  - remove, after which the front end is inert.
- `front.e2e.js` (32 checks), `builder.e2e.js` (8 checks) and `lightweight.e2e.js` (12 checks): the
  same files as on WordPress, with the URLs, the template style and the extension id filled in by
  `run.sh`.
- `joomla-fixtures.php multistyle` adds a second YOOtheme style (a copy of the default one, with its
  own compiled sheet) and captures the synthetic colours on top of that sheet, for it only. Then `multistyle-joomla.e2e.js`
  (11 checks) renders each style with `?templateStyle=<id>` and checks, through the options page:
  - one row per style, each with its own status and buttons;
  - each style links only its own capture;
  - lightweight mode for one style builds its diff against that style's own base sheet;
  - capturing or removing for one style leaves the other one's state and files untouched.
  `cleanup` deletes the second style, its sheets and its captured files.
- `customizer.e2e.js` (9 checks), `generate.e2e.js` (13 checks), `contrast.e2e.js` (6 checks) and
  `darkimages.e2e.js` (16 checks): the same files as on WordPress, on the default template style (the
  contrast report is shown under the styles table; the test images go to `images/darkmode-e2e/`).
- `joomla-fixtures.php oldgenerated` + `notice.e2e.js` (11, 7 and 6 checks): the same file as on WordPress, in the row
  of the default template style. After each look the options form is closed again, so the next user is not locked out.
- `joomla-fixtures.php a11y` + `a11y.e2e.js` (9, 69 and 35 checks): the same file as on WordPress, on the test article.
- `joomla-fixtures.php header` + `header.e2e.js` (9 checks): the same file as on WordPress; the option
  is written to the style's `config` param.

## Gaps

- **Dark images:** covered on the Image and Panel elements with local JPEG/SVG files. Other elements
  with an *Image* field, remote images, images bound to dynamic content and an image set to load
  immediately (where both versions may download) are not exercised.

- **Builder UI:** the element is inserted with "Add Element", not dragged from the library. Drag
  and drop goes through the same insert code in YOOtheme, but it is not exercised.
- **Accessibility:** `a11y.e2e.js` looks at one page, in the lab's one YOOtheme style: the three switches and ordinary
  content. Other elements, other styles and a real dark style of an owner's design are not exercised (the lab's style
  has no dark variant, so the second style is another light one). A screen reader is not run: the checks read the
  roles, names and states it would be given. In `front.e2e.js`, `color-contrast` stays off in dark, on the synthetic
  sheet.
- **See-through text of the generated style:** `a11y.e2e.js` measures UIkit's muted and meta text on primary and
  secondary sections and cards with axe (white at 40 % in the main style): it may not come closer to its surface than
  on the page without the plugin by more than 0.5. Pairs under 3:1 in the main style are not corrected by
  `SeeThroughText` and are not on the test page.
- **Hint to generate again:** in `notice.e2e.js` the old scheme is one generated now with its generation taken out, so
  its colours are already the new ones; a scheme really generated by the last release is exercised by `upgrade.sh`,
  over HTTP, in no browser. The customizer panel shows the hint and has no control to dismiss it. On Joomla one
  dismissal hides the hint for every template style; no test has two styles with it.
- **Visual fidelity on real styles:** this suite uses a synthetic sheet. Fidelity was measured in
  `../../spike/` with three real style pairs: 0.0 % pixel difference for the full-sheet swap.
- **RTL:** covered by the `SheetStore` unit tests only (capture, generate and the lightweight diff).
- **Contrast check precision:** the e2e checks two known pairs on a synthetic sheet. Recall against
  axe on real styles was measured in `../../spike/` (every axe regression found); whether each
  reported pair appears on a real page is not checked.
- **Generated colours:** `generate.e2e.js` checks the page background and body text, `a11y.e2e.js` what axe measures
  on the test page's content. The colour remap is checked by unit tests (byte-identical to the spike's JavaScript
  reference, contrast kept) and was measured with axe on three real styles in `../../spike/`.
- **Customizer capture with a style compiler rename:** if a YOOtheme update renames its internal
  Styler store, the panel shows an error and points to the admin page. That branch is not run.
- **Real styles:** most of the suite uses the synthetic sheet; `customizer.e2e.js` captures a real
  style variant. A manual smoke test on 2026-12-11 captured Fuse
  Dark Yellow over Fuse on WordPress through the customizer. Full sheet vs lightweight: 0.00 % pixel
  difference on the home page and a post. It found the relative-URL bug fixed in 0.4.1. The same
  test on Joomla (style 13) gave 0.00 % too, at 51.8 KB vs 14.6 KB gzip, with fonts loading.
  An inverse-section page (Default, Muted, Primary, Secondary) gave 0.26 %, all in the Secondary
  section: in lightweight mode its text, links and primary button stay white instead of the dark
  style's accent. This is the documented lightweight limit; see the spec.
- **"No flash":** it is checked through the DOM state at `<body>` insertion, not through paint timing.
