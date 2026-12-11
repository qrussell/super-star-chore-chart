# Tests

| Suite | Where | What it checks | Run it |
|---|---|---|---|
| Unit | `tests/*Test.php` | The pure parts, with small WordPress stand-ins: chart merging and sanitizing, weeks, earnings, ticks, unsynced changes, the Google token check, View details. | `composer test` |
| Integration | `tests/Integration/` | The plugin inside a real WordPress with a real database: its tables, activation, the `[chore_chart]` page and its assets, the full-width template, uninstall, and the same under Divi 4 and Divi 5. | `composer test:integration` |

GitLab CI runs both on every merge request, on `main` and before a release.

## Integration tests

They use WordPress's own test suite ([wp-phpunit/wp-phpunit](https://github.com/wp-phpunit/wp-phpunit),
with WordPress from [johnpbloch/wordpress-core](https://github.com/johnpbloch/wordpress-core)),
which `composer install` installs. They need an empty MySQL or MariaDB database, **which the tests wipe**:

```sh
docker run -d --name sscc-db -p 3306:3306 -e MARIADB_ROOT_PASSWORD=root -e MARIADB_DATABASE=wordpress_test mariadb:11
WP_TESTS_DB_PASS=root composer test:integration
```

`WP_TESTS_DB_HOST` (default `127.0.0.1`), `WP_TESTS_DB_NAME` (`wordpress_test`), `WP_TESTS_DB_USER`
(`root`) and `WP_TESTS_DB_PASS` (empty) choose the database. No test reaches the internet.

## Divi 4 and Divi 5

Divi is a paid theme, so it is kept out of this repository (which mirrors to public GitHub), in the
private GitLab project [lab/wp-test-fixtures](https://gitlab.cielocloud.dev/lab/wp-test-fixtures) as
`themes/divi4/Divi.zip` and `themes/divi5/Divi.zip`. The GitLab job `integration-divi` clones it with
its own job token (this project is on that project's CI/CD job token allowlist, so no token is
stored), installs each Divi into the test WordPress and runs the whole integration suite with it
active, once per version, including `tests/Integration/DiviTest.php`: the chart in a Divi Text or
Code module (Divi 4 layout), in a Divi 5 Text module, and the full-width template with Divi's header.
To test a newer Divi, replace the zip in that project. Never commit Divi files here.

To run it locally, unzip Divi into `vendor/johnpbloch/wordpress-core/wp-content/themes/` and run
`SSCC_TEST_THEME=Divi composer test:integration`. Without Divi, `DiviTest` is skipped.
