Tests for a disposable WordPress site (never a live one: they create, change and delete data).

- `acceptance.py BASE_URL WP_DIR WP_COMMAND...`: storage, security, rendering, privacy and uninstall
- `browser.js BASE_URL SHOTS_DIR AXE_FILE PHOTO`: the editor in Chrome, keyboard use and accessibility
- `settings.js BASE_URL SHOTS_DIR AXE_FILE`: the settings screen in Chrome
- `multisite.php`: run with `wp eval-file` on a network that has a site at /two/
- `upgrade.js BASE_URL OLD_ZIP NEW_ZIP PHOTO [old-first]`: replaces DSD Works Avatar Manager 1.0.0 through the dashboard
- `listing-images.js PLUGIN_DIR LOGO FRAUNCES INTER PHOTO_1 PHOTO_2 OUT_DIR`: draws the icon and banner (not a test). The photos are square JPEGs. The current ones are cropped from Pexels photos 4939701 and 8463168, under the Pexels license, not the GPL; use GPL-compatible ones for the WordPress.org listing
- `imagelibs.py`: servers without GD (port 8091) and without any image library (8092)
