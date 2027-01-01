# PLATFORM=linux/arm64,linux/amd64
PLATFORM=linux/amd64

TEST_DB_HOST ?= 127.0.0.1
TEST_DB_USER ?= twfyuser
TEST_DB_PASSWORD ?= twfypass
TEST_DB_NAME ?= test_twfy
TWFY_ELASTICSEARCH_PORT ?= 9201
DEV_DB_NAME ?= twfy
XAPIANDB ?= /app/shared/search/searchdb
XAPIANDB_LASTUPDATED ?= $(XAPIANDB)/../searchdb-lastupdated
PERLLIB_PATH ?= ../perllib
PARSER_PATH ?= ../openaustralia-parser
PINT_BASE ?= origin/main
DEV_DATA_FROM ?= $(shell expr $$(date +%Y) - 1)-01-01
DEV_DATA_TO ?= $(shell date +%Y-%m-%d)

.PHONY: help up services-up down clean clobber status logs shell docker-build load-dev-data xapian-index-docker docker-member-numbers docker-load-nsw-members docker-load-nsw docker-load-vic-members docker-load-vic docker-load-sa-members docker-load-sa docker-load-tas-members docker-load-wa-members docker-load-wa docker-load-nt-members docker-load-nt docker-load-person-guids lint lint-perl lint-perl-ci lint-perl-critic lint-php lint-php-ci pint pint-fix qlty dependencies tailwind-build tailwind-watch playwright-update install setup test test-all install-xdebug test-coverage test-coverage-docker docker-test-db-create docker-test-db-migrate docker-test docker-db-shell docker-test-db-shell

