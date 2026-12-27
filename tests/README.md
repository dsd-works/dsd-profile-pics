Tests for a disposable WordPress site (never a live one: they create, change and delete data).

- `acceptance.py BASE_URL WP_DIR WP_COMMAND...`: storage, security, rendering, privacy and uninstall
- `browser.js BASE_URL SHOTS_DIR AXE_FILE PHOTO`: the editor in Chrome, keyboard use and accessibility
- `multisite.php`: run with `wp eval-file` on a network that has a site at /two/
- `imagelibs.py`: servers without GD (port 8091) and without any image library (8092)
