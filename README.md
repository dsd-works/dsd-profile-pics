![Profile Pics by DSD Works](.github/banner.png)

# Profile Pics by DSD Works

A free local alternative to Gravatar for WordPress that keeps avatars and profile pictures on your own site. People upload a photo, create a monogram or choose one of twelve portraits. Nothing is requested from Gravatar or any other outside service.

New users start with a monogram of their initials, which they can change on their profile screen.

Requires WordPress 6.5 and PHP 8.1 or newer.

## Install

1. [Download the latest ZIP](https://github.com/dsd-works/dsd-profile-pics/raw/main/downloads/dsd-profile-pics.zip).
2. In your dashboard, go to Plugins > Add New Plugin > Upload Plugin, choose the ZIP and activate it.
3. Go to Settings > Profile Pics by DSD Works to choose the default avatar and what people can pick.

If you have DSD Works Avatar Manager 1.0.0, install and activate Profile Pics by DSD Works first, then deactivate and delete the old plugin. Saved avatars and settings carry over, and [readme.txt](dsd-profile-pics/readme.txt) has the details.

## What is here

- `dsd-profile-pics/`: the plugin. Its [readme.txt](dsd-profile-pics/readme.txt) covers the shortcode, action and filter for developers.
- `downloads/`: the installable ZIP
- `tests/`: tests for a disposable WordPress site, described in [tests/README.md](tests/README.md)
- `build.sh`: builds the ZIP, with `./build.sh dsd-profile-pics downloads`

## License

GPL-2.0-or-later. See [LICENSE](LICENSE). The bundled fonts are under the SIL Open Font License 1.1, and [ARTWORK.txt](dsd-profile-pics/ARTWORK.txt) says where the artwork comes from.
