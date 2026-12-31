#!/usr/bin/env python3
"""What happens when the plugin breaks. Each file of the installed copy is taken away or cut short, as an update that stopped
halfway does, and some of its functions throw. Every time: visitors get the page, at worst in its main style alone; pages can
be saved and keep their toggles and dark images; the captured scheme stays. All of it is undone again, also when the script stops.

Usage: python3 tests/e2e/faults.py <wordpress|joomla|joomla54|wordpress-php86|joomla-php85|all>   (all: at the same time)
  Installs dist/'s zip of VERSION (default 0.0.0-dev) first.
"""

import json
import re
import signal
import subprocess
import sys
import time
from pathlib import Path

if sys.argv[1:2] == ["all"]:
    sites = [subprocess.Popen([sys.executable, __file__, target, *sys.argv[2:]]) for target in ("wordpress", "joomla", "joomla54", "wordpress-php86", "joomla-php85")]
    signal.signal(signal.SIGTERM, lambda *_: [one.terminate() for one in sites])
    sys.exit(max(abs(one.wait()) for one in sites))

sys.path.insert(0, str(Path(__file__).parent))
import site_under_test as site  # noqa: E402
from site_under_test import (  # noqa: E402
    ENTRY, JOOMLA, PLUGIN, TARGET, Session, address, check, content, cut_short, fixture, hide, inject, kept, log_mark, php_log, repair, save, shell)

ALL = {"head": True, "toggles": 4, "images": 3, "panel": True, "fields": True, "screen": True}
OFF = {"head": False, "toggles": 0}  # a dark image's address does nothing without the switch


def look(name, locked=False, logged=True, **changes):
    """What visitors and the administrator see; changes: what is missing after this fault (see ALL)."""
    print(f"{TARGET}: {site.passed} passed, {site.failed} failed; next: {name}", file=sys.stderr, flush=True)
    mark = log_mark()
    want = {**ALL, **({**OFF, "images": 0, "panel": False, "fields": False, "screen": False} if locked else {}), **changes}

    status, html = admin.request("/administrator/index.php" if JOOMLA else "/wp-admin/index.php")
    check(f"{name}: the dashboard", status == 200 and "</html>" in html and (not locked or JOOMLA or "could not start" in html), (status, html[-200:]))
    status, html, data = admin.open_customizer()
    config = json.dumps(data)
    check(f"{name}: the customizer opens", status == 200 and data.get("config"), (status, html[-200:]))
    check(f"{name}: its Dark Mode panel {want['panel']}", ("darkmode-capture" in config) == want["panel"])
    check(f"{name}: its header fields {want['fields']}", ("shows the light/dark toggle" in config) == want["fields"])

    value = str(time.time())
    node = json.loads(LAYOUT)
    column = node["children"][0]["children"][0]["children"][0]["children"]
    column.append({"type": "text", "props": {"content": f"HOST {value}"}})
    status, body = save(admin, PAGE, node)
    saved = content(PAGE)
    check(f"{name}: a page is saved", status == 200 and f"HOST {value}" in saved, (status, body[-300:]))
    parts = [saved.count(part) for part in ('"darkmode_toggle"', '"darkmode_image"')]
    check(f"{name}: the page keeps its toggles and dark images", parts == [2, 3], parts)

    status, html = guest.request(address(PAGE))
    check(f"{name}: visitors get the page", status == 200 and "</html>" in html and f"HOST {value}" in html and "injected fault" not in html, (status, html[-200:]))
    check(f"{name}: the main style is there", re.search(r"/css/theme(\.\d+)?\.css", html) is not None)
    images = [f'alt="e2e-{image}"' in html for image in ("jpg", "svg", "panel", "plain")]
    check(f"{name}: the four images are there", all(images), images)
    seen = {"head": 'id="darkmode-alt"' in html, "toggles": html.count("data-darkmode-toggle"), "images": len(re.findall("<img[^>]+data-darkmode-src=", html))}
    check(f"{name}: dark mode as expected", seen == {part: want[part] for part in seen}, (seen, want))
    # With one stylesheet for each scheme, a page without the switch must not be left with the wrong one.
    check(f"{name}: no half switch", seen["head"] or 'media="(prefers-color-scheme' not in html)

    status, html = admin.request(SCREEN)
    shown = "e2e-synthetic" in html
    # On WordPress a plugin that could not start has no settings screen; Joomla builds its options form by itself.
    check(f"{name}: the settings screen {want['screen']}", (status == 200 or (locked and not JOOMLA)) and shown == want["screen"], (status, html[-200:]))
    check(f"{name}: the captured scheme stays", kept() == CAPTURED, kept())

    log = php_log(mark)
    if locked:
        check(f"{name}: the log says so", '"where":"boot"' in log, log[-300:])
    elif logged:
        check(f"{name}: the log names it", '"event":"failed"' in log, log[-300:])
    else:
        check(f"{name}: nothing failed", '"failed"' not in log, re.findall('.*"failed".*', log)[:2])
    fatal = [line for line in re.findall("PHP (?:Fatal|Parse|Warning|Deprecated).*", log) if "darkmode" in line or "dark-mode" in line]
    check(f"{name}: no fatal error or warning", not fatal, fatal[:1])


