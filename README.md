# They Work For You (aussie rules)

This is a fork of a 2001-ish era PHP app from MySociety in the UK, repurposed for Australia. This is the software running on https://openaustralia.org.au

## Only the House of Representatives and the Senate are real

The original UK app covered several legislatures - the House of Commons, the House of Lords, the
Scottish Parliament, the Northern Ireland Assembly, Westminster Hall, Public Bill Committees. In
this fork's code, "Lords" was renamed to "Senate" (that's expected - not a bug), and House of
Commons became House of Representatives, but the other legislatures were never repurposed: this
site has never populated Westminster Hall, Written Answers ("Wrans"), Written Ministerial
Statements, the Northern Ireland Assembly, or the Scottish Parliament (debates or written
answers) with real data, and never will.

Code for all of those is still in the tree (`dbtypes.php`'s majors 2-8/104, the
`www/docs/{whall,wrans,wms,ni,sp,spwrans,pbc}/` routers, matching sidebars, and most of
`hansardlist.php`'s list classes) - it's dead weight from the fork, not a feature anyone should
build on. Treat it as such: don't invest effort maintaining it, and prefer removing it outright
over updating it whenever a change already touches it. See
[openaustralia/openaustralia#945](https://github.com/openaustralia/openaustralia/issues/945) for
the tracked removal.

## What is OpenAustralia.org.au ?

OpenAustralia.org.au is a website run by the non-partisan charity, OpenAustralia Foundation, which makes Australian government and parliamentary information easily accessible to the public through tools such as searching Hansard (parliamentary debates) and tracking politicians' voting records. The site aims to increase transparency and civic engagement in Australian democracy. It provides platforms to easily follow what MPs and Senators say and do, and tracks their registers of interests.

 ## What is this data?

Everything elected politicians say in Australia's Senate and Parliament is recorded in Australia's Official Hansard. This documentation is obtained using scapers (see https://github.com/openaustralia/openaustralia-parser/ )
and displayed on openaustralia.org.au. 

## data feeds

Data is also provided for public use at http://data.openaustralia.org.au/

TheyVoteForYou.org.au is one of the users of this data. 

## Development


### Installing php

Use `mise install` to install php. 

You may need to:
```bash
sudo apt update
sudo apt install plocate
# If you have many millions of files, the indexer may take a while.
# You can either wait or kill the indexer holding up apt install (which will complete the install),
# add exclusions to /etc/updatedb.conf and rerun.
sudo apt install re2c bison autoconf build-essential libxml2-dev libssl-dev libcurl4-openssl-dev libpng-dev libjpeg-dev libonig-dev libzip-dev
sudo apt-get install libgd-dev
```

### Installing composer managed and script dependencies

PHP (Composer) dependencies are installed into `./vendor`. Most other
targets (tests, migrations, lint) depend on this having been done:

```bash
make dependencies      # composer install only
# or
make install           # composer install + compile scripts/run-with-lockfile
```

Re-run `make dependencies` after pulling changes that touch `composer.json`
or `composer.lock`.

### Running the checks git does

```bash
make lint-ci | grep -v "No syntax errors detected in" # ignore all the "its ok" messages
make pint
composer validate
```

### Updating formatting

Pint checks the PHP files your branch changes. To fix the style it complains about:

```bash
make pint-fix
```

## Running the app locally

The easiest way to run the whole stack (Apache + PHP + MySQL) is via Docker.

### First-time setup

From a fresh checkout, with `phplib` and `openaustralia-parser` cloned alongside this repo:

```bash
make up                  # build, install dependencies, migrate, then start the site at http://localhost
make docker-db-seed      # load sample dev data (members, hansard, postcodes, ...)
make xapian-index-docker # build the Xapian search index
```

The first `make up` takes a while, as the image builds Xapian's PHP bindings from source. Or open the repo as a dev
container, which runs the same stack. `make` lists the other targets, such as `make status`, `make down`,
`make clean` and `make clobber`. If a port is already in use, or you run more than one worktree at once, see
[Port clashes](docs/development.md#port-clashes) in docs/development.md.

For host-side tools such as pest and phinx, also run `cp conf/general-example.local-dev conf/general` and
`make dependencies`.

`make docker-db-seed` runs every seeder in `db/seeds/`. To load just one,
pass `SEEDER=<Name>`, e.g. `make docker-db-seed SEEDER=PostcodeLookupSeeder`.
Seeders are idempotent — they skip any table that already has rows — so
re-running is safe. `PostcodeLookupSeeder` reads a fixture from the
sibling `../openaustralia-parser` checkout, so make sure that repo is
cloned next to this one.

### If the app won't start

Startup fails loudly on purpose, so a broken setup gets noticed instead of hiding behind a container that looks fine.
If setup fails, the `webhost` container stops. If it takes longer than `START_LIMIT` (5 minutes here, set in
`.devcontainer/compose.yaml`), the container is marked unhealthy, though setup carries on in the background. Either way
`make up` reports the failure, and the dev container shows an error instead of opening.

To fix it:

1. `make status` shows which container stopped or is unhealthy, and `make logs SERVICE=webhost` shows why.
2. `make shell` opens a shell in a fresh `webhost` container even when it has stopped, so you can rerun the setup by hand
   and fix the problem.
3. `make up`, or reopen the dev container, to start again.

On a slow machine, a longer limit can go in `.env`, for example `START_LIMIT=20m`.

### Day-to-day

`make up` applies any new migrations each time it starts the site. `make down`
stops everything and keeps the database; `make clean` also forces a rebuild, still keeping it; `make clobber`
deletes it too and prunes unused Docker images machine-wide.

### Homepage screenshots with Playwright

Playwright captures the homepage at desktop and mobile sizes. The local run compares
the screenshots with the committed baselines in `playwright/__screenshots__/`:

```bash
npm ci                                      # install npm dependencies
npx playwright install chromium             # install the test browser
npm run test:visual                         # compare desktop/mobile screenshots
```

The application must be running at <http://localhost> before starting the tests.
To intentionally update the baselines after reviewing a visual change:

```bash
make playwright-update
```

This regenerates both the desktop and mobile homepage screenshots.

GitHub Actions runs the same tests against its own fresh database. Because homepage
content is data-dependent, CI checks that the page and search hero render, captures
the desktop/mobile screenshots, and uploads them as the `homepage-screenshots`
artifact rather than comparing them with local data baselines.

### Percy screenshots

On each pull request, GitHub Actions loads the sample data from `db/seeds/` and sends the pages
listed in `percy-snapshots.yml` to [Percy](https://percy.io), which shows how they differ from
`main`. To cover another page, add it to that file. Pull requests from forks and Dependabot
skip this job, because they can't read the `PERCY_TOKEN` secret.

### MySQL version

We run **MySQL 8.4** in production. The `mysql:8.4`
image is pinned in [`.devcontainer/compose.yaml`](.devcontainer/compose.yaml) and in the
GitHub Actions workflow (`.github/workflows/php.yml`) so local
development, CI and production stay aligned. Schema dumps from
`mysqldump` are sensitive to the server version, so keep these in sync —
bumping one without the others will cause spurious `db/schema.sql` diffs
in the `schema-check` CI job.

## Database migrations

We use [Phinx](https://book.cakephp.org/phinx/0/en/index.html) to manage
schema changes. Migration files live in `db/migrations/` and the canonical
schema is checked in at `db/schema.sql`.

### Adding a new migration

Create a new migration file (timestamped) and edit it:

```bash
docker compose run --rm -v $(pwd):/app -w /app webhost \
    ./vendor/bin/phinx create AddSomethingDescriptive -c phinx.php
```

Implement `change()` (or `up()`/`down()`) in the generated file under
`db/migrations/`.

### Running migrations

```bash
make docker-db-migrate                       # apply all pending migrations
make docker-db-migrate-down                  # roll back the most recent migration
make docker-db-migrate-down MIGRATION_TARGET=20260530000000   # roll back to a specific version
```

### Updating the checked-in schema

After adding (or rolling back) a migration, dump the resulting schema and
commit it alongside the migration file so reviewers can see the net effect
and fresh checkouts don't need to replay history:

```bash
make docker-dump-schema          # writes db/schema.sql
git add db/migrations/<your_new_migration>.php db/schema.sql
```

## Testing

### Running the tests

Unit tests run without a database:

```bash
make test
./vendor/bin/pest tests/
```

To run tests with database integration on the host, start MySQL and Elasticsearch and migrate the test database first:

```bash
make services-up
make docker-test-db-migrate
make test-all
```

### Running tests in Docker (simplest method)

To run all tests inside Docker, with coverage and no host PHP extensions needed:

```bash
make test-coverage-docker
```

This starts the stack, migrates the test database and runs every test, including the database integration tests.

### Running tests with coverage on the host

To generate code coverage reports on the host (requires Xdebug or PCOV), start MySQL and migrate the test database as
above, then run:

```bash
make test-coverage
```

Coverage reports are generated in `coverage/clover.xml` and `coverage/html/` (browsable HTML).

### Database credentials when using docker

When running tests with the database:
- Host: `127.0.0.1` (or `mysql` inside Docker)
- User: `twfyuser`
- Password: `twfypass`
- Database: `twfy`

These are configured in `phpunit.xml` via environment variables (`DB_HOST`, `DB_USER`, `DB_PASSWORD`, `DB_NAME`).

### Test organization

Tests are split into two types:

1. **Unit tests** (no database required): Tests logic, parsing, and conditional logic. Located in `tests/*Test.php`.
2. **Integration tests** (database required): Tests database queries and interactions. Located in `tests/*IntegrationTest.php`.

Tests are moving from PHPUnit classes to [Pest](https://pestphp.com) specs
([#1049](https://github.com/openaustralia/openaustralia/issues/1049)). Pest specs live in `tests/Pest/`; every other
test under `tests/` is still a PHPUnit class. `phpunit.xml` defines a `PHPUnit` and a `Pest` suite, and
`./vendor/bin/pest --testsuite=Pest` runs just the specs. To convert a test, rewrite it as a spec and move it into
`tests/Pest/`.

Integration tests automatically skip if the database is not available, so the test suite will still pass in CI environments.

### Stopping Docker

To stop the Docker containers:

```bash
docker compose down
```

### Sharing database with openaustralia-parser for development

You can setup local development for both repos by:
 
```bash
# DO NOT DO THIS ON PRODUCTION!!!!
cd ../twfy
cp conf/general-example.local-dev conf/general

cd ../openaustralia-parser # if not already there
cd ../twfy
make docker-db-migrate                # or: ./vendor/bin/phinx migrate -c phinx.php
cd ../openaustralia-parser
bundle exec rake db:fixtures:load   # for a limited set of fixtures
bundle exec rake db:stats # to show which tables have data
```

### Checking Links

To perform a simplistic static check of links in php files, run:

```bash
make check-links
```

This will output suggested sed commands to run to fix urls in php files.
NOTE: It isn't smart enough to handle dynamically generated urls, so check before applying recommendations.

It follows permanent redirections and suggests the url be updated accordingly, for example (note the http to https
change and the slash added to the end of the url):

```
sed -i 's|http://theyworkforyou.com/api|https://www.theyworkforyou.com/api/|g' www/docs/api/index.php
```

It will report broken links (check it is not part of a dynamic link that does work when checked in full):

```
# BROKEN http://hurring.com/code/python/serialize/ (404) in files: www/docs/api/index.php
# BROKEN https://www.aph.gov.au/Help/Disclaimer_Privacy_Copyright#c (403) in files: www/docs/api/index.php
```

It will list temporary redirections, which you probably should leave as is, aside from changing http to https where
appropriate:

```
# Ignore 302 redirect http://creativecommons.org/licenses/by-nc-nd/3.0/au/ to https://creativecommons.org/licenses/by-nc-nd/3.0/au/ in files: www/docs/api/index.php
# Ignore 302 redirect http://creativecommons.org/licenses/by-sa/2.5/ to https://creativecommons.org/licenses/by-sa/2.5/ in files: www/docs/api/index.php
```

## Suppressed email addresses

When mail to an address fails permanently, the site records a suppression in the `email_suppressions` table and stops
sending alert emails to that address. Sign-up confirmations, password emails and notices are still sent, and the
person's alerts are kept. Following a confirmation link does not lift a suppression, because those links are reused
and survive email changes, so they are not fresh proof that the address receives mail.

To lift one, for example when someone writes in after fixing their mailbox, run this from the `scripts` directory on
the server:

```
php lift-suppression.php person@example.org
```

The suppression row is kept with the time it was lifted, so the history of why alerts stopped stays available.