help:
	@echo "Available targets:"
	@echo "  up                                  Start everything, including the site at http://localhost, once it's ready"
	@echo "  services-up                         Start MySQL and Elasticsearch, once ready (for host-side tools)"
	@echo "  down                                Stop and remove the containers, keeping the database"
	@echo "  clean                               Remove containers, built images (VS Code's too) and dependencies, keeping the data"
	@echo "  clobber                             Also remove the database and index, then prune Docker machine-wide"
	@echo "  status                              Show each container's health and the host ports it's published on"
	@echo "  logs [SERVICE=<name>]               Follow the container logs"
	@echo "  shell                               Open a shell in the webhost container (a fresh one if it has stopped)"
	@echo "  docker-build                        Rebuild the Docker image from scratch (no cache)"
	@echo "  docker-db-migrate                   Run pending Phinx migrations against the docker mysql"
	@echo "  docker-db-migrate-down [MIGRATION_TARGET=<version>]  Roll back last migration (or to version)"
	@echo "  docker-db-seed [SEEDER=<Name>]      Run Phinx seeders against the docker mysql (all, or a specific one)"
	@echo "  docker-dump-schema                  Dump docker mysql schema (no data) to db/schema.sql"
	@echo "  docker-test-db-migrate              Run pending Phinx migrations against the test DB"
	@echo "  docker-db-shell                     Open interactive MySQL shell for the dev DB"
	@echo "  docker-test-db-shell                Open interactive MySQL shell for the test DB"
	@echo "  xapian-index-docker                Run Xapian indexing in Docker"
	@echo "  docker-member-numbers              Work out the numbers on member profiles, in Docker"
	@echo "  docker-load-nsw-members            Load the parser's NSW members files (data/nsw) into the dev database"
	@echo "  docker-load-nsw [NSW_ARGS=...]     Load the NSW Hansard the parser has fetched (tmp/pwdata/orig) into the dev database"
	@echo "  docker-load-vic-members            Load the parser's Victorian members files (data/vic) into the dev database"
	@echo "  docker-load-vic [VIC_ARGS=...]     Load the Victorian Hansard the parser has fetched (tmp/pwdata/orig) into the dev database"
	@echo "  docker-load-sa-members             Load the parser's South Australian members files (data/sa) into the dev database"
	@echo "  docker-load-tas-members            Load the parser's Tasmanian members files (data/tas) into the dev database"
	@echo "  docker-load-sa [SA_ARGS=...]       Load the South Australian Hansard the parser has fetched (tmp/pwdata/orig) into the dev database"
	@echo "  docker-load-act-members            Load the parser's ACT members files (data/act) into the dev database"
	@echo "  docker-load-act [ACT_ARGS=...]     Load the ACT Hansard fetch-act.rb has saved (tmp/pwdata/orig) into the dev database"
	@echo "  docker-load-nt-members             Load the parser's Northern Territory members files (data/nt) into the dev database"
	@echo "  docker-load-nt [NT_ARGS=...]       Load the Northern Territory Hansard parse-nt.rb has saved (tmp/pwdata/orig) into the dev database"
	@echo "  docker-load-person-guids           Load the parser's permanent person ids (data/person-guids.csv) into the dev database"
	@echo "  docker-load-wa-members             Load the parser's Western Australian members files (data/wa) into the dev database"
	@echo "  docker-load-wa [WA_ARGS=...]       Load the Western Australian Hansard the parser has fetched (tmp/pwdata/orig) into the dev database"
	@echo "  load-dev-data [DEV_DATA_FROM=... DEV_DATA_TO=...] Fetch federal Hansard and make the members files, then load both into the dev database"
	@echo "  help                                Output this help"
	@echo "  lint                                Run lint-php and lint-perl on the www and scripts directories"
	@echo "  dependencies                        Install PHP (Composer) dependencies into ./vendor"
	@echo "  tailwind-build                      Install npm dependencies and build www/docs/style/tailwind/tailwind.css"
	@echo "  tailwind-watch                      Rebuild tailwind.css on every change while developing"
	@echo "  playwright-update                   Regenerate committed homepage screenshots"
	@echo "  install                             Install Composer/npm dependencies, build tailwind.css, and build script dependencies"
	@echo "  setup                               Install ubuntu packages required for development"
	@echo "  test [TEST_ARGS=...]                Run PHPUnit tests"
	@echo "  test-all [TEST_ARGS=...]            Run all PHPUnit tests including DB integration"
	@echo "  test-coverage [TEST_ARGS=...]       Run all tests with code coverage reports"
	@echo "  test-coverage-docker [TEST_ARGS=...] Run all tests with coverage in Docker (simplest method)"
	@echo "  docker-test [TEST_ARGS=...]         Run all tests in the webhost container, against a migrated $(TEST_DB_NAME), with Elasticsearch"
	@echo "  pint [PINT_ARGS=...]                Check the style of PHP files changed since PINT_BASE"
	@echo "  pint-fix [PINT_ARGS=...]            Fix the style of PHP files changed since PINT_BASE"
	@echo "  qlty                                Run the Qlty checks a pull request gets"
	@echo "  scripts/run-with-lockfile           Compile lockfile utility (dev only)"
	@echo ""
	@echo "Extra args:"
	@echo "  TEST_ARGS      Extra args for pest targets e.g."
	@echo "                   --display-skipped      show skip reasons"
	@echo "                   --display-all-issues   show all issues (deprecations, notices etc)"
	@echo "                   --debug                show each test as it runs"
	@echo "                   --filter ClassName     run a single test class"
	@echo "                   --filter testMethod    run a single test method"
	@echo "  PINT_BASE      The branch pint and qlty compare against (default origin/main)"
	@echo "  PINT_ARGS      Extra args for pint targets e.g. -v to show each fix"
	@echo "  TWFY_HTTP_PORT, TWFY_MYSQL_PORT, TWFY_ELASTICSEARCH_PORT, TWFY_MAILPIT_PORT, PHPLIB_PATH, PERLLIB_PATH, PARSER_PATH - see \"Port clashes\" in docs/development.md"
	@echo "  XAPIANDB, XAPIANDB_LASTUPDATED - override index and timestamp paths for xapian-index-docker"

docker-build:
	docker buildx build \
		--build-arg VCS_REF=`git rev-parse --short HEAD` \
		--build-arg VCS_URL=`git config --get remote.origin.url | sed 's#git@github.com:#https://github.com/#'` \
		--build-arg BUILD_DATE=`date -u +"%Y-%m-%dT%H:%M:%SZ"` \
		--no-cache \
		--load \
		--platform=$(PLATFORM) \
		-t twfy-app \
		-f .devcontainer/Dockerfile \
		.

# The stack is defined in .devcontainer/compose.yaml (see docs/development.md).
# --wait returns once every service passes its healthcheck, so the next command can use them straight away.
up:
	docker compose up --build --wait -d

services-up:
	docker compose up --wait -d mysql elasticsearch

down:
	docker compose down --remove-orphans

