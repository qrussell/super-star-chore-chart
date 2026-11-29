# ⭐ Super Star Chore Chart  
### A SaaS-Style WordPress Plugin for Family Chore Management

Super Star Chore Chart is a family‑friendly, server‑synced chore management system built as a WordPress plugin. It helps families organize daily responsibilities, track paid and unpaid tasks, and keep everyone in sync across multiple devices. 

With recent updates, it now functions as a **standalone Progressive Web App (PWA)** with isolated user accounts, meaning your family members never have to see or interact with the WordPress dashboard!

---

![The chore chart on a desktop browser](docs/images/chart.png)

🌐 **Website & live demo: [qrussell.github.io/super-star-chore-chart](https://qrussell.github.io/super-star-chore-chart/)**  
📖 **New to the app? Read the [User Guide](docs/USER_GUIDE.md).**

---

## ✨ New in Version 2.5

- **🧒 Kid accounts:** link a family member to one kid. They see and tick only their own chart.
- **👥 Family members panel:** parents change roles (admin or member), link kid accounts and remove people from **⚙ Edit Settings**.
- **💰 Earnings history:** per-kid totals across archived weeks, with **Paid** tick boxes so you know what is still owed.
- **🗓 Auto-archive:** optionally close the week and start a new one automatically every Monday morning.
- **📴 Offline viewing:** the installed app opens without a connection and shows the last saved chart.
- **🔐 Security overhaul:** signed, expiring login cookies; throttled logins, joins and resets; single-use hashed reset links; enforced admin and member roles.
- **🛡 Safe syncing:** ticking a box saves only that box, and simultaneous edits are refused instead of silently overwriting each other.
- **Friendlier screens:** in-app dialogs instead of browser pop-ups, a keyboard-friendly login, dark mode on every screen, pinch-to-zoom on phones.

<p>
  <img src="docs/images/earnings.png" alt="Earnings history" width="49%">
  <img src="docs/images/settings.png" alt="Family settings with members and auto-archive" width="40%">
</p>

---

## 👨‍👩‍👧 Core Features

### Family System & Live Sync
- Create a **family** with a shared name and password, or invite people with single-use **Invite Links**.
- All members see and update the **same chore chart**; changes appear on other devices within seconds.
- **Roles:** whoever creates the family or joins with the family password is an *admin* (parent). People who join by invite link are *members*: they tick boxes and edit personal tasks. Members can be made admins or kid accounts later.

### 🧒 Per‑Kid Chore Tabs
- Add, rename, or remove kids.
- Each kid gets their own chore list with daily checkboxes (Mon–Sun), plus personal tasks only they have.
- Per‑task totals and weekly earnings, and a clean **black‑and‑white Print Mode** for the fridge.

### 🧹 Chore Categories & Pay
Organized into groups (Personal Care, Kitchen Crew, Brain Gigs, etc.). Supports:
- **Unpaid Team Duties**
- **Paid Gigs**, paid per day or as a flat weekly rate

### 🛠️ Template, Archives & Earnings
- A shared **task template** for all kids; saving it updates every chart and keeps this week's ticks.
- **Archive & New Week** saves the week with its earnings; past weeks can be viewed, corrected or restored.
- **Earnings history** shows earned, paid out and still owed per kid.

### 📱 Progressive Web App
- Installable on iOS and Android home screens, full screen, with offline viewing.
- **Light / Dark mode** that follows the device, with a manual toggle.

<p>
  <img src="docs/images/mobile-chart.png" alt="The chart on a phone" width="30%">
  <img src="docs/images/kid-account.png" alt="A kid account on a phone" width="30%">
  <img src="docs/images/offline.png" alt="Offline banner in the installed app" width="30%">
</p>

---

## 📦 Installation

1. Download the latest plugin ZIP from the **Releases** page.  
2. In your WordPress Admin, go to **Plugins → Add New → Upload Plugin**.  
3. Upload `super-star-chore-chart.zip` and click **Install Now**, then **Activate**.  
4. A **Chore Chart** page is automatically created for you at `/chore-chart/`.  
5. Use the shortcode `[chore_chart]` on any page to render the app.

*(Note: Ensure your WordPress Permalinks are set to "Post name" for Invite Links and Password Resets to route correctly.)*

Site options live under **Settings → Chore Chart**: the sync interval, optional data removal on uninstall, and tools to manage families and app users. Auto-archive runs on WP-Cron; on low-traffic sites a real cron job calling `wp-cron.php` keeps it on time.

---

## 🧰 How to Use

1. **Create an Account:** visit the chart page and create an account with your email.
2. **Create a Family:** choose a family name and password (8+ characters).
3. **Invite Members:** tap **🔗 Invite Link** and text the link to your spouse or kids. Each link works once, for 7 days.
4. **Customize:** tap **⚙ Edit Settings** to set up the task template, turn on auto-archive and manage members and kid accounts.
5. **Track Progress:** kids tick tasks daily and earnings add up automatically.
6. **Archive:** at the end of the week, tap **🗄 Archive & New Week** (or let auto-archive do it).
7. **Pay Out:** open **💰 Earnings** and tick **Paid** as you pay each kid.

See the **[User Guide](docs/USER_GUIDE.md)** for every screen, a permissions table and troubleshooting.

---

## 🗂️ Folder Structure

```text
super-star-chore-chart/
├── super-star-chore-chart.php  # Main plugin & URL router
├── readme.txt                  # WP repository readme
├── assets/                     
│   ├── app.js                  # Frontend logic (PWA, Theme, App State)
│   ├── app.css                 # UI Styling (CSS Variables for Dark Mode)
│   ├── sw.js                   # Service worker (install + offline)
│   └── icon*.png               # PWA app icons (192, 512, maskable)
├── includes/                   
│   ├── ajax.php                # Backend endpoints (Saves, Syncs)
│   ├── auth.php                # Login cookie, throttling, reset tokens
│   ├── chart.php               # Chart validation, template merge, week dates
│   ├── db.php                  # Database tables, upgrades, data access
│   ├── login.php               # Login, register, logout, password reset
│   └── shortcode.php           # Renders the Login/App UI
├── admin/
│   └── settings.php            # WP Admin dashboard settings
├── docs/
│   ├── USER_GUIDE.md           # User guide
│   ├── index.html, site/       # Project website (GitHub Pages, see WEBSITE.md)
│   └── images/                 # Screenshots
├── tests/                      # PHPUnit tests (composer install && vendor/bin/phpunit)
└── uninstall.php               # Optional data removal on delete
```
## 🤝 Contributing

Contributions, issues, and feature requests are always welcome!

1. Fork the repository.
2. Create a feature branch (`git checkout -b feature/AmazingFeature`).
3. Run the tests: `composer install && vendor/bin/phpunit`.
4. Commit and push your branch, then open a merge request.

## 📝 License

This project is open source and available under the GPLv2 or later License.

## ❤️ Credits

Created by Quentin to help families build responsibility, independence, and teamwork through a fun, structured, and modern chore system.
