=== Just My Website ===
Contributors: Jones E Designs
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.4.6
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A child theme for Blocksy by Creative Themes. Works best with Captain Max.

== Description ==

Just My Website is a child theme for the free Blocksy theme. Install Blocksy first.

* Login screens use your logo and Blocksy colours.
* Plugin checklist under Appearance › Just My Website, with Install and Activate buttons.
* Spam protection for forms, comments, sign-in and checkout, with no puzzles for visitors. Works with LiteSpeed Cache, and pauses itself while WP Armour is active.
* Pages whose web address starts with "preview-" stay out of search engines, the sitemap and site search.
* Modern Events Calendar follows your Blocksy colours and fonts.
* Update notices in WordPress when a new version is released.

Captain Max can look after your Just My Website site for you: https://captainmax.ai/websites/

== Credits ==

* Blocksy by Creative Themes, https://creativethemes.com/blocksy/ (GPLv2 or later), the parent theme.
* Plugin Update Checker by Jānis Elsts (MIT), in inc/vendor/plugin-update-checker.
* Theme image: original artwork for Jones E Designs.

== Changelog ==

= 1.4.6 =
* Built-in spam protection: a hidden check that real browsers pass and spam bots fail, on Fluent Forms, comments, WordPress sign-in, lost password and sign-up (including Blocksy's account pop-up), WooCommerce and UsersWP. Sign-in is checked even when the password is right. The field names and key are random for each site and work with LiteSpeed Cache, which is told never to combine, defer or delay the script. Apps using the REST API, application passwords, WP-CLI, XML-RPC, passkeys and express payment buttons are never blocked. It pauses itself while WP Armour is active.
* Appearance › Just My Website: a Spam protection box with today's and all-time blocked counts, an on/off switch, a Blocked words list, Rotate keys and Reset stats.
* REST: /v1/info includes a spam protection summary (never the keys); administrators can get new keys with POST /v1/antispam/rotate, for example after copying a site.
* Plugin checklist: WP Armour moves to the shelf, as an optional extra spam blocker for sites not using the theme's own protection. Code Snippets, PWA for WP, Blocksy Companion (Premium) and FluentHub leave the shelf; Blocksy Companion (Premium) still counts as Blocksy Companion, and Code Snippets as FluentSnippets.

= 1.4.5 =
* Full-width sections now apply only to page and post content. HTML boxes in the Blocksy header, footer and mobile menu, and post comments, keep their natural size instead of stretching across the screen.
* Plugin checklist: FluentSnippets replaces Code Snippets as the required snippet manager. Code Snippets still counts while snippets move over, and is now on the shelf.
* Plugin checklist: Fluent Boards and WP to Buffer join the shelf.

= 1.4.4 =
* The setup page (Appearance › Just My Website) shows the current theme image right after an update, instead of an old saved copy.
* Updated the image description.

= 1.4.3 =
* Section backgrounds reach both edges of the screen by default, while content stays at the page width. Works with or without alignfull, and inside a wrapper such as <main>.
* Edge to edge: tick "Edge to edge" on a page (or set the jmw_edge page meta) for content that goes all the way across; add jmw-edge to one section for the same. jmw-contained keeps a coloured box inside the page width.
* Plugin checklist: Classic Editor moves to the shelf, joined by Blocksy Companion (Premium), FluentHub, UsersWP and PWA for WP. Blocksy Companion (Premium) counts as Blocksy Companion. Required plugins can be skipped (and un-skipped); the dashboard notice only shows for required plugins that are missing and not skipped.
* New theme image.

= 1.4.2 =
* Customizer settings can be read and changed over the REST API by people who can use the Customizer, with a change history and undo.

= 1.4.1 =
* Login, lost password and new password screens use your logo and colours.
* Plugin checklist: Koko Analytics and FluentCRM added; Site Kit and UsersWP removed.
* About page: where to paste a Google Analytics ID.

= 1.4.0 =
* About page and "Works best with Captain Max".
* New theme image.
* Update notices from GitHub releases.
* GPL licence.

= 1.3.0 =
* Plugin checklist.

= 1.2.0 =
* Full-width sections now use Blocksy's own method.

= 1.1.0 =
* Modern Events Calendar matches the Blocksy colours and fonts.

= 1.0.0 =
* First version.
