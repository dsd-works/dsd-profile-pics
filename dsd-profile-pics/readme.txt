=== Profile Pics by DSD Works ===
Contributors: dsdworks
Tags: avatar, profile picture, gravatar, local avatars, privacy
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.2.3
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Local avatars and profile pictures without Gravatar: upload a photo, create a monogram or choose a portrait. Everything stays on your own site.

== Description ==

Profile Pics by DSD Works is a local alternative to Gravatar for WordPress. It keeps avatars and profile pictures on your own site, so nobody needs a Gravatar account to have one. People pick one of three kinds on their profile screen:

* **Upload a photo.** JPEG, PNG or WebP. Drag and zoom to crop it.
* **Create a monogram.** One to three characters, four lettering styles and any readable color pair.
* **Choose a portrait.** Illustrated portraits, searchable by description.

The preview changes as they work, and nothing is stored until they save.

= For everyone who has not chosen yet =

New users start with a monogram of their initials. You can change the default to an assigned portrait, one portrait for everyone or a neutral icon. The plugin never guesses anything about a person from their name. Guests who comment without an account get the neutral icon.

= Works with what you have =

The plugin answers WordPress's own avatar functions, so themes, comments, author boxes, user lists and the REST API show local avatars without changes. It adds no scripts or styles to the front end of your site.

= Privacy =

* No avatar request goes to Gravatar or any other outside service.
* Photos are cropped and saved again, which removes location and camera details. The original file is not kept.
* Avatars are public: anyone who can see a person's comments, posts or profile can see their avatar.
* Avatar choices are part of WordPress's personal data export and erasure tools.
* The plugin collects no usage data.

Profile Pics by DSD Works is not affiliated with or endorsed by Gravatar or Automattic.

= For developers =

* Use `get_avatar()`, `get_avatar_url()` and `get_avatar_data()` as usual.
* Shortcode: `[dsdw_avatar user="current" size="96" alt="" class=""]`. `user` is a user ID, `current` or `author`.
* Action `dsdw_avatar_changed( $user_id, $choice )` runs after an avatar is saved or reset.
* Filter `dsdw_avatar_check_files` (default `true`): return `false` when another plugin moves uploads to remote storage.

== Installation ==

1. In your dashboard, go to Plugins > Add New Plugin > Upload Plugin and choose the ZIP file.
2. Activate Profile Pics by DSD Works.
3. Go to Settings > Profile Pics by DSD Works to choose the default avatar and what people can pick.
4. Go to Users > Profile to choose your own avatar.

== Frequently Asked Questions ==

= What happens to my avatars if I deactivate the plugin? =

WordPress goes back to its usual avatars. Everything people saved stays and returns when you activate the plugin again.

= I have DSD Works Avatar Manager 1.0.0. How do I switch? =

Install and activate Profile Pics by DSD Works, then deactivate and delete DSD Works Avatar Manager. Saved avatars and settings carry over. If you turned on the option to remove data in the old plugin's settings, turn it off before you delete it.

= What happens if I delete the plugin? =

Nothing is removed unless you turn on that option in Settings > Profile Pics by DSD Works first.

= Can subscribers upload a photo? =

Yes. They can change their own avatar without access to the Media Library. You can turn photos off in the settings.

= Which letters can a monogram use? =

Latin, Greek and Cyrillic letters, numbers and common symbols. People whose names use another script start with the neutral icon and can type other characters, upload a photo or choose a portrait.

= Does it work on multisite? =

Yes. A user has a separate avatar on each site of the network.

= I still see a Gravatar image. Why? =

A theme or plugin may contain a fixed Gravatar address instead of using WordPress's avatar functions. The plugin cannot change those. WordPress's own About and Credits screens also show the pictures of WordPress contributors.

== Screenshots ==

1. Choosing a portrait on the profile screen.
2. Creating a monogram.
3. Cropping a photo.
4. Choosing what new users start with.

== Changelog ==

= 1.2.3 =
* On the settings screen, "by DSD Works" is a quarter of the size of the plugin name.

= 1.2.2 =
* New name: Profile Pics by DSD Works. It was DSD Profile Pics. Avatars and settings stay as they are.

= 1.2.1 =
* The settings screen shows the plugin name on the left and a small DSD Works credit on the right.

= 1.2.0 =
* New look for the settings screen and the avatar editor.
* The default avatar setting shows what each option looks like.
* Photos can be dropped onto the editor.

= 1.1.0 =
* New name: DSD Profile Pics. It was DSD Works Avatar Manager.
* Avatars and settings saved with 1.0.0 are kept.

= 1.0.0 =
* First release.
