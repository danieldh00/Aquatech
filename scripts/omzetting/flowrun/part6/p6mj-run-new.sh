#!/usr/bin/env bash
# Part 6 (mail jobs + integrations): runs the new-app probe test (mocked Visma/Mollie, no mail server) against a throwaway database.
set -uo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../../../.." && pwd)"
export PGPASSWORD=pw PATH=/opt/php85/bin:$PATH
psql -h localhost -U postgres -c "drop database if exists p6mj_new" -c "create database p6mj_new owner app" >/dev/null
cp "$ROOT/scripts/omzetting/flowrun/part6/P6mjNewProbeTest.php" "$ROOT/backend/tests/Feature/P6mjNewProbeTest.php"
cd "$ROOT/backend"
DB_DATABASE=p6mj_new DB_SCHEMA=public php vendor/bin/phpunit --no-coverage --testdox tests/Feature/P6mjNewProbeTest.php 2>&1 | sed 's/\x1b\[[0-9;]*m//g' | tail -40
rm -f "$ROOT/backend/tests/Feature/P6mjNewProbeTest.php"
