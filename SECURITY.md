# Security policy

Please report vulnerabilities **privately**, never in a public issue.

- Use this repository's private vulnerability reporting: "Security" tab, then
  "Report a vulnerability".
- No GitHub account? Write to security@yoolab.dev.
- Include the affected version, the CMS (WordPress / Joomla), the YOOtheme Pro version, and the
  steps to reproduce.

You will get an acknowledgement within 7 days. Fixes are released as patch versions and credited
unless you ask otherwise.

## Supported versions

Only the latest release gets security fixes. Update before you report, if you can.

## Scope notes

- **Network and storage:** the plugin sets no cookies. The visitor's choice is stored in `localStorage['darkmode']`,
  which counts as a functional preference. It never makes a visitor's browser contact a third party. The server makes two
  external requests: to GitHub for new versions (WordPress, copy from GitHub: twice a day at most; Joomla: through its own
  updater; the downloaded file must match the checksum of the release), and to Google Fonts when an administrator captures a
  style that uses them.
- **Capture and remove:**
  - WordPress: they require the `edit_theme_options` capability and a nonce;
  - Joomla: they run only in the administrator, through `com_ajax`, and require `core.admin` plus
    Joomla's form token. The template style id must belong to a YOOtheme Pro site style;
  - the handler only writes fixed file names (`theme.{id}.alt[.diff][.rtl].css`) into
    `wp-content/uploads/darkmode/` (Joomla: `images/darkmode/`), so no request input reaches a path.
- **Captured sheets:** before a sheet is served, the plugin checks that:
  - it starts with YOOtheme's compiled-sheet header;
  - it is at most 2 MB;
  - it contains no `</style` and no `<script`.
- **Faults:** when the plugin breaks, the page goes on in its main style. The PHP error log
  names the fault, without content or user data.
- **Inline head script:** it is a static file and contains no server-provided values.
