# Yoolab Dark Mode for YOOtheme Pro

Flash-free light/dark switching for YOOtheme Pro sites, using a **second style you design in the
YOOtheme customizer**, or one **generated from your main style** when you have none.

**Website:** [yoolab.dev/plugins/dark-mode](https://yoolab.dev/plugins/dark-mode/) · **Guide:** [yoolab.dev/docs/dark-mode](https://yoolab.dev/docs/dark-mode/)

YOOtheme and YOOtheme Pro are trademarks of YOOtheme GmbH. This project is not affiliated with them;
it only uses YOOtheme Pro's public extension points and ships no YOOtheme code.

- **Status:** see [`CHANGELOG.md`](CHANGELOG.md). WordPress 7.2+ or Joomla 5.4.12+ / 6.2.2+, YOOtheme Pro 5.0.60+, PHP 8.4+.
- **Name:** *Yoolab Dark Mode for YOOtheme Pro* (wordpress.org asked for a distinctive first word);
  WordPress folder and text domain `yoolab-dark-mode-for-yootheme-pro`, Joomla plugin
  *System - Yoolab Dark Mode for YOOtheme Pro* (element `darkmode`, unchanged). Up to 0.11.0 the
  project was called *Dark Mode for YOOtheme Pro*, in the repository `dark-mode-for-yootheme-pro`
  (GitHub redirects the old address).
- **Spec:** [`../docs/specs/dark-mode.md`](../docs/specs/dark-mode.md)
- **Feasibility spike:** [`spike/README.md`](spike/README.md)
- **Licence:** MIT; the Joomla package is distributed under GPL-2.0-or-later (see License). Releases up to 0.7.0 stay available under GPL-2.0-or-later. YOOtheme Pro is not
  included; see `NOTICE`.

## Install and update

Download the zip for your CMS from the
[latest release](https://github.com/yoolab-dev/yoolab-dark-mode-for-yootheme-pro/releases/latest) and install it like any
plugin. On Joomla, enable "System - Yoolab Dark Mode for YOOtheme Pro" afterwards.

- **WordPress** shows new versions on the plugins screen from 0.12.0 on, with "update now" and automatic updates (off until
  you turn them on). Coming from 0.11.4 or older, upload the new zip over the old one once. The captured scheme is kept.
- **Joomla** offers new versions in the extension manager.
- Neither CMS installs a file that does not match the checksum of the release. Check a download yourself: `SHA256SUMS`, or
  `gh attestation verify <file> --repo yoolab-dev/yoolab-dark-mode-for-yootheme-pro` (from 0.12.0).

**When the plugin breaks** (an update that stopped halfway, an error in its code), your pages go on in their main style and
the captured scheme stays, so everything is back when the plugin works again. The PHP error log names the fault, and
WordPress says on the dashboard when the plugin could not start.

## How it works

**From the customizer (quickest):**

1. In the customizer, pick or design the alternate style (for example a dark style) in *Style*. Do
   not save.
2. Open *Settings → Dark Mode*, choose whether your main (saved) style is light or dark, and click
   **Capture current style**. The plugin takes the sheets YOOtheme's own Styler compiles for that
   style (LTR and RTL, minified, the same ones the customizer saves), makes Google Fonts local as
   YOOtheme does, and writes them to `wp-content/uploads/darkmode/theme.{id}.alt.css`.
3. Pick your main style again, or leave the customizer without saving. Your main style on disk was
   never touched, so there is nothing to switch back.

**Generated automatically (no second style):**

Click **Generate automatically**, in *Settings → Dark Mode* in the customizer or on the admin page.
The plugin reads your saved main style's compiled sheet and writes the opposite scheme: every
colour keeps its contrast ratio against the page background, now against the opposite background
(a dark grey for dark mode, white for light mode). Hue and saturation are kept, so brand colours
stay recognisable. Images, fonts and custom properties are left alone. It is a starting point:
capture a designed style any time to replace it, and click **Generate again** after you change the
main style. See-through text (muted and meta text on primary or secondary sections and cards) is
made a little less see-through where it would otherwise stand closer to its surface than in your
main style.

An update of the plugin never generates again by itself: your visitors keep the colours they have.
When a new version would give a scheme you generated earlier better colours, the admin page and the
customizer panel say so once. Click **Generate again** to get them, or **Dismiss** on the admin page
to keep what you have; either way the hint is gone for every administrator.

**From the admin page:**

1. In the customizer, pick or design the alternate style and save it.
2. In *Appearance → Dark Mode*, click **Capture current style**. The plugin copies the stylesheet
   YOOtheme compiled to the same place. It is a copy, not a compile, so the server needs no Node
   and no Less. Relative font and image URLs in the copy are rewritten to point at the theme.
3. Switch the customizer back to your main style and save it.

**Check contrast:** once an alternate scheme exists, **Check contrast** (admin page, or *Settings →
Dark Mode* in the customizer) lists the text colours that are harder to read in it than in your main
style, lowest contrast first, with the CSS selectors that use them. It compares the two compiled
stylesheets on the server (no browser, about 0.1 s): text colour on its own background, on the
nearest known surface (cards, sections, navbar…) or on the page, plus the global text colours each
surface inherits. Contrast your main style already had is not reported. It reads the CSS, not your
pages: images, gradients and colours set on single elements are not checked.

The plugin then outputs both stylesheets in the page `<head>`:
- Each stylesheet has a `media="(prefers-color-scheme: …)"` attribute, so "auto" follows the visitor's
  OS setting even without JavaScript.
- A small inline script (about 4.2 KB, 1.6 KB gzip) placed right after the two links applies the visitor's saved
  choice before the page body is parsed, so there is no flash. A choice made in one tab reaches the site's other
  open tabs.
- **Content-Security-Policy:** the inline script carries your CSP nonce. WordPress prints it with
  `wp_print_inline_script_tag()`, so CSP plugins that hook `wp_inline_script_attributes` add their nonce;
  Joomla adds its own nonce (System - HTTP Headers) through the Web Asset Manager.
- The choice is stored in `localStorage['darkmode']` (`light`, `dark`, or absent for auto).
- The HTML is the same for every visitor, so the plugin works with page caches and static export.

**Main style dark?** Choose "Your main style is: dark" when capturing. The captured style then
becomes the *light* mode.

**JavaScript API:**
- `window.darkmode.set('light'|'dark'|'auto')`, `window.darkmode.get()` and `window.darkmode.scheme()`;
- a `darkmode:change` event on `document`, with `detail: {pref, scheme}`;
- `html[data-color-scheme]` and `html[data-color-scheme-pref]` attributes for your own CSS.

**Toggle element** ("Color Scheme Toggle", builder group *Yoolab*):
- **Icon button**, which cycles light → dark → auto;
- **three buttons** (`role="radiogroup"`), which support the arrow keys.
- **Offer Auto** (on by default): switch it off for a toggle with light and dark only. Visitors who
  have not chosen yet still follow their operating system; the toggle then shows the scheme in use.

**Toggle in the header:** *Customizer → Layout → Header* has a **Color Scheme Toggle** setting, right
after the social icons. Pick a position (Toolbar, Navbar, Header or Dialog, start or end) and the icon
toggle is added there like YOOtheme's own header items. *Layout → Mobile* has the same setting for the
mobile header, which uses its own positions (the toolbar is desktop-only). Tick **Light and dark only
(no Auto)** to drop the Auto state from both. Works on WordPress and Joomla.

For another variant (segmented, with labels), put the element in a builder area instead: on WordPress
a **Builder** widget (*Customizer → Layout → Widgets*), on Joomla a **YOOtheme Builder** module, in a
header position — and a second one in a mobile position.

Labels left empty follow the language of the page: English, Dutch, French, German, Italian, Portuguese and Spanish,
in the header too. Elements placed before this version hold the English words: clear the four label fields once. For
another language or wording, fill them in; for the header, use the element as described above. The toggle is hidden on the site until an
alternate scheme has been captured, and for visitors without JavaScript. Its assets load only on
pages that contain a toggle.

**Logo:** with a light base, the dark scheme shows YOOtheme's native *inverse logo*, when one is set.

**Dark images:** every builder element with an *Image* field (Image, Panel, Grid, Slideshow, Gallery
items…) gets a **Dark Mode Image** field right below it. While the dark scheme is active, that image is
shown instead, before the page is first painted. YOOtheme resizes it and builds its WebP/AVIF
versions exactly like the main image; the plugin never builds an image URL itself. Notes:
- Requires YOOtheme Pro 5.0.60 or later (older versions have known security flaws: CVE-2026-102785
  in the image handler, fixed in 5.0.53, and CVE-2026-154967, fixed in 5.0.60); below it the field is not offered and nothing is changed.
- Use the same aspect ratio as the main image: the width and height attributes come from it.
- Lazy-loaded images download only the version that is shown. An image set to load immediately
  (above the fold) may download both versions in the dark scheme.
- Without JavaScript the main image is shown. Section and column background images are not covered.

**Joomla:**
- Install `yoolab-dark-mode-for-yootheme-pro-joomla-<version>.zip` and enable *System - Yoolab Dark Mode for YOOtheme Pro*. The plugin
  order does not matter: it boots after YOOtheme by event priority.
- The plugin options page lists every YOOtheme Pro template style (Joomla can have several), each
  with its own Capture and Remove buttons.
- Captured sheets go to `images/darkmode/`. The state is kept in the plugin's own `custom_data`, so
  saving the options form never erases it.

**Lightweight mode** (opt-in): once your main style is active again, the settings page can build a
sheet holding only the colour changes, about 8–15 KB gzip instead of about 30–50 KB. Known limit:
in a section that your main style renders as inverse (for example a Secondary section with white
text), text, links and buttons can keep that inverse colour instead of the alternate style's accent.
Use the full sheet if exact colours there matter. The settings page refuses lightweight mode when the colour sheet would not
transfer less than the full one (compared gzip-compressed).

**Logs** (one JSON event per line): WordPress writes ERROR and WARN to the PHP error log, and INFO
events (capture, removal, migration) only while `WP_DEBUG` is on. Set
`define('YOOLAB_DARKMODE_LOG_LEVEL', 'INFO');` (or `'WARN'`, `'ERROR'`, `'OFF'`) in `wp-config.php` to
choose. Joomla logs to the `darkmode` category, which your Joomla log configuration routes.

**Stored data:** WordPress keeps the state in the autoloaded option `yoolab_darkmode` (named `darkmode`
up to 0.10.1; moved automatically on first use). Joomla keeps it in the plugin's own
`#__extensions.custom_data`; two administrators saving at the same time never overwrite each other.
A dismissed hint to generate again is kept once per site, as a plain number: in the option
`yoolab_darkmode_dismissed_generation` on WordPress, beside the state in `custom_data` on Joomla.

**Uninstall:** deleting the plugin (WordPress: *Plugins → Delete*; Joomla: *Extensions → Manage →
Uninstall*) removes all of that and the captured sheets. YOOtheme's own files are never touched.

**Not yet:** a toggle as a menu item (planned for v2).

## Develop

```bash
composer install            # dev tools from composer.lock (pint, phpstan, pest)
npm ci                      # axe-core for the browser checks (package-lock.json)
composer check              # pint --test, phpstan level 10 (PHP 8.4 syntax), pest (Unit), node --test (head.js);
                            # a deprecation or a notice fails the unit tests, on every PHP
composer mutate             # do the unit tests notice a wrong core? About two minutes, see below
bin/build.sh all 0.12.0      # dist/: both zips, their update files and SBOMs, SHA256SUMS; attach all of it to every
                            # release; reproducible: same commit, same bytes
tests/e2e/lab/setup.sh      # once: WordPress, Joomla 6 and Joomla 5.4 with YOOtheme Pro (commercial, so never in CI),
                            # and WordPress and Joomla 6 once more on the newest PHP (8.6 and 8.5)
tests/e2e/run.sh            # in the browser and the builder, the keyboard and axe-core, on the five sites at once;
                            # PHP must report nothing about the plugin, see tests/e2e/README.md
python3 tests/e2e/faults.py all     # the plugin broken in every way, on the five sites (or one: wordpress, joomla54…)
VERSION=0.12.0 tests/e2e/upgrade.sh # over the last release, then an update offered and installed by the CMS
```

Before pushing, also run:

```bash
opengrep scan --config p/php --config p/javascript --config p/secrets \
  --exclude vendor --exclude dist --exclude spike modules tests bin build
```

`gitleaks` runs as a pre-commit hook, configured in `.pre-commit-config.yaml`.

**Static analysis.** PHPStan checks the code against the CMSs' own code, and a call to a function they have deprecated
fails the check (`phpstan/phpstan-deprecation-rules`). Signatures written by hand exist only for YOOtheme Pro, which is
proprietary (`stubs/yootheme.stub`), and for constants that each site sets itself.

- **WordPress:** `php-stubs/wordpress-stubs`, generated from WordPress's code. Its version is the WordPress version.
- **Joomla:** `composer analyse` first runs `bin/joomla-source.sh`, which downloads the official packages once (58 MB,
  refused unless their SHA-256 is the one pinned in the script) and keeps their `libraries/` in `vendor/joomla-cms/`
  (70 MB). The Joomla code is checked twice: against the newest line (`phpstan.neon`) and against the oldest one
  supported (`phpstan.joomla5.neon`), so an API that only one of them has is found.
- **At a release:** `composer require --dev php-stubs/wordpress-stubs:<the WordPress version>`, and the version and
  checksum of each Joomla line at the top of `bin/joomla-source.sh`, which says where Joomla publishes them. That
  script, the mutation runner and the tests of the update notice are the same files in every Yoolab plugin, generated
  from one source.

**Accessibility.** `tests/e2e/run.sh` walks a page with the Tab key and runs axe-core on it: without the plugin, with a
second style and with the generated one, in the light and in the dark style, at desktop and at phone width, in Chrome,
Firefox and WebKit. The plugin may add its switches and nothing else. What it checks, and the one known defect of the
generated style: [`tests/e2e/README.md`](tests/e2e/README.md).

**Mutation testing.** `composer mutate` changes the core and the update notice one detail at a time (`>` becomes `>=`, a
call is removed) and runs the unit tests against each of some 3500 changes. The score is the share the tests noticed: 87 %
today, and a run below the minimum in `tests/mutation/settings` fails. When it falls, a change came without a test that
would notice it going wrong; the run names each change that got through. How to read it, and which ones are known to
stay: [`tests/mutation/README.md`](tests/mutation/README.md). It runs before every push of plugin code, and CI runs
it in its own job.

## Layout

| Path | What |
|---|---|
| `modules/darkmode/` | CMS-neutral core: capture (`SheetStore`), automatic variant (`ColorRemap`, `SeeThroughText`), contrast check (`ContrastReport`, `Surfaces`, `ContrastView`), dark images (`DarkImages`, `Listener/LoadDarkImages`), customizer panel + `darkmode/{capture,generate,contrast}` routes (`CustomizerCapture`, `assets/customizer.js`), validation, state, head tags + logo CSS, `theme.head` listener, toggle element (`elements/darkmode_toggle`, `Toggle`), `assets/{head,toggle}.js` |
| `modules/darkmode-wordpress/` | WordPress: uploads/option `Platform`, *Appearance → Dark Mode* page |
| `modules/darkmode-joomla/` | Joomla: `images/darkmode` + `custom_data` `Platform`, per-style capture (`Admin`), options field (`Field/StylesField`) |
| `build/wordpress/yoolab-dark-mode-for-yootheme-pro.php` | WordPress plugin entry file (stays inert unless YOOtheme Pro is the active theme) |
| `build/joomla/` | Joomla system plugin: manifest, service provider, extension class (`com_ajax` capture/remove handler) |
| `stubs/` | signatures written by hand for PHPStan: YOOtheme Pro's (no YOOtheme code), and the constants a site sets itself |
| `spike/` | feasibility spike: offline compile, colour diff, pixel comparison |

## License

MIT (GPL-compatible, so it can be combined with WordPress and Joomla); see `LICENSE`. Releases up
to 0.7.0 were published under GPL-2.0-or-later and stay available under it. YOOtheme Pro is not
included; see `NOTICE`.

The Joomla package (`yoolab-dark-mode-for-yootheme-pro-joomla-<version>.zip`) is distributed under **GPL-2.0-or-later**, because
the Joomla Extensions Directory lists GPL extensions only. The MIT License allows this: `bin/build.sh`
swaps in the GPL text (`LICENSE.txt`), adds a GPL notice to every PHP file and sets the manifest
`<license>`. The code is the same; take it from this repository under MIT, or from that package under
the GPL.
