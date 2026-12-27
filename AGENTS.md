# AGENTS.md

This file provides guidance to AI coding agents (Claude Code, GitHub Copilot, and others) when working with code in
this repository. `CLAUDE.md` and `.github/copilot-instructions.md` point here so the guidance lives in one place.

## Org-wide standards

OAF keeps its shared standards in the `openaustralia/.github` repository. They are referenced here rather than
restated, because copies drift. Read them before you start. Where this file disagrees with them, they win and this file
is what needs fixing.

- [`AGENTS.md`](https://github.com/openaustralia/.github/blob/main/AGENTS.md). Its "Working as an agent in any OAF
  repository" section has two parts. "How to operate" covers scoping standing approvals and Bash allow-patterns,
  staging commits instead of making them, opening pull requests as drafts assigned to the human driving the change,
  leaving issue creation to a human unless asked, handling secrets and personal details, and not hard-wrapping pull
  request or issue bodies. "How OAF writes" covers non-partisan, Australian English, no em dashes, AI disclosure, citing
  sources and licences, and replacement code in review comments.
- [`.github/CONTRIBUTING.md`](https://github.com/openaustralia/.github/blob/main/.github/CONTRIBUTING.md). The authority
  on GitHub Flow, branch naming, pull requests, the DCO sign-off and AI disclosure. This repository has no local
  `CONTRIBUTING.md`, so that one applies in full.
- The pull request template there is inherited by this repository, so it is not found locally. Issues are disabled
  here and live in the umbrella repository, which has its own issue templates.

## What this repository is

The PHP web application behind OpenAustralia.org.au - a fork of mySociety's 2001-era TheyWorkForYou, repurposed for
Australia. PHP 8.3 (`composer.json`, `mise.toml`), MySQL 8.4, Apache, Xapian search. Most of the app is legacy
include-style PHP under `www/includes/easyparliament/` with globals and constants, plus a newer namespaced corner
(`OpenAustralia\TWFY\` maps to `www/includes/`, Eloquent models in `www/includes/Models/`). Expect 2001-era idioms;
match the file you're in, don't modernise in passing.
The exception is types: new functions and methods should declare parameter and return type hints, even in a legacy
file. Don't retrofit existing untyped code unless you're already changing its signature.

It is consumed as a git submodule of [`openaustralia/openaustralia`](https://github.com/openaustralia/openaustralia)
(the umbrella repository), which owns deployment. Sibling repos are wired in by **relative filesystem path**, not
Composer: `../phplib` (a handful of includes: auth, rabx, tracking), `../perllib` (`use lib` in
the `scripts/*.pl` cron scripts), `../openaustralia-parser` (cron scripts and the postcode
seeder), `../shlib` (shellcheck CI). Docker mounts `../phplib`; CI checks siblings out and symlinks them, matching
your branch name in the sibling repo if one exists, so a change that touches a sibling (most often `phplib`) needs a
branch of the same name there. After merging here, the umbrella repository's submodule pointer needs bumping before a
deploy picks it up.

## Laravel

Laravel 13 lives alongside the legacy pages (`docs/adr/0002-laravel-auth-replaces-homegrown-sign-in.md`,
openaustralia/openaustralia#1069): `bootstrap/app.php`, `config/`, `lang/`, `routes/` and `storage/` at the repo root,
with `www/docs` as its public folder. `init.php` boots it through `twfy_laravel()` (`www/includes/laravel.php`), which
skips Laravel's error handling and `.env` loading, turns off facade aliases, and hands Laravel the Eloquent
connection `eloquent.php` made, so both share one connection. Settings come from `conf/general` (`APP_KEY` among
them), not `.env`. Composer runs `artisan package:discover` after installing, which writes `bootstrap/cache/`.

Apache sends only Laravel's own routes to Laravel, through `www/docs/laravel.php`: `/user/login`, `/user/password...`,
`/account...`, `/mps`, `/senators`, `/mp...`, `/senator...`, `/hansard`, `/search/`, `/debates/` and `/senate/` (with `?id=`, `?d=` or `?y=`, which keeps phones off the mobile pages) and `/states...`. Production's rewrite rules are templated by Ansible in the
infrastructure repo, so a new route needs a rule there too. A legacy file that Apache already serves can hand its address to Laravel instead,
by including `laravel.php` (as `index.php`, `404.php`, `debates/index.php`, `rss/index.php` and `postal/event.php` do); its route then needs no rule.

The Representative and Senator pages (lists, profiles, and the postcode and ID lookups at `/mp/` and `/senator/`) use
controllers in `www/includes/Http/Controllers/` and Blade views that extend `layout.legacy`, which draws them between
the legacy header and footer (`Http\LegacyLayout`). `www/includes/Parliament/` holds what a profile says about a
person. Their routes skip the `web` middleware group, so reading a public page starts no session, and `Http\Visitor`
reads and keeps the visitor's electorate. The same goes for route-model binding, as Laravel keeps `SubstituteBindings` in that group: a public route that
binds a value (`Route::bind()`) adds `Http\Middleware\BindRouteParameters`, as the `/states` routes do. The old pages under `www/docs/mp*` and `www/docs/senators` are gone, as
every Apache config sends these addresses to Laravel.

The Docker `webhost` bind-mounts `bootstrap/`, `config/`, `lang/`, `routes/` and `storage/` beside `www/`: after a
branch switch that deletes and recreates one, recreate the container (`docker compose up -d --force-recreate webhost`).

Sign-in, password reset and `/account` are Laravel routes, drawn inside the legacy `$PAGE` layout. Admin pages are not
routed: each is a legacy page file in `www/docs/admin/` that calls a controller and a Blade view, so they need no Apache
or Ansible rule. Legacy pages read who is signed in through `THEUSER` and sign people in or out with
`twfy_laravel_with_session()`. Read [`docs/laravel.md`](docs/laravel.md) before changing any of these.

Features not ready for everyone sit behind a flag, built on Laravel Pennant's `features` table
(`www/includes/Features/UserFeatures.php`). A flag is off until a Superuser switches it on for the whole site on the
admin Features page (`/admin/features.php`). That page can also set it on or off for one person by email, which wins
over the site's setting until it is removed, and lists only the people who have such a setting. Read flags with
`UserFeatures`, never Pennant's `Feature::active()`: Pennant saves a value for everyone it checks. Gate a route with
the `EnsureFeatureEnabled` middleware, which answers 404, and gate legacy output with
`UserFeatures::enabledForCurrentUser()`. To launch a feature, take the check out of the code and remove the flag. Add a
feature to `UserFeatures::all()`.

## Database access

The ORM is Eloquent, from `laravel/framework` ^13. Each table has a model in `www/includes/Models/`, namespaced
`OpenAustralia\TWFY\Models` (for example `Alert`, `Member`, `Hansard`, `EmailSuppression`). A model sets `$table` and
`$primaryKey`, lists `$fillable` columns, declares `$casts` for booleans and dates, and documents its columns with
`@property` tags. Copy `Models/Alert.php` for the shape.

- New code uses these models for database access. Don't add new `parlDBQuery()` or raw SQL calls.
- If a table has no model yet, add one in `Models/` rather than falling back to raw SQL.
- When you modify code that uses `parlDBQuery()` or other raw SQL, convert that query to the ORM in the same
  change, but as its own commit. This is how the legacy calls get removed over time.
- Keep raw SQL only where Eloquent can't express the query, and say why in the commit message.

## Email domain checks

Sign-ups, alert sign-ups and email changes ask UserCheck about the email's domain and record the verdict
(`www/includes/EmailDomains/`, `email_domain_checks`). Disposable and no-mailbox domains are refused where the form is
validated, through `DomainChecks::refuse()`, which fails open and swallows every error. Stays off without
`USERCHECK_API_KEY`, and sign-up checks also need the `email-domain-checks` feature flag. Send only the domain and log nothing. A new sign-up path calls `refuse()` in its validation and
`checkSignUp()` after saving. Before changing the budget, settings, refusals or rollout, read
[`docs/email-domain-checks.md`](docs/email-domain-checks.md).

## Docker development environment

One stack, defined in `.devcontainer/compose.yaml`, serves `make`, plain `docker compose` and the dev container. `make up`
starts the app at http://localhost; `make services-up` starts MySQL and Elasticsearch only, for host-side tools. Neither
seeds data or builds the search index (`make docker-db-seed`, `make xapian-index-docker`). `make clobber` also removes
the data and prunes unused Docker images and cache machine-wide. A second checkout, such as a worktree, shares the `twfy`
containers and data unless its `.env` sets its own `COMPOSE_PROJECT_NAME`.

Read [`docs/development.md`](docs/development.md) for the other `make` targets, `conf/general`, and port clashes.

## Commands

```
make help                 # target list
make lint                 # php -l and perl -c sweeps
make pint                 # Pint (laravel preset, pint.json) on the PHP files changed since origin/main
make pint-fix             # the same, fixing them
make qlty                 # the Qlty checks a pull request gets
make test                 # pest unit tests (*Test.php)
make test-all             # pest including *IntegrationTest.php - needs the docker MySQL up
make docker-test          # all of pest in the webhost container, against a migrated test_twfy (not the dev database),
                          # with the stack's Elasticsearch, so the usage export specs run
make test-coverage-docker # tests with coverage inside docker
make docker-dump-schema   # regenerate db/schema.sql after migrating
```

CI (`.github/workflows/php.yml`) runs lint + Pint + `composer audit`, then the `PHPUnit` and `Pest` suites as separate
jobs against MySQL 8.4. A **coverage** job then merges their coverage (`phpcov`) and uploads it to Qlty, except on
Dependabot PRs. A PR from a fork gets no secrets, so the job keeps the coverage instead, and `qlty-fork.yml` uploads it
once someone approves the run in the `qlty-fork-upload` environment. A **schema-check** job
migrates a fresh database and diffs the dump against `db/schema.sql`.
`perl.yml` and `shellcheck.yml` lint the Perl and cron-shell scripts against the sibling checkouts.

## Gotchas

- **Lint after every edit.** Run `php -l` on each PHP file you change, straight after changing it, and `make pint`
  before you push. Pint checks every PHP file a branch changes, as a whole file, so the first change to an old file
  brings the rest of it to the laravel preset too: run `make pint-fix` and stage that reformatting as its own commit.
- **Migrations are dual-tracked.** After any Phinx migration, `db/schema.sql` must be regenerated
  (`make docker-dump-schema`) and committed, or the schema-check CI job fails. `make docker-db-migrate` does this
  for you. Keep MySQL pinned at 8.4 everywhere - `mysqldump` output is version-sensitive and drift shows up as
  spurious schema diffs.
- **Three sets of DB credentials** exist (`conf/general-example.local-dev`, `.devcontainer/compose.yaml`,
  `conf/general-docker`); the `docker-*` targets pass `DB_*` env vars so migrations work regardless, but don't
  "unify" them.
- **`INSTALL.txt` is mostly 2008-vintage** (PHP 4, Apache 1.3); only its Phinx section is current. Its one live
  warning: `db/schema.sql` is history captured by the initial migration - never import it directly.
- `_mysqldata/` and `_xapiandb/` are live Docker volume data on the host, gitignored - don't clean them out to fix
  a problem. Xapian search is only active when `XAPIANDB` is non-empty in `conf/general` (the local-dev example
  leaves it off, falling back to MySQL search).
- Tests are mid-move from PHPUnit classes to Pest specs (openaustralia/openaustralia#1049). **Write every new test as a
  Pest spec, never a new PHPUnit class.** Specs go in `tests/Pest/`, in Laravel's layout for new work: `Feature/`
  for controllers and Blade views (`ViewTestCase` gives `$this->view('admin.alerts', $data)->assertSee()`), `Support/`
  for helpers
  and follow [betterspecs.org](https://betterspecs.org): `describe()` per function, `when`/`with`/`without` contexts,
  descriptions under 40 characters, one `expect()` per `it()`, datasets for repeated cases. Everything else under
  `tests/` is a PHPUnit class. Run everything with `./vendor/bin/pest`; a bare `phpunit` refuses to load the specs,
  but `phpunit --testsuite=PHPUnit` works and CI uses it.
- Keep one test class per file. With several, PHPUnit and Pest each run a different one and skip the rest silently.
- Tests: `*Test.php` are unit tests, `*IntegrationTest.php` need the database; `tests/bootstrap.php` wraps each
  test in mysqli and Eloquent transactions rolled back in `tearDown`, and defines the constants the legacy code
  expects. Seeders are idempotent and `SEEDER=<Name>` runs one.
- `tests/Pest/UsageStatsElasticsearchIntegrationTest.php` sends rows to a real Elasticsearch 7.17 at
  `ELASTICSEARCH_TEST_URL`, which `make test-all` points at the stack's own and CI at a service container. Without it
  the specs skip locally and fail when `CI` is set. Each test writes to its own `oa-*-spec<random>-*` indices and
  deletes them afterwards. `UsageStatsExporterIntegrationTest.php` covers the same code against a fake.
- `tests/Pest/Xml2dbIntegrationTest.php` runs every spec against both loaders, `scripts/xml2db.pl` (Perl) and
  `scripts/importxml.php` (PHP, classes in `www/includes/XmlImport/`), as subprocesses with invented XML. A final spec
  loads each scenario with both and requires the same rows. The loaders commit on their own connection, so the specs
  cannot use the transactional case: they empty the tables the loaders write before and after each test, and only
  run when `DB_NAME` contains "test". The PHP loader's coverage comes from `tests/Pest/Support/subprocess-coverage.php`,
  which `Xml2dbRunner` prepends when `SUBPROCESS_COVERAGE_DIR` is set (CI sets it); it writes `.cov` files that
  `phpcov merge` combines with the parent's. Perl needs `perllib` beside the repo and the modules `DBD::mysql`, `XML::Twig`
  and `HTML::Entities`; without them the specs skip locally and fail when `CI` is set.
- `scripts/xml2db.pl` and `scripts/importxml.php` carry on after a day fails: each records the error in `import_errors`
  (source `loader`), loads the next day, and exits 1 at the end. A day that loads clears its own earlier loader errors.
  The Perl loader's `--recent` doesn't move a house's `xml2db-lastload` marker past a failed day in that house; the other house's marker still moves. The parser records its own
  errors (source `parser`) through `scripts/record-import-error.php` and `scripts/record-import-success.php`, and the
  admin proof report counts the days with errors. Each stage clears only its own rows.
- Psalm is configured (`psalm.xml`) but nothing runs it; Pint's laravel preset is the enforced style gate. It replaced
  phpcs with the Drupal standard, so most old files are still in that style until someone changes them.

## Agent skills

Configuration the engineering skills read. These files describe how this repo works; edit them directly rather
than re-running the setup skill.

### Issue tracker

Issues live as GitHub issues in the umbrella repo, `openaustralia/openaustralia` — issues are disabled on this
repo. Driven by the `gh` CLI with `-R openaustralia/openaustralia`. See `docs/agents/issue-tracker.md`.

### Triage labels

The default five-label vocabulary: `needs-triage`, `needs-info`, `ready-for-agent`, `ready-for-human`, `wontfix`.
See `docs/agents/triage-labels.md`.

### Domain docs

Single-context: one `GLOSSARY.md` and one `docs/adr/` at the root, both created lazily. See `docs/agents/domain.md`.