# Everything this checkout built, so the next `make up` rebuilds from scratch. The database and index are kept.
# VS Code's dev container builds its own images on top of compose's. Only this project's containers say which
# they are, so they're noted before `down` removes them. Dependencies are bind mounts, partly owned by container
# users, so they're removed from inside a container rather than needing sudo.
clean:
	p=$$(docker compose config | sed -n 's/^name: //p'); \
	vsc=$$(docker ps -a --filter "label=com.docker.compose.project=$$p" --format '{{.Image}}' | grep '^vsc-' | sort -u); \
	docker compose down --remove-orphans && \
	{ [ -z "$$vsc" ] || docker rmi --force $$vsc; }
	-docker image rm twfy-app
	docker run --rm -v "$(CURDIR)":/work --entrypoint sh mysql:8.4.9 -c 'cd /work && rm -rf vendor node_modules www/docs/style/tailwind/tailwind.css'

# Reaches past this checkout, for after switching branches or changing dependencies. Other projects lose only
# download and build time, as volumes (where their databases live) are never pruned.
clobber: clean
	docker run --rm -v "$(CURDIR)":/work --entrypoint sh mysql:8.4.9 -c 'cd /work && rm -rf _mysqldata/* _mysqldata/.[!.]* _xapiandb/* shared'
	@echo "Pruning stopped containers, unused images and build cache from ALL projects (volumes are kept)"
	docker system prune --all --force

status:
	@docker compose ps -a --format 'table {{.Service}}\t{{.Status}}\t{{.Ports}}'

logs:
	docker compose logs -f $(SERVICE)

shell:
	@if [ -n "$$(docker compose ps -q --status running webhost)" ]; then docker compose exec webhost bash; else docker compose run --rm webhost bash; fi

# Run pending Phinx migrations against the docker mysql service via the webhost container.
# Always dumps the resulting schema to db/schema.sql so it can be committed alongside the migration.
docker-db-migrate: vendor/autoload.php
	docker compose up --wait -d mysql
	docker compose run --rm \
		-e DB_HOST=mysql -e DB_USER=$(TEST_DB_USER) -e DB_PASSWORD=$(TEST_DB_PASSWORD) -e DB_NAME=$(DEV_DB_NAME) \
		-v $(CURDIR):/app -w /app webhost ./vendor/bin/phinx migrate -c phinx.php
	$(MAKE) docker-dump-schema

# Roll back the last Phinx migration (or pass MIGRATION_TARGET=<version> to roll back to a specific version).
# Always dumps the resulting schema to db/schema.sql.
docker-db-migrate-down: vendor/autoload.php
	docker compose up --wait -d mysql
	docker compose run --rm \
		-e DB_HOST=mysql -e DB_USER=$(TEST_DB_USER) -e DB_PASSWORD=$(TEST_DB_PASSWORD) -e DB_NAME=$(DEV_DB_NAME) \
		-v $(CURDIR):/app -w /app webhost ./vendor/bin/phinx rollback -c phinx.php $(if $(MIGRATION_TARGET),-t $(MIGRATION_TARGET))
	$(MAKE) docker-dump-schema

# Run Phinx seeders against the docker mysql. Pass SEEDER=<Name> to run just one,
# e.g. `make docker-db-seed SEEDER=MemberSeeder`. With no SEEDER, all seeders run.
# Mounts the sibling openaustralia-parser checkout (PARSER_PATH) at /work so seeders can read its fixtures
# (used by PostcodeLookupSeeder).
docker-db-seed: vendor/autoload.php
	docker compose up --wait -d mysql
	docker compose run --rm \
		-e DB_HOST=mysql -e DB_USER=$(TEST_DB_USER) -e DB_PASSWORD=$(TEST_DB_PASSWORD) -e DB_NAME=$(DEV_DB_NAME) \
		-v $(abspath $(PARSER_PATH)):/work/openaustralia-parser:ro -v $(CURDIR):/app -w /app webhost \
		./vendor/bin/phinx seed:run -c phinx.php $(if $(SEEDER),-s $(SEEDER))

