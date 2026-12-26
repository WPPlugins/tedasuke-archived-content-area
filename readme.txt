=== Tedasuke Archived Content Area ===
Contributors: tedasuke
Tags: archive, archived content, accessibility, ada, title ii
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Archive old posts and pages in one area of your site, with a dated notice, a redirect from the old address, an edit lock and a fingerprint.

== Description ==

Many sites keep old content that nobody updates any more: reports, meeting notes, news from years ago. This plugin lets you mark that content as archived and keeps it in one clearly marked place, unchanged.

Archive an item from the Posts or Pages list (the Archive link under the title, or the Archive bulk action). Archived content stays public, and:

* **It moves into one archive area.** Choose a page such as "Archived content" as the archive page. Archived items move under its address, for example /2019/05/water-report/ becomes /archived-content/2019/05/water-report/. The old address sends visitors there with a permanent (301) redirect, and links, menus and the sitemap use the new address. Unarchive an item and it goes back to its own address.
* **The archive page lists it.** The archive page lists the published archived items (the newest 500) with the date each was published and the date it was archived.
* **It shows a notice.** Archived items show "Archived content" and the date they were archived above the content. You can change the text, and add an email address or a contact page for people who need the content in another format.
* **It cannot be edited.** Nobody can edit archived content, in either editor, Quick Edit or the REST API. If code or WP-CLI saves an archived post, its title, content, excerpt and slug are kept. New comments and pings are closed while an item is archived. To change archived content, unarchive it first. Archived items can still be deleted.
* **You can check that its text has not changed.** When an item is archived, the plugin saves a fingerprint (SHA-256) of its title, content and excerpt, and records who archived it. The Archived column in the list shows "Unchanged since archiving", or "Changed after archiving" if the text was changed in some other way, such as directly in the database. The settings screen shows the totals.
* **You can limit it to older content.** Optionally set a date in "Archive only content published before". Items published on or after that date cannot be archived.

The settings are under Settings → Archived Content. Archiving and unarchiving need the "edit others'" capability of the content type and permission to edit the item itself (for posts and pages: Editors and Administrators).

= Why: archived web content and ADA Title II =

In the United States, the Department of Justice's rule under Title II of the ADA requires state and local governments to make their web content meet WCAG 2.1 Level AA. Public entities with a total population of 50,000 or more must comply by April 26, 2027, and smaller ones and special district governments by April 26, 2028 (as of December 2026, after the extension published on April 20, 2026). The rule has an exception for archived web content. As ADA.gov summarizes it, content is covered by the exception only when all four of these are true:

1. It was created before the date the government must comply (or it reproduces paper documents or other media created before that date).
2. It is kept only for reference, research or recordkeeping.
3. It is kept in a special area for archived content.
4. It has not been changed since it was archived.

The U.S. Department of Health and Human Services (HHS) has a similar rule (45 CFR 84.84) under Section 504 of the Rehabilitation Act for recipients of HHS federal financial assistance, such as many hospitals, clinics and health programs. That rule also requires WCAG 2.1 Level AA. Recipients with 15 or more employees must comply by May 11, 2027, and smaller ones by May 10, 2028 (as of December 2026, after the extension published on May 11, 2026). The HHS rule's exception for archived web content (45 CFR 84.85(a); "archived web content" is defined in 45 CFR 84.10) has the same four conditions, except that condition 1 uses the date the recipient must comply instead of the date the government must comply.

This plugin helps with the parts a website can show: a special area for archived content, a notice saying it is archived and when, an optional "published before" date, and a lock and fingerprint showing its text has not changed. ADA.gov's summary of the Title II rule and its exceptions: https://www.ada.gov/resources/2024-03-08-web-rule/

**This plugin does not make any content accessible, and it is not legal advice.** Whether a piece of content may be treated as archived, and what other duties apply (for example, providing content in an accessible format on request), is for you and your legal advisers to decide. The same features are useful on any site that wants to keep old content separate and unchanged.

= Privacy =

The plugin stores, for each archived item, the time it was archived, the ID of the user who archived it and the fingerprint. It does not contact any other server and does not set cookies.

== Installation ==

1. Install and activate the plugin.
2. Create a page for the archive area, for example "Archived content", and publish it.
3. Go to Settings → Archived Content, choose that page as the archive page, and set the contact address if you want one in the notice. The archive area needs pretty permalinks (in Settings → Permalinks, anything other than "Plain" that does not start with /index.php/).
4. In the Posts or Pages list, use the Archive link or the Archive bulk action. The "Archived" view above the list shows what is archived.

== Frequently Asked Questions ==

= Does archived content disappear from my site? =

No. It stays public at its new address in the archive area, and its old address redirects there. If you choose no archive page, archived items keep their addresses but still get the notice and the lock.

= Can I edit archived content? =

Not while it is archived. Unarchive it, edit it, and archive it again if you want. Archiving it again records a new archive date and a new fingerprint.

= What does "Changed after archiving" mean? =

The title, content or excerpt is different from when the item was archived. Since the plugin blocks editing, this usually means the text was changed directly in the database or by another tool. Unarchive and archive the item again if the change was intended.

= What does the fingerprint cover? =

The title, content and excerpt as they are stored. It does not cover files in the Media Library, featured images, synced patterns, or what shortcodes and blocks pull in from elsewhere. Keep those unchanged yourself if they are part of the archived content.

= Which content types can be archived? =

Posts and pages by default. Other public content types can be turned on in the settings. Only published or private items can be archived. The front page, the posts page and the archive page itself cannot be archived.

= What happens when I delete the plugin? =

Its settings and the archived marks are removed. The posts and pages themselves are not changed, and they go back to their own addresses.

== Screenshots ==

1. An archived post with the dated notice and the contact address for another format.
2. The archive page lists the published archived items, with the date each was published and the date it was archived.
3. The Posts list. The Archived column shows when and by whom each archived item was archived, and whether its text is unchanged since archiving. An Archive or Unarchive link appears under the title.
4. The settings screen (Settings → Archived Content).

== Changelog ==

= 1.0.1 =
* On a multisite network, deleting the plugin now removes its settings and the archived marks from every site, not only from the main site.

= 1.0.0 =
* First version.
