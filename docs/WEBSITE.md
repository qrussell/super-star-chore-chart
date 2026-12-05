# Project website

The project website is a static site in this `docs/` folder, built for GitHub Pages.
The site is served at **https://chore-chart.cielocloud.org/** (custom domain; the GitHub address
https://qrussell.github.io/super-star-chore-chart/ redirects there).

| File | What it is |
|---|---|
| `docs/index.html` | The whole page, with its CSS and JavaScript inline: hero, live demo, features, screenshots, roles, install, FAQ, theme switch and phone menu |
| `docs/site/hero.webp`, `og.jpg`, `favicon.png` | Artwork, social-share image and icon |
| `docs/images/*.png` | The screenshots, shared with the user guide |
| `docs/.nojekyll` | Tells GitHub Pages to serve the files as they are, without Jekyll |

There is no build step: edit the files and push.

## Turn on GitHub Pages (one time)

GitLab is the primary repository and push-mirrors to GitHub, so the site reaches GitHub
when this change is merged into `main` on GitLab. Then:

1. Open **https://github.com/qrussell/super-star-chore-chart/settings/pages**
   (repository **Settings → Pages**).
2. Under **Build and deployment → Source**, choose **Deploy from a branch**.
3. Under **Branch**, choose **`main`** and the folder **`/docs`**, then click **Save**.
4. Wait a minute or two. The **Actions** tab shows a *pages build and deployment* run;
   when it is green, the address appears at the top of the Pages settings page.
5. Optional: tick **Enforce HTTPS** (on by default for `github.io` addresses).

Every later push to `main` (including the mirror push from GitLab) republishes the site
automatically. Nothing needs to be changed or merged on GitHub itself, which keeps the
mirror in step.

### Custom domain

The site uses `chore-chart.cielocloud.org`:

1. At the DNS provider, a `CNAME` record for `chore-chart` points to `qrussell.github.io`.
2. **Settings → Pages → Custom domain** on GitHub is `chore-chart.cielocloud.org`, with
   **Enforce HTTPS** ticked.
3. `docs/CNAME` in GitLab holds just the domain. **Keep this file.** GitHub stores the custom
   domain in that file, and the mirror push replaces GitHub's `main` with GitLab's, so if the
   file is missing from GitLab, every merge removes the domain from the site. If you ever change
   the domain on GitHub, make the same change to `docs/CNAME` through a merge request.

## Preview locally

```sh
cd docs
python3 -m http.server 8000
# open http://localhost:8000
```

## How the dynamic parts work

Everything runs in the visitor's browser; GitHub Pages only serves files.

- **Live demo:** a copy of the chart in JavaScript, with two kids, paid and unpaid tasks,
  per-task totals, archive & new week, an earnings history with **Paid** tick boxes, and a
  *View as* switch that shows what a kid account sees. Nothing is saved.
- **Latest version:** the page asks the GitHub API for the latest release and updates the
  version labels and download buttons. If that fails, the links fall back to the
  Releases page.
- **Theme:** Auto (follows the device), Light or Dark. The header button cycles through them
  and remembers the choice in the visitor's browser. `?theme=light|dark|auto` (or
  `?igp_scheme=`) in the address overrides it. When the page is embedded in WordPress by
  Integrate GitHub Pages, the switch is hidden and the WordPress page sets the theme.
- **Header:** sticky on desktop. At 860px and narrower it scrolls away with the page and the
  section links fold into a menu button (Escape closes it).

The page follows the `github-pages-showcase` skill: CSS classes use the `sc-` prefix, links that
leave the page open with `target="_top"`, and headings set their own colours so a WordPress theme
can't override them when embedded.
- Animations are turned off for visitors who ask their device for reduced motion.