# Replaces the dev database's postcode list with the parser's full data/postcodes.csv. It needs every federal member
# loaded, so it refuses on the seeded sample. Pass POSTCODES_ARGS=--dry-run to check the file without changing
# anything.
.PHONY: docker-load-postcodes
docker-load-postcodes: vendor/autoload.php
	docker compose up --wait -d mysql
	docker compose run --rm \
		-e DB_HOST=mysql -e DB_USER=$(TEST_DB_USER) -e DB_PASSWORD=$(TEST_DB_PASSWORD) -e DB_NAME=$(DEV_DB_NAME) \
		-v $(abspath $(PARSER_PATH)):/work/openaustralia-parser:ro -v $(CURDIR):/app -w /app webhost \
		php artisan postcodes:load /work/openaustralia-parser/data/postcodes.csv $(POSTCODES_ARGS)

.PHONY: docker-load-act-members docker-load-act
docker-load-act-members: vendor/autoload.php
	docker compose up --wait -d mysql
	docker compose run --rm \
		-e DB_HOST=mysql -e DB_USER=$(TEST_DB_USER) -e DB_PASSWORD=$(TEST_DB_PASSWORD) -e DB_NAME=$(DEV_DB_NAME) \
		-v $(abspath $(PARSER_PATH)):/work/openaustralia-parser:ro -v $(CURDIR):/app -w /app webhost \
		php artisan hansard:load-state-members act /work/openaustralia-parser/data/act

# Loads the ACT Hansard that fetch-act.rb has saved under the parser's tmp/pwdata/orig into the dev database. Load the
# members first. Pass ACT_ARGS for the command's options, e.g. `make docker-load-act ACT_ARGS="--from=2026-12-01"`.
docker-load-act: vendor/autoload.php
	docker compose up --wait -d mysql
	docker compose run --rm \
		-e DB_HOST=mysql -e DB_USER=$(TEST_DB_USER) -e DB_PASSWORD=$(TEST_DB_PASSWORD) -e DB_NAME=$(DEV_DB_NAME) \
		-v $(abspath $(PARSER_PATH)):/work/openaustralia-parser:ro -v $(CURDIR):/app -w /app webhost \
		php artisan hansard:load-act /work/openaustralia-parser/tmp/pwdata/orig $(ACT_ARGS)

# Loads the parser's NSW members files (data/nsw/people.csv and members.csv) into the dev database. Run it again
# after any edit to either file. Mounts the sibling openaustralia-parser checkout (PARSER_PATH) at /work.
docker-load-nsw-members: vendor/autoload.php
	docker compose up --wait -d mysql
	docker compose run --rm \
		-e DB_HOST=mysql -e DB_USER=$(TEST_DB_USER) -e DB_PASSWORD=$(TEST_DB_PASSWORD) -e DB_NAME=$(DEV_DB_NAME) \
		-v $(abspath $(PARSER_PATH)):/work/openaustralia-parser:ro -v $(CURDIR):/app -w /app webhost \
		php artisan hansard:load-state-members nsw /work/openaustralia-parser/data/nsw

# Loads the NSW Hansard that fetch-nsw.rb has saved under the parser's tmp/pwdata/orig into the dev database. Load
# the members first. Pass NSW_ARGS for the command's options, e.g. `make docker-load-nsw NSW_ARGS="--from=2026-11-01"`.
docker-load-nsw: vendor/autoload.php
	docker compose up --wait -d mysql
	docker compose run --rm \
		-e DB_HOST=mysql -e DB_USER=$(TEST_DB_USER) -e DB_PASSWORD=$(TEST_DB_PASSWORD) -e DB_NAME=$(DEV_DB_NAME) \
		-v $(abspath $(PARSER_PATH)):/work/openaustralia-parser:ro -v $(CURDIR):/app -w /app webhost \
		php artisan hansard:load-nsw /work/openaustralia-parser/tmp/pwdata/orig $(NSW_ARGS)

# Loads the parser's Victorian members files (data/vic/people.csv and members.csv) into the dev database. Run it again
# after any edit to either file.
docker-load-vic-members: vendor/autoload.php
	docker compose up --wait -d mysql
	docker compose run --rm \
		-e DB_HOST=mysql -e DB_USER=$(TEST_DB_USER) -e DB_PASSWORD=$(TEST_DB_PASSWORD) -e DB_NAME=$(DEV_DB_NAME) \
		-v $(abspath $(PARSER_PATH)):/work/openaustralia-parser:ro -v $(CURDIR):/app -w /app webhost \
		php artisan hansard:load-state-members vic /work/openaustralia-parser/data/vic

