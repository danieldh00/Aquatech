#!/usr/bin/env bash
# Part 6: runs the old-app probe (mocked Visma/Mollie) against the throwaway database p6mj_old. Sandbox only.
set -uo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../../../.." && pwd)"
export PGPASSWORD=pw
psql -h localhost -U postgres -c "drop database if exists p6mj_old" -c "create database p6mj_old owner app" >/dev/null 2>&1
cd "$ROOT/hub/backend"
rm -f /tmp/flowrun/p6mj-old.json
TEST_DATABASE_URL=postgres://postgres:pw@localhost:5432/p6mj_old node --import ./test/helpers/fast-scrypt.js --test "$ROOT/scripts/omzetting/flowrun/part6/p6mj-old-probe.test.js" 2>&1 | tail -30
