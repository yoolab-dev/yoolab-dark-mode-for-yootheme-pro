#!/usr/bin/env bash
# The browser checks on Dark Mode's own lab (tests/e2e/lab: WordPress, Joomla 6 and Joomla 5.4 with YOOtheme Pro, and
# WordPress and Joomla 6 once more on the newest PHP). Start it once with tests/e2e/lab/setup.sh; axe-core needs `npm ci`.
# Builds the plugin and installs it first. PHP must report nothing about the plugin meanwhile; on the two sites with the
# newest PHP that includes deprecations and notices.
#
# Usage: tests/e2e/run.sh [wordpress|joomla|joomla54|wordpress-php86|joomla-php85|all]
#   (default: all, at the same time; the output comes site by site)
#   PLAYWRIGHT_CLI: another program with playwright-cli's commands, for Firefox and WebKit.
#   DARKMODE_E2E_HEADED=1 opens the browser in a visible window.
# Closes only its own browser session and removes its state, files and test pages. faults.py and upgrade.sh run on their own.
set -euo pipefail
target="${1:-all}"
[[ "$target" =~ ^(wordpress|joomla|joomla54|wordpress-php86|joomla-php85|all)$ ]] || { echo "e2e: unknown target '$target'" >&2; exit 2; }

# shellcheck source=tests/e2e/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
# axe-core comes from this repository's own lockfile (npm ci); the browser checks inject it.
axe="$root/node_modules/axe-core/axe.min.js"
if [[ ! -f "$axe" ]]; then
    echo "e2e: $axe missing, run: npm ci" >&2
    exit 2
fi
# The nearest .playwright/ scopes the sessions to this repository (never shared with other projects).
mkdir -p "$root/.playwright"
cd "$root"

[[ -n "${BUILT:-}" ]] || "$root/bin/build.sh" all 0.0.0-dev >/dev/null # the sites share dist/
if [[ "$target" == all ]]; then
    side_by_side "$here/run.sh" wordpress joomla joomla54 wordpress-php86 joomla-php85
    exit
fi
cli="${PLAYWRIGHT_CLI:-$HOME/.claude/node_modules/.bin/playwright-cli}"
session="darkmode-e2e-$target"
work="$(mktemp -d)"

# Prints what the fixture script reports. WordPress' runs through wp-cli, Joomla's is plain PHP with mysqli.
fixture() { # <site> <mode>
    if [[ "$1" == wordpress* ]]; then
        compose cp "$here/fixtures.php" "$1:/var/www/html/darkmode-fixtures.php" >/dev/null 2>&1
        wp_on "$1" eval-file /var/www/html/darkmode-fixtures.php "$2" | tail -1
        compose exec -T "$1" rm -f darkmode-fixtures.php
    else
        compose cp "$here/joomla-fixtures.php" "$1:/tmp/darkmode-fixtures.php" >/dev/null 2>&1
        compose exec -T "$1" php /tmp/darkmode-fixtures.php "$2" | tail -1
        compose exec -T "$1" rm -f /tmp/darkmode-fixtures.php
    fi
}

# shellcheck disable=SC2329 # invoked by the EXIT trap below
cleanup() {
    rm -rf "${work:?}"
    (cd "$root" && "$cli" -s="$session" close >/dev/null 2>&1 || true)
    fixture "$target" cleanup >/dev/null || true
}
trap cleanup EXIT

# run <checks.js> <label> <sed-expr...>: fills placeholders, prints PASS/FAIL lines, counts failures.
run() {
    local file="$1" label="$2"
    shift 2
    local code="$work/$label.js"
    sed "$@" "$here/$file" >"$code"
    "$cli" -s="$session" --raw run-code --filename="$code" >"$work/out"
    # shellcheck disable=SC2016 # the ${...} below is JavaScript, not shell
    node -e '
      const raw = require("fs").readFileSync(process.argv[1], "utf8").trim();
      let results;
      try { results = JSON.parse(raw); if (typeof results === "string") results = JSON.parse(results); }
      catch { console.error("e2e: unexpected output:\n" + raw.slice(0, 1500)); process.exit(2); }
      let failed = 0;
      for (const r of results) {
        if (!r.pass) failed++;
        console.log(`${r.pass ? "PASS" : "FAIL"}  ${r.name}${r.detail ? "  (" + r.detail + ")" : ""}`);
      }
      console.log(`${results.length - failed}/${results.length} passed (${process.argv[2]})\n`);
      process.exit(failed ? 1 : 0);
    ' "$work/out" "$label" || failed=1
}

json_field() { node -e 'process.stdout.write(String(JSON.parse(process.argv[1])[process.argv[2]] ?? ""))' "$1" "$2"; }

# sed_value <text>: escapes text for the replacement side of s#…#…# (& means "the match" there).
sed_value() {
    local v="${1//\\/\\\\}"
    v="${v//&/\\&}"
    printf '%s' "${v//#/\\#}"
}

headed=()
[[ "${DARKMODE_E2E_HEADED:-}" == 1 ]] && headed=(--headed)
"$cli" -s="$session" open "${headed[@]}" about:blank >/dev/null

runs "$target"
since="$(log_mark "$target")"
install_zip "$target" "$root/dist/$slug-$([[ $target == wordpress* ]] && echo wordpress || echo joomla)-0.0.0-dev.zip"
switch "$target" on
sleep 3 # OPcache looks at files again every 2 s

# suite <checks.js> <site> <fixture mode or ->: loads the fixture, fills the addresses in and runs the checks.
info=''
suite() {
    local url="${base[$2]}" cms=joomla toggle='/?pagename=darkmode-e2e-toggle' name="${1%.e2e.js}"
    [[ "$3" == - ]] || info="$(fixture "$2" "$3")"
    if [[ "$2" == wordpress* ]]; then cms=wordpress; else toggle="$(json_field "$info" toggle_url)"; fi
    run "$1" "$2-${name%-joomla}" -e "s#'CMS'#'$cms'#" -e "s#BASE_URL#$url#" -e "s#http://localhost:80[89]0#$url#g" \
        -e "s#AXE_PATH#$(sed_value "$axe")#" -e "s#TOGGLE_URL#$(sed_value "$toggle")#" \
        -e "s#THEME_ID#$(json_field "$info" theme_id)#g" -e "s#SECOND_ID#$(json_field "$info" second_id)#g" \
        -e "s#EXTENSION_ID#$(json_field "$info" extension_id)#"
}

echo "##### $target"
if [[ "$target" == wordpress* ]]; then suite admin.e2e.js "$target" reset; else suite admin-joomla.e2e.js "$target" reset; fi
suite front.e2e.js "$target" synthetic
suite builder.e2e.js "$target" -
suite lightweight.e2e.js "$target" lightweight
[[ "$target" == wordpress* ]] || suite multistyle-joomla.e2e.js "$target" multistyle
suite customizer.e2e.js "$target" reset
suite generate.e2e.js "$target" reset
suite contrast.e2e.js "$target" lowcontrast
suite darkimages.e2e.js "$target" darkimages
suite header.e2e.js "$target" header
quiet="$passed"
silent "$target" "in the browser" "$since"
[[ "$passed" == "$quiet" ]] || echo "PASS  $target: PHP reported nothing about the plugin"
exit "$failed"
