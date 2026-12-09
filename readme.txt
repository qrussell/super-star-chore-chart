=== Super Star Chore Chart ===
Contributors: qrussell
Tags: chores, family, chore chart, allowance, pwa
Requires at least: 6.4
Tested up to: 7.0
Requires PHP: 7.4
Stable tag: 2.6.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A private, mobile-first chore chart for families: daily tasks, allowance earnings and kid accounts on your own WordPress site.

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
* Optional "Sign in with Google" for parents, using your own Google OAuth client.

A full user guide with screenshots is at https://github.com/qrussell/super-star-chore-chart/blob/main/docs/USER_GUIDE.md. Website: https://chore-chart.cielocloud.org/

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

= Can parents sign in with Google? =

Yes, if you turn it on. It is off by default. Under Settings → Chore Chart → Sign in with Google (parents), follow the steps to create your own OAuth client in Google Cloud Console, add the redirect address shown there, then paste the client ID and secret and tick the box. The login card then shows a "Sign in with Google" button. It logs in the existing Chore Chart account with the same (verified) email; it never creates accounts. Kid accounts and guest accounts keep using email and password. Your site needs https.

= Is data removed when I delete the plugin? =

Only if you tick "Delete all families, app users and chart history when the plugin is deleted" under Settings → Chore Chart.

== External services ==

= Plugin updates from GitHub =

The plugin checks for new versions on GitHub, in the public repository https://github.com/qrussell/super-star-chore-chart, when WordPress checks for updates (about twice a day) and when you open Dashboard → Updates. It asks the GitHub API for the latest release and, when you update, downloads super-star-chore-chart.zip from that release. When an administrator opens View details for the plugin, it also loads this readme and the screenshots, banner and icon from raw.githubusercontent.com. Only the request itself is sent, with your server's (or the administrator's browser's) IP address and, as for any request WordPress makes, your WordPress version and site address. GitHub Terms of Service: https://docs.github.com/en/site-policy/github-terms/github-terms-of-service. GitHub Privacy Statement: https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement.

= Sign in with Google (optional, off by default) =

Only when a site administrator turns it on and enters their own Google OAuth client. When a parent taps "Sign in with Google", their browser goes to Google's sign-in page (accounts.google.com), and Google sends them back with a one-time code. Your server then sends that code, your client ID and secret to Google (oauth2.googleapis.com) and gets back the parent's email address and whether Google has verified it. Nothing else is asked for, and nothing about the family or chart is sent to Google. Google Terms of Service: https://policies.google.com/terms. Google Privacy Policy: https://policies.google.com/privacy.

No family, chart or user data is ever sent anywhere.

== Screenshots ==

1. A kid's chart with paid and unpaid tasks and weekly earnings.
2. Edit mode: personal tasks, reordering and kid names.
3. Family settings: password, auto-archive, members and kid accounts.
4. Earnings history with Paid marks.
5. A kid account on a phone.
6. Settings → Chore Chart in WordPress admin.

== Changelog ==

= 2.6.0 =
* Feature: optional "Sign in with Google" for parents, off by default; the site owner enters their own Google OAuth client under Settings → Chore Chart.
* Fix: the loading spinner animates again and the stylesheet's rules no longer sit inside the page body rule.

= 2.5.3 =
* Feature: tick chores while offline; ticks are kept on the device and sent when the connection comes back.
* Feature: ticks that arrive after their week was archived wait as unsynced changes for a parent to apply or discard in View Past Weeks.
* Fix: the plugins list shows the author as Cielo Cloud Plugins.

= 2.5.2 =
* Fix: the plugins list shows the plugin as By cielocloud plugins.

= 2.5.1 =
* Feature: Plugins → View details shows the full listing: Description, Installation, FAQ, Screenshots and Changelog tabs, with the banner and icon.

= 2.5.0 =
* Feature: kid accounts, so a family member sees and ticks only their own chart.
* Feature: Family members panel to change roles, link kid accounts and remove members.
* Feature: earnings history with earned, paid out and still owed per kid.
* Feature: optional automatic archiving every Monday morning.
* Feature: the installed app works offline; guests can add an email to keep their account.
* Feature: in-app dialogs, Enter to submit, dark-mode login screens, pinch-to-zoom, full icon set and a user guide.
* Feature: faster saving and on-demand loading of past weeks.
* Security: password hashes and reset tokens are no longer exposed; limits on failed logins, joins, registrations and resets.
* Security: signed, expiring login cookies; single-use reset links that expire after 1 hour; family roles enforced.
* Fix: invite links, logging in after a password reset, lost personal tasks, two people ticking at once, Restore as Live Week, double Archive, and Monday week starts in the site's time zone.
* Under the hood: chart page excluded from page caches, automatic database updates, and an uninstall option to remove all data.
* Upgrading: everyone logs in once after updating; existing family members become admins.

= 2.4.8 =
* Added the GitHub update checker.