# Loads the Victorian Hansard that fetch-vic.rb has saved under the parser's tmp/pwdata/orig into the dev database. Load
# the members first. Pass VIC_ARGS for the command's options, e.g. `make docker-load-vic VIC_ARGS="--from=2026-09-01"`.
docker-load-vic: vendor/autoload.php
	docker compose up --wait -d mysql
	docker compose run --rm \
		-e DB_HOST=mysql -e DB_USER=$(TEST_DB_USER) -e DB_PASSWORD=$(TEST_DB_PASSWORD) -e DB_NAME=$(DEV_DB_NAME) \
		-v $(abspath $(PARSER_PATH)):/work/openaustralia-parser:ro -v $(CURDIR):/app -w /app webhost \
		php artisan hansard:load-vic /work/openaustralia-parser/tmp/pwdata/orig $(VIC_ARGS)

# Loads the parser's South Australian members files (data/sa/people.csv and members.csv) into the dev database. Run it
# again after any edit to either file.
docker-load-sa-members: vendor/autoload.php
	docker compose up --wait -d mysql
	docker compose run --rm \
		-e DB_HOST=mysql -e DB_USER=$(TEST_DB_USER) -e DB_PASSWORD=$(TEST_DB_PASSWORD) -e DB_NAME=$(DEV_DB_NAME) \
		-v $(abspath $(PARSER_PATH)):/work/openaustralia-parser:ro -v $(CURDIR):/app -w /app webhost \
		php artisan hansard:load-state-members sa /work/openaustralia-parser/data/sa

docker-load-nt-members: vendor/autoload.php
	docker compose up --wait -d mysql
	docker compose run --rm \
		-e DB_HOST=mysql -e DB_USER=$(TEST_DB_USER) -e DB_PASSWORD=$(TEST_DB_PASSWORD) -e DB_NAME=$(DEV_DB_NAME) \
		-v $(abspath $(PARSER_PATH)):/work/openaustralia-parser:ro -v $(CURDIR):/app -w /app webhost \
		php artisan hansard:load-state-members nt /work/openaustralia-parser/data/nt

# Loads the Northern Territory Hansard that parse-nt.rb has saved under the parser's tmp/pwdata/orig into the dev
# database. Load the members first. Pass NT_ARGS for the command's options, e.g. `make docker-load-nt NT_ARGS="--from=2026-10-01"`.
docker-load-nt: vendor/autoload.php
	docker compose up --wait -d mysql
	docker compose run --rm \
		-e DB_HOST=mysql -e DB_USER=$(TEST_DB_USER) -e DB_PASSWORD=$(TEST_DB_PASSWORD) -e DB_NAME=$(DEV_DB_NAME) \
		-v $(abspath $(PARSER_PATH)):/work/openaustralia-parser:ro -v $(CURDIR):/app -w /app webhost \
		php artisan hansard:load-nt /work/openaustralia-parser/tmp/pwdata/orig $(NT_ARGS)

# Loads the parser's Tasmanian members files (data/tas/people.csv and members.csv) into the dev database. Run it again
# after any edit to either file.
docker-load-tas-members: vendor/autoload.php
	docker compose up --wait -d mysql
	docker compose run --rm \
		-e DB_HOST=mysql -e DB_USER=$(TEST_DB_USER) -e DB_PASSWORD=$(TEST_DB_PASSWORD) -e DB_NAME=$(DEV_DB_NAME) \
		-v $(abspath $(PARSER_PATH)):/work/openaustralia-parser:ro -v $(CURDIR):/app -w /app webhost \
		php artisan hansard:load-state-members tas /work/openaustralia-parser/data/tas

# Loads the parser's Western Australian members files (data/wa/people.csv and members.csv) into the dev database. Run it again
# after any edit to either file.
docker-load-wa-members: vendor/autoload.php
	docker compose up --wait -d mysql
	docker compose run --rm \
		-e DB_HOST=mysql -e DB_USER=$(TEST_DB_USER) -e DB_PASSWORD=$(TEST_DB_PASSWORD) -e DB_NAME=$(DEV_DB_NAME) \
		-v $(abspath $(PARSER_PATH)):/work/openaustralia-parser:ro -v $(CURDIR):/app -w /app webhost \
		php artisan hansard:load-state-members wa /work/openaustralia-parser/data/wa

