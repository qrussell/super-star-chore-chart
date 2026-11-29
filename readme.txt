=== Super Star Chore Chart ===
Contributors: qrussell
Tags: chores, family, chore chart, allowance, pwa
Requires at least: 6.4
Tested up to: 7.0
Requires PHP: 7.4
Stable tag: 2.5.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A secure, mobile-first app experience that transforms your WordPress site into a private organization hub for managing and paying out tasks for families and small groups.

== Description ==

Super Star Chore Chart adds a family chore chart to any page with the `[chore_chart]` shortcode.

* Email accounts for family members, separate from WordPress users.
* Families with a shared password, plus single-use invite links.
* A chart per kid with daily checkboxes, paid and unpaid tasks, and weekly earnings.
* A shared task template, personal tasks per kid, and weekly archives.
* Live sync between devices, a printable view, dark mode, and an installable home-screen app that works offline.
* Kid accounts that see and tick only their own chart.
* Earnings history with "Paid" marks, so you know what each kid is still owed.
* Optional automatic archiving every Monday morning.

A full user guide with screenshots is in docs/USER_GUIDE.md.

Family roles: whoever creates a family, or joins with the family password, is a family admin (parent). People who join through an invite link are members: they can tick boxes and edit personal tasks, but can't change the template, kids, archives, invites or the family password. Admins can change roles, link a member to one kid as a kid account, and remove members under Edit Settings.

== Installation ==

1. Upload the plugin ZIP under Plugins → Add New → Upload Plugin, then activate it.
2. A "Chore Chart" page is created at /chore-chart/. You can also put `[chore_chart]` on any page.
3. Optional: Settings → Chore Chart sets the sync interval and manages families and app users.

Pretty permalinks ("Post name") are recommended so invite and password-reset links route correctly.

== Frequently Asked Questions ==

= Do family members need WordPress accounts? =

No. They create an account with their email on the chart page.

= How do I make another parent an admin? =

In the app, open Edit Settings and set their role to "Admin (parent)". You can also have them join with the family password, or assign them under Settings → Chore Chart.

= Can my child have their own login? =

Yes. Send them an invite link, then in Edit Settings → Family members pick their name under "Kid account for". They will see and tick only their own chart.

= Why didn't the week archive itself on Monday? =

Auto-archive is off by default; turn it on in Edit Settings. It runs on WP-Cron, which needs a site visit to trigger; on quiet sites set up a real cron job for wp-cron.php.

= Is data removed when I delete the plugin? =

Only if you tick "Delete all families, app users and chart history when the plugin is deleted" under Settings → Chore Chart.

== Screenshots ==

1. A kid's chart with paid and unpaid tasks and weekly earnings.
2. Edit mode: personal tasks, reordering and kid names.
3. Family settings: password, auto-archive, members and kid accounts.
4. Earnings history with Paid marks.
5. A kid account on a phone.
6. Settings → Chore Chart in WordPress admin.

== Changelog ==

= 2.5.0 =
* New: kid accounts. Link a member to one kid and they see and tick only that kid's chart.
* New: Family members panel in Edit Settings to change roles, link kid accounts and remove members.
* New: Earnings history with per-kid earned, paid out and still owed, and Paid marks per week.
* New: optional automatic archiving early every Monday morning.
* New: the installed app opens offline and shows the last saved chart.
* New: guests who joined by invite link can add their email to keep their account.
* New: in-app dialogs replace browser pop-ups; login and reset forms submit with Enter; dark mode on the login screens; pinch-to-zoom allowed.
* New: home-screen icons in all required sizes; the service worker now covers the whole chart page.
* New: user guide with screenshots (docs/USER_GUIDE.md).
* Faster: ticking a box saves only that box; past weeks load on demand.
* Security: the page no longer exposes the user's password hash or reset token.
* Security: limits on failed logins, family joins, registrations and reset requests. New family passwords need 8+ characters.
* Security: login cookies expire, are signed with the password hash (a password change signs out other devices) and use SameSite=Lax. Everyone is asked to log in once after updating.
* Security: password-reset links are single use and expire after 1 hour; only a hash of the token is stored.
* Security: family admin and member roles are enforced. Existing members become admins, so nothing changes for current families.
* Fix: invite links now log new guests in and add already-logged-in users to the family.
* Fix: "Save & Log In" after a password reset logs you in, and passwords with special characters work.
* Fix: personal tasks were lost in new families after editing the template or archiving a week. Existing families are repaired on update.
* Fix: two people ticking boxes at once no longer overwrite each other; conflicting edits are refused instead of lost.
* Fix: "Restore as Live Week" archives the current week instead of losing it.
* Fix: a double tap on Archive no longer archives twice; a family that skipped weeks lands on the current week.
* Fix: weeks start on Monday in the site's time zone instead of UTC.
* Chart page is excluded from page caches; saved chart data is validated.
* Database changes are applied automatically after an update.
* New uninstall option to remove all plugin data.

= 2.4.8 =
* Added the GitHub update checker.