site.install()
repair()
extension = fixture("everything").get("extension_id")
SCREEN = f"/administrator/index.php?option=com_plugins&task=plugin.edit&extension_id={extension}" if JOOMLA else "/wp-admin/themes.php?page=yoolab-darkmode"
PAGE = site.test_page()
LAYOUT = re.search(r"<!-- (\{.*\}) -->", content(PAGE), re.S).group(1)
admin = Session("admin")
admin.request(SCREEN)  # it notes that the main style is another one than the captured
CAPTURED = kept()
guest = site.visitor()

CORE = "modules/darkmode/src/"
ADAPTER = "modules/darkmode-joomla/src/" if JOOMLA else "modules/darkmode-wordpress/src/"
PLATFORM = ADAPTER + ("JoomlaPlatform.php" if JOOMLA else "WordpressPlatform.php")
FAULTS = (  # file, function, what is missing
    (CORE + "Listener/LoadHead.php", "load", {"head": False}),
    (CORE + "Listener/LoadHeaderFields.php", "load", {"fields": False}),
    (CORE + "Listener/LoadDarkImages.php", "enabled", {"images": 0}),
    (CORE + "HeadTags.php", "build", {"head": False}),
    (CORE + "SheetStore.php", "sheetUrl", {"head": False}),
    (CORE + "SheetStore.php", "has", {**OFF, "screen": False}),
    (CORE + "State.php", "fromArray", {**OFF, "screen": False, "panel": False}),
    (CORE + "Runtime.php", "activeState", OFF),
    (CORE + "Toggle.php", "fromProps", {"toggles": 0}),
    (CORE + "DarkImages.php", "darkFor", {"images": 0}),
    (CORE + "DarkImages.php", "frame", {"images": 0}),
    (CORE + "DarkImages.php", "addField", {}),
    (CORE + "HeaderToggle.php", "markup", {"toggles": 2}),
    (CORE + "HeaderToggle.php", "addFields", {"fields": False}),
    (CORE + "CustomizerCapture.php", "load", {"panel": False}),
    (PLATFORM, "state", {**OFF, "screen": False, "panel": False}),
    (PLATFORM, "store", {**OFF, "screen": False}),
    *((
        (ADAPTER + "HeaderModules.php", "add", {"toggles": 2}),
        (ADAPTER + "Field/StylesField.php", "table", {"screen": False}),
        (ADAPTER + "Admin.php", "styles", {"screen": False}),
    ) if JOOMLA else (
        (ADAPTER + "HeaderItem.php", "placement", {"toggles": 2}),
        (ADAPTER + "HeaderItem.php", "add", {"toggles": 2}),
        (ADAPTER + "SettingsPage.php", "page", {"screen": False}),
        (ADAPTER + "Privacy.php", "suggest", {}),
    )),
)
try:
    site.look_at_files(every_request=True)
    look("healthy", logged=False)
    for file, function, changes in FAULTS:
        inject(file, function)
        look(f"fault in {Path(file).stem}::{function}", **changes)
        repair()
    if len(sys.argv) < 3:  # any second argument: the functions alone
        # Updates.php is WordPress's update notice alone; the shims are for the update from 0.11.4.
        files = [f for f in shell(f"cd {PLUGIN} && find modules -name '*.php' | sort").split() if not f.endswith("/Updates.php")]
        files += [ENTRY] if JOOMLA else []
        # Without its entry class alone the plugin is off, but Joomla still finds the whole list for its options form.
        off = {file: {"screen": file == ENTRY} for file in [*files, "modules"]}
        for file in [*files, "modules"]:
            hide(file)
            look(f"without {file}", locked=True, **off[file])
            repair()
        for file in files:
            cut_short(file)
            look(f"with half of {file}", locked=True, **off[file])
            repair()
    look("repaired", logged=False)
finally:
    repair()
    site.look_at_files(every_request=False)
    fixture("cleanup")
print(f"{TARGET} faults: {site.passed} passed, {site.failed} failed")
sys.exit(1 if site.failed else 0)