# Loads the permanent person ids the parser keeps (data/person-guids.csv) into the dev database, for the API.
docker-load-person-guids: vendor/autoload.php
	docker compose up --wait -d mysql
	docker compose run --rm \
		-e DB_HOST=mysql -e DB_USER=$(TEST_DB_USER) -e DB_PASSWORD=$(TEST_DB_PASSWORD) -e DB_NAME=$(DEV_DB_NAME) \
		-v $(abspath $(PARSER_PATH)):/work/openaustralia-parser:ro -v $(CURDIR):/app -w /app webhost \
		php artisan hansard:load-person-guids /work/openaustralia-parser/data

# Loads the South Australian Hansard that fetch-sa.rb has saved under the parser's tmp/pwdata/orig into the dev database.
# Load the members first. Pass SA_ARGS for the command's options, e.g. `make docker-load-sa SA_ARGS="--from=2026-11-01"`.
docker-load-sa: vendor/autoload.php
	docker compose up --wait -d mysql
	docker compose run --rm \
		-e DB_HOST=mysql -e DB_USER=$(TEST_DB_USER) -e DB_PASSWORD=$(TEST_DB_PASSWORD) -e DB_NAME=$(DEV_DB_NAME) \
		-v $(abspath $(PARSER_PATH)):/work/openaustralia-parser:ro -v $(CURDIR):/app -w /app webhost \
		php artisan hansard:load-sa /work/openaustralia-parser/tmp/pwdata/orig $(SA_ARGS)

# Fetches production's parsed House and Senate XML from data.openaustralia.org.au into the parser's tmp/pwdata with its
# pull-xml tool (needs Go), and makes the members XML from the parser's data/*.csv (needs the parser's Ruby set up on
# the host, see its make setup). Then loads both into the dev database. From 1 January last year to today by default,
# e.g. `make load-dev-data DEV_DATA_FROM=2020-01-01`.
load-dev-data: vendor/autoload.php
	$(MAKE) -C $(PARSER_PATH) pull-xml SOURCE=scrapedxml ARGS="--from=$(DEV_DATA_FROM) --to=$(DEV_DATA_TO)"
	cd $(PARSER_PATH) && bundle exec ./parse-members.rb --no-load --output-dir=tmp/pwdata/members
	docker compose up --wait -d mysql
	docker compose run --rm \
		-e DB_HOST=mysql -e DB_USER=$(TEST_DB_USER) -e DB_PASSWORD=$(TEST_DB_PASSWORD) -e DB_NAME=$(DEV_DB_NAME) \
		-e RAWDATA=/pwdata/ -e PWMEMBERS=/pwdata/members/ \
		-v $(abspath $(PARSER_PATH))/tmp/pwdata:/pwdata:ro -v $(CURDIR):/app -w /app webhost \
		php scripts/importxml.php --debates --senatedebates --members --from=$(DEV_DATA_FROM) --to=$(DEV_DATA_TO) --quiet

# Loads the Western Australian Hansard that fetch-wa.rb has saved under the parser's tmp/pwdata/orig into the dev database.
# Load the members first. Pass WA_ARGS for the command's options, e.g. `make docker-load-wa WA_ARGS="--from=2026-11-01"`.
docker-load-wa: vendor/autoload.php
	docker compose up --wait -d mysql
	docker compose run --rm \
		-e DB_HOST=mysql -e DB_USER=$(TEST_DB_USER) -e DB_PASSWORD=$(TEST_DB_PASSWORD) -e DB_NAME=$(DEV_DB_NAME) \
		-v $(abspath $(PARSER_PATH)):/work/openaustralia-parser:ro -v $(CURDIR):/app -w /app webhost \
		php artisan hansard:load-wa /work/openaustralia-parser/tmp/pwdata/orig $(WA_ARGS)

# Dump the current docker mysql schema (no data) to db/schema.sql.
docker-dump-schema:
	docker compose up --wait -d mysql
	docker compose exec -T mysql mysqldump \
		--user=$(TEST_DB_USER) --password=$(TEST_DB_PASSWORD) \
		--no-data --skip-comments --skip-add-drop-table --skip-set-charset \
		--routines --triggers --events --no-tablespaces \
		--ignore-table=$(DEV_DB_NAME).phinxlog \
		$(DEV_DB_NAME) > db/schema.sql
	@echo "Wrote db/schema.sql"

