# Contributing to Super Star Chore Chart

Thanks for helping make the chore chart better. Bug reports, ideas and code are all welcome.

## Where things happen

The code is developed in a private GitLab repository. This GitHub repository is an
automatic mirror of it: `main` and the release tags are copied here after every change.

- **Issues:** open them here on GitHub. Use the bug report or feature request form.
- **Pull requests:** welcome here too, but they can't be merged on GitHub, because the
  mirror would overwrite them. Instead, an accepted pull request is applied in the main
  repository with you credited as the author, and arrives here with the next mirror push.
  The pull request is then closed with a link to the commit.
- **Security problems:** please don't open a public issue. See [SECURITY.md](SECURITY.md).

## Before you start

For anything bigger than a small fix, open an issue first so we can agree on the approach.

## Setting up

You need PHP 7.4 or later and [Composer](https://getcomposer.org/).

```sh
composer install
composer test        # PHPUnit tests
composer lint        # PHP_CodeSniffer rules in phpcs.xml.dist
```

To try the plugin, copy or symlink the folder into a WordPress site's
`wp-content/plugins/` (WordPress 6.4 or later) and activate it. The chart appears on the
**Chore Chart** page and wherever the `[chore_chart]` shortcode is used.

## Guidelines

- Keep the plugin dependency-free at runtime: plain PHP and vanilla JavaScript, no build step.
- Escape output, check nonces and capabilities, and use `$wpdb->prepare()` for queries.
- Keep the app working on phones, in dark mode and when installed as a home-screen app.
- Add or update a test in `tests/` when you change chart, login or data logic.
- Write commit messages in the imperative, in sentence case ("Fix earnings total for flat-rate gigs").
- Note user-facing changes for the changelog in your pull request description.

By contributing, you agree that your work is licensed under the
[GPLv2 or later](https://www.gnu.org/licenses/gpl-2.0.html), like the rest of the plugin.
