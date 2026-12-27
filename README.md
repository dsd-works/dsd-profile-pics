# DSD Works Avatar Manager

A free WordPress plugin that keeps every avatar on your own site. People upload a photo, create a monogram or choose one of twelve portraits. Nothing is requested from Gravatar or any other outside service.

New users start with a monogram of their initials, which they can change on their profile screen.

Requires WordPress 6.5 and PHP 8.1 or newer.

## Install

Build the ZIP, then upload it in your dashboard under Plugins > Add New Plugin > Upload Plugin:

```sh
mkdir -p dist
./build.sh dsd-works-avatar-manager dist
```

Default avatars and what people can pick are under Settings > Avatar Manager. Full details, including the shortcode, action and filter for developers, are in [readme.txt](dsd-works-avatar-manager/readme.txt).

## What is here

- `dsd-works-avatar-manager/`: the plugin
- `tests/`: tests for a disposable WordPress site, described in [tests/README.md](tests/README.md)
- `build.sh`: builds the installable ZIP

## License

GPL-2.0-or-later. See [LICENSE](LICENSE). The bundled monogram fonts are under the SIL Open Font License 1.1, and [ARTWORK.txt](dsd-works-avatar-manager/ARTWORK.txt) says where the artwork comes from.