# Create the test database in the running Docker MySQL container.
# Only needed for existing containers where db/test-db-init.sql was not yet
# present at first-start time.  New containers pick it up automatically via
# the /docker-entrypoint-initdb.d/ mount in .devcontainer/compose.yaml.
docker-test-db-create:
	docker compose up --wait -d mysql
	docker compose exec mysql mysql -uroot -pexamplepassword \
		-e "CREATE DATABASE IF NOT EXISTS test_twfy CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci; GRANT ALL ON test_twfy.* TO 'twfyuser'@'%'; FLUSH PRIVILEGES;"
	@echo "test_twfy database ready"

docker-test-db-migrate:
	DB_HOST=$(TEST_DB_HOST) DB_USER=$(TEST_DB_USER) DB_PASSWORD=$(TEST_DB_PASSWORD) DB_NAME=$(TEST_DB_NAME) ./vendor/bin/phinx migrate -c phinx.php

# The container's DB_NAME is the dev database, whose data breaks specs that expect an empty table, so run against
# test_twfy, migrated first. Elasticsearch is up so the usage export specs run instead of skipping.
docker-test:
	docker compose up --wait -d mysql webhost elasticsearch
	docker compose exec -e DB_NAME=$(TEST_DB_NAME) webhost ./vendor/bin/phinx migrate -c phinx.php
	docker compose exec -e DB_NAME=$(TEST_DB_NAME) -e ELASTICSEARCH_TEST_URL=http://elasticsearch:9200 webhost ./vendor/bin/pest $(TEST_ARGS)

docker-db-shell:
	docker compose up --wait -d mysql
	docker compose exec mysql mysql -u$(TEST_DB_USER) -p$(TEST_DB_PASSWORD) -h mysql $(DEV_DB_NAME)

docker-test-db-shell:
	docker compose up --wait -d mysql
	docker compose exec mysql env MYSQL_PWD=$(TEST_DB_PASSWORD) mysql -u$(TEST_DB_USER) -h mysql $(TEST_DB_NAME)

# Indexes what changed since the last run. The index is handed back to whoever owns the checkout, as the container
# runs as root.
xapian-index-docker:
	docker compose up --wait -d
	docker compose exec webhost bash -lc "php artisan search:index --db=$(XAPIANDB) --since-file=$(XAPIANDB_LASTUPDATED) && chown -R $(shell id -u):$(shell id -g) /app/shared/search"

# Works out the numbers on member profiles, such as reading ages, from the dev database. mpinfoin.pl reads
# ../conf/general and ../../perllib, as index.pl does. The image lacks XML::Twig, so each run installs it first.
docker-member-numbers:
	docker compose up --wait -d mysql webhost
	docker compose run --rm --no-deps \
		-v $(CURDIR)/scripts:/scripts:ro \
		-v $(CURDIR)/conf/general-docker:/conf/general:ro \
		-v $(abspath $(PERLLIB_PATH)):/perllib:ro \
		webhost bash -c "apt-get update -qq --allow-releaseinfo-change && apt-get install -y -qq libxml-twig-perl && cd /scripts && ./mpinfoin.pl rankings"

lint: lint-php lint-perl

lint-php-ci lint-php:
	find -L www scripts -iregex '.*\.php$$' -print0 | xargs -0 -n 1 -P 4 php -l

lint-perl-ci lint-perl:
	find -L www scripts search -iregex '.*\.pl$$' ! -path '*/archived/*' -print0 | xargs -0 -n 1 perl -c

lint-perl-critic:
	# \( \| \): find's default regex mode treats plain parentheses and pipe
	# as literal characters, not grouping or alternation (see
	# openaustralia/openaustralia#936) - escaping them is what makes this
	# match .pl/.pm files at all, rather than silently matching nothing.
	# -r (--no-run-if-empty) is a second, independent safety net: it stops
	# xargs running perlcritic with no file argument if some future path
	# change ever makes -iregex match nothing again.
	find -L scripts search -iregex '.*\.\(pl\|pm\)$$' ! -path '*/archived/*' -print0 | xargs -0 -r -n 1 perlcritic --profile .perlcriticrc

# Pint checks only the PHP files changed since branching from PINT_BASE, so old code is reformatted as it is touched.
pint:
	./vendor/bin/pint --test --diff=$(PINT_BASE) $(PINT_ARGS)

pint-fix:
	./vendor/bin/pint --diff=$(PINT_BASE) $(PINT_ARGS)

qlty:
	qlty check --upstream $(PINT_BASE)

# Install PHP (Composer) dependencies into ./vendor. Required before running
# migrations, tests, lint, etc. Re-run after pulling changes to composer.json/lock.
dependencies vendor/autoload.php:
	composer install --no-interaction --prefer-dist

