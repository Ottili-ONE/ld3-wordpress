=== LD3 Connector ===
Contributors: Ottili-ONE
Tags: ld3, ottili, publishing, seo, editorial
Requires at least: 6.2
Tested up to: 7.2
Stable tag: 0.0.9
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.txt

Connects this website to LD3 by Ottili ONE: publishing, SEO data and events from LD3, and the most important LD3 controls right here in WordPress.

== Description ==

LD3 writes articles, has them reviewed and publishes them. This plugin connects your website to it.

= What you can do in WordPress =

* Follow a guided five-step setup: check the website, connect LD3, choose publishing defaults, enable integrations and verify the connection.
* Connect the website with one click. You approve it in LD3; there is no password to copy.
* Start an article: topic, project and, if you like, the pages LD3 should read first.
* See what LD3 is working on and what is waiting for you.
* Choose whether released articles arrive as drafts or go online directly, and in which category.
* Switch the autopilot of a project on and off.
* See which posts came from LD3, in the list of posts and in the editor.
* Check the connection and see what happened.
* Create an access key for LD3 Sites, which changes the pages of this website. It works next to the connection with LD3.

Reviewing and releasing an article stays in LD3.

= Plugins LD3 can work with =

* SEO: Yoast SEO, Rank Math, All in One SEO (4.9.8 or later), SEOPress, The SEO Framework (5.0 or later). LD3 fills in the title, description, focus keyword and the texts for social networks, and reads them back before it reports success.
* Events: The Events Calendar.
* Page builder: SiteOrigin Page Builder with the SiteOrigin Widgets Bundle.

Each of these bridges can be switched off. Other plugins can add their own, see docs/bridges.md.

= Security =

* LD3 signs in with a key of its own. The website stores only its hash.
* The key works for posts, pages, media, categories, tags, comments and a few site settings, and nothing else. It can never delete a post, page or picture, whatever the person who connected the website may do. Moderating comments in LD3 can move a comment to the trash.
* Every action is also checked against the WordPress permissions of that person.
* The access to LD3 is stored encrypted and never reaches the browser.
* LD3 Sites has a separate key that opens only its own routes, as the person who created it. It changes block editor and classic pages, not pages made with a page builder.
* From WordPress, LD3 only does what the person who approved the connection may do in LD3, and only while that person is signed in there.

== Installation ==

1. In WordPress, open Plugins → Add New → Upload Plugin and choose the ZIP file. To update, upload the new ZIP the same way; the connection stays.
2. Activate LD3 Connector.
3. Open LD3 in the menu and follow the setup assistant. It checks your website, connects your LD3 account, configures publishing defaults and verifies the integrations.

If your LD3 does not offer the one-click connection yet, choose "Connect with an access key" and enter the three values in LD3 under Channels → WordPress. LD3 can then publish here, but you cannot control LD3 from WordPress.

== Frequently Asked Questions ==

= Why does LD3 ask me to sign in? =

LD3 works on behalf of the person who connected the website, and only while they are signed in to LD3. Sign in there and refresh the page.

= The connection check says the sign-in header is removed. =

Some hosts drop the "Authorization" header before it reaches WordPress. Ask your host to pass it on to PHP.

= Rank Math is active, but LD3 says it shows nothing. =

Rank Math prints no SEO data until its setup assistant is finished or skipped.

= What happens to my posts when I disconnect or delete the plugin? =

Nothing. They stay as they are.

== Changelog ==

= 0.0.9 =
* New: LD3 Sites can add a published page to a menu, in classic themes and in block themes.

= 0.0.8 =
* New: LD3 Sites can build new pages and posts here. They arrive as drafts of the block editor and go online only when somebody publishes them.

= 0.0.7 =
* New: LD3 Sites can move this website with the same access key. It reads pages, posts, drafts, private pages, menus, SEO texts and redirects and changes nothing here.

= 0.0.6 =
* New: LD3 Sites can connect with its own access key. It reads pages, posts and menus, changes block editor and classic pages (WordPress keeps a revision), shows previews without saving and adds images to the media library.

= 0.0.5 =
* Alpha release of the rebuilt LD3 Connector.
* Restores AI-search answers, FAQ data, citation metadata, JSON-LD and `/llms.txt` in the new architecture.
* Rebuilt from scratch.
* New: an LD3 page in the menu to start articles, see their progress, set how LD3 publishes and switch the autopilot.
* New: one-click connection that works together with LD3. An existing connection keeps working until the new one is confirmed.
* New: bridges to other plugins can be switched off, and other plugins can add their own.
* New: German translation, connection check, notes in the list of posts, in the editor and on the dashboard.
* SEO: All in One SEO now gets the focus keyword and the social texts, too. Rank Math's unfinished setup is reported instead of saving texts nobody sees.
* Fixed: creating events, one-day events, event categories, and the texts for The SEO Framework and SEOPress.
* Security: LD3's key is limited to what LD3 needs and can no longer delete posts, pages or pictures.
* Removed: `noindex`, schema and score fields of Yoast SEO, and the routes `/site`, `/check` and `/connect`. LD3 never used them.
* Now requires WordPress 6.2.

= 0.2.0 =
* SiteOrigin Page Builder.

= 0.1.0 =
* Content discovery, SEO data, lookup of published posts and diagnostics.

== Upgrade Notice ==

= 0.0.5 =
Alpha release of the rebuilt connector. An existing connection keeps working. Connect once more to control LD3 from WordPress.
