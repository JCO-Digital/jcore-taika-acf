=== JCORE Taika ACF ===
Contributors: jcodigital
Tags: jcore
Requires at least: 6.9
Tested up to: 7.1
Requires PHP: 8.2
Stable tag: 0.3.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Lets Taika's AI assistants read and edit Advanced Custom Fields on posts and pages.

== Description ==

An add-on for JCORE Taika. It lets the people who edit this site read and change the custom fields (Advanced Custom Fields) of posts and pages from an AI assistant, as their own WordPress user and within what their role allows.

Needs JCORE Taika and Advanced Custom Fields (or ACF Pro). J&Co Digital turns the custom field tools on for your site.

= Features =

* **Read** the custom fields of posts, pages and other content types Taika works on.
* **Edit** text, choices, numbers, dates, images and links in drafts. Repeaters and other complex fields are left alone.
* **Publish** field changes on live content as a separate step that the assistant asks you to confirm.
* **Safe edits** – a change is refused if someone else changed the post or its fields in the meantime, or has it open in the editor.
* **Automatic updates** – through the J&Co Digital update service.

= External services =

The plugin checks for updates against `https://update.jcore.fi`, operated by J&Co Digital Oy. It sends the plugin slug and the installed version, and the site URL as the request's origin. No visitor or content data is involved.

= Source code =

The readable source of the built assets is published at https://github.com/JCO-Digital/jcore-taika-acf.

== Installation ==

1. Upload the `jcore-taika-acf` folder to `/wp-content/plugins/`, or install the zip from the Plugins screen.
2. Activate the plugin.

== Changelog ==

= 0.3.0 (2026-11-03) =

* Feature: abilities - publish the custom field tools with each release

= v0.2.0 (2026-11-02) =

* Feature: abilities - read and edit ACF fields through Taika
* Fix: ci - install jcore-taika for Plugin Check from its GitHub release
* Maintenance: ci - ignore Plugin Check's warning about Requires Plugins