# Install npm (Tailwind) dependencies into ./node_modules.
node_modules: package.json
	npm install

# Rebuild www/docs/style/tailwind/tailwind.css from the Tailwind classes used in www/**/*.php.
# Re-run after adding new Tailwind classes to templates.
tailwind-build: node_modules
	npm run build:css

tailwind-watch: node_modules
	npm run watch:css

playwright-update: node_modules
	npx playwright test --update-snapshots

install: dependencies tailwind-build scripts/run-with-lockfile

# Gleaned from infrastructure: roles/internal/openaustralia/tasks/main.yml
setup:
	sudo apt update
	sudo apt install \
	libmysqlclient-dev libssl-dev ghostscript imagemagick libdbd-mysql-perl libdbi-perl libmagickcore-dev \
	libmagickwand-dev libmysqlclient-dev libsearch-xapian-perl libxapian-dev libxml-rss-perl libxml-twig-perl \
	libxslt1-dev mysql-client libxml-simple-perl libperl-critic-perl \
	build-essential autoconf bison re2c pkg-config libicu-dev libonig-dev libzip-dev libpq-dev \
	libreadline-dev libgd-dev libcurl4-openssl-dev libsqlite3-dev libxml2-dev libjpeg-dev libpng-dev

test: vendor/autoload.php
	./vendor/bin/pest $(TEST_ARGS)

test-all: vendor/autoload.php
	DB_HOST=$(TEST_DB_HOST) DB_USER=$(TEST_DB_USER) DB_PASSWORD=$(TEST_DB_PASSWORD) DB_NAME=$(TEST_DB_NAME) ELASTICSEARCH_TEST_URL=http://127.0.0.1:$(TWFY_ELASTICSEARCH_PORT) ./vendor/bin/pest $(TEST_ARGS)

install-xdebug:
	@if mise exec -- php -m | grep -Eq 'xdebug|pcov'; then \
		echo "xdebug or pcov already installed"; \
	else \
		mise exec -- pecl install xdebug && \
		SCAN_DIR=$$(mise exec -- php --ini | grep "Scan for additional" | awk -F': ' '{print $$2}') && \
		echo "zend_extension=xdebug.so" > "$$SCAN_DIR/xdebug.ini" && \
		echo "Done. Verify: mise exec -- php -m | grep xdebug"; \
	fi

test-coverage: vendor/autoload.php
	@if ! php -m | grep -Eq 'xdebug|pcov'; then \
		echo "Coverage requires Xdebug or PCOV to be enabled in PHP (use make install-xdisplay)."; \
		echo "For GitHub Actions, set setup-php coverage to 'xdebug'."; \
		exit 1; \
	fi
	DB_HOST=$(TEST_DB_HOST) DB_USER=$(TEST_DB_USER) DB_PASSWORD=$(TEST_DB_PASSWORD) DB_NAME=$(TEST_DB_NAME) XDEBUG_MODE=coverage ./vendor/bin/pest --coverage-text --coverage-clover=coverage/clover.xml --coverage-html=coverage/html && \
	echo && echo "Open coverage/html/index.html to see the detailed coverage report"

# Migrates the test database first, as a fresh one is empty. The report is handed back to whoever owns the checkout,
# as the container runs as root.
test-coverage-docker:
	docker compose up --wait -d
	docker compose run --rm -e DB_HOST=mysql -e DB_USER=$(TEST_DB_USER) -e DB_PASSWORD=$(TEST_DB_PASSWORD) -e DB_NAME=$(TEST_DB_NAME) -e XDEBUG_MODE=coverage -v $(CURDIR):/app -w /app webhost bash -lc "php -m | grep -qi xdebug || { echo 'xdebug is missing in twfy-app. Run make docker-build first.'; exit 1; }; ./vendor/bin/phinx migrate -c phinx.php || exit 1; ./vendor/bin/pest --coverage-text --coverage-clover=coverage/clover.xml --coverage-html=coverage/html $(TEST_ARGS); status=\$$?; chown -R $(shell id -u):$(shell id -g) coverage; exit \$$status"


scripts/run-with-lockfile: scripts/run-with-lockfile.c
	gcc -o scripts/run-with-lockfile scripts/run-with-lockfile.c

check-links:
	ruby scripts/check-links.rb

