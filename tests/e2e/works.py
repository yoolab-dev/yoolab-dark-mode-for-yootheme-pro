#!/usr/bin/env python3
"""Does the installed plugin do its work? For upgrade.sh, which installs it and compares versions.

Usage: python3 tests/e2e/works.py <a site of the lab> <prepare|on|off|kept|address|cleanup|generate|generated|hint>
  prepare: a captured dark scheme and a page with toggles and dark images · on: the page switches, the settings screen knows the
  scheme · off: the page goes on in its main style · kept: prints what an update must not change · address: the pages for a load test
  generate: an administrator clicks the generate button of the installed version, on its own screen · generated: prints the stored
  scheme, its files, and the sheet a visitor is sent · hint: prints whether that screen carries the hint to generate again
"""

import hashlib
import re
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
from site_under_test import JOOMLA, TARGET, Session, address, content, database, fixture, installed, kept, test_page, visitor, yt  # noqa: E402

mode = sys.argv[2]
# A load test compares the page with the plugin off and on. On a site without the plugin it would compare a page with
# itself and find nothing: say so. Joomla's fixture needs no plugin, so nothing else stops here.
if mode in ("prepare", "address") and not installed():
    print(f"works: the plugin is not installed on {TARGET}, run tests/e2e/run.sh {TARGET} first", file=sys.stderr)
    sys.exit(2)
extension = database("SELECT extension_id FROM #__extensions WHERE element = 'darkmode' AND folder = 'system'") if JOOMLA else []
screen = f"/administrator/index.php?option=com_plugins&task=plugin.edit&extension_id={extension[0][0] if extension else 0}" if JOOMLA else "/wp-admin/themes.php?page=yoolab-darkmode"
if mode == "prepare":
    fixture("everything")
    Session("admin").request(screen)  # it notes that the main style is another one than the captured
    sys.exit(0)
if mode == "cleanup":
    fixture("cleanup")
    sys.exit(0)
if mode == "kept":
    print([kept(), content(test_page())])
    sys.exit(0)
if mode == "generate":
    admin = Session("admin")
    form = admin.request(screen)[1]
    if JOOMLA:
        status, html = admin.request("/administrator/index.php?option=com_ajax&plugin=darkmode&group=system&format=raw", {**yt.form_token(form), "darkmode_action": f"generate:{yt.STYLE}"})
    else:
        nonce = re.search(r'name="_wpnonce" value="(\w+)"(?:(?!</form>).)*name="action" value="yoolab_darkmode_generate"', form, re.DOTALL)
        status, html = admin.request("/wp-admin/admin-post.php", {"action": "yoolab_darkmode_generate", "_wpnonce": nonce.group(1) if nonce else ""})
    sys.exit(0 if status == 200 and "scheme generated from" in html else f"{status} {html[-300:]}")
if mode == "generated":
    sheet = re.search(r'<link[^>]*id="darkmode-alt"[^>]*>', visitor().request("/")[1])
    link = re.search(r'href="([^"]+)"', sheet.group(0)).group(1).replace("&amp;", "&").removeprefix(Session.BASE) if sheet else ""
    print([kept(), link, hashlib.sha256(visitor().request(link)[1].encode()).hexdigest() if link else "no sheet for visitors"])
    sys.exit(0)
if mode == "hint":
    html = Session("admin").request(screen)[1]
    print("hint" if "data-darkmode-hint" in html else "no hint", "and" if "Generate again" in html else "without", "the button Generate again")
    sys.exit(0)
if mode == "address":
    print(Session.BASE + address(test_page()), Session.BASE + ("/administrator/index.php" if JOOMLA else "/wp-login.php"))
    sys.exit(0)

guest = visitor()
if mode == "off":
    status, html = guest.request("/")
    sys.exit(0 if status == 200 and "</html>" in html and "darkmode-" not in html else f"{status} {html[-300:]}")

status, html = guest.request(address(test_page()))
sheet = re.search(r'<link[^>]*id="darkmode-alt"[^>]*>', html)
link = re.search(r'href="([^"]+)"', sheet.group(0)).group(1).replace("&amp;", "&").removeprefix(Session.BASE) if sheet else ""
seen = {
    "page": status == 200 and "</html>" in html,
    "stylesheet": bool(link) and "#101214" in guest.request(link)[1],
    "toggles": html.count("data-darkmode-toggle") == 4,
    "images": len(re.findall("<img[^>]+data-darkmode-src=", html)) == 3,
    "screen": "e2e-synthetic" in Session("admin").request(screen)[1],
}
sys.exit(0 if all(seen.values()) else str(seen))
