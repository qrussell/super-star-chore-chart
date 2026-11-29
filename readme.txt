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
* Live sync between devices, a printable view, dark mode, and an installable home-screen app.

Family roles: whoever creates a family, or joins with the family password, is a family admin (parent). People who join through an invite link are members: they can tick boxes and edit personal tasks, but can't change the template, kids, archives, invites or the family password.

== Installation ==

1. Upload the plugin ZIP under Plugins → Add New → Upload Plugin, then activate it.
2. A "Chore Chart" page is created at /chore-chart/. You can also put `[chore_chart]` on any page.
3. Optional: Settings → Chore Chart sets the sync interval and manages families and app users.

Pretty permalinks ("Post name") are recommended so invite and password-reset links route correctly.

== Frequently Asked Questions ==

= Do family members need WordPress accounts? =

No. They create an account with their email on the chart page.

= How do I make another parent an admin? =

Have them join with the family password, or assign them as "Parent (admin)" under Settings → Chore Chart.

= Is data removed when I delete the plugin? =

Only if you tick "Delete all families, app users and chart history when the plugin is deleted" under Settings → Chore Chart.

== Changelog ==

= 2.5.0 =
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
