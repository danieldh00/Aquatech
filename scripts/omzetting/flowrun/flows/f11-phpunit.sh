#!/usr/bin/env bash
# F11: runs the PHPUnit feature tests of the new app that cover the integrations (Http::fake, no real calls) and the matching old
# node tests, into $FLOWRUN_WORK/f11-phpunit.log and f11-oldtests.log (read by f11-integrations.mjs). Uses its own throwaway
# databases app_test / old_test on the sandbox PostgreSQL (never the parity database).
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../../../.." && pwd)"
WORK="${FLOWRUN_WORK:-/tmp/flowrun}"
export PGPASSWORD=pw PATH=/opt/php85/bin:$PATH
psql -h localhost -U postgres -tc "select 1 from pg_roles where rolname='app'" | grep -q 1 || psql -h localhost -U postgres -c "create role app login superuser password 'app'" >/dev/null
for database in app_test old_test; do
  psql -h localhost -U postgres -c "drop database if exists $database" -c "create database $database owner app" >/dev/null
done
cd "$ROOT/backend"
D=tests/Feature/Domains
DB_SCHEMA=public php vendor/bin/phpunit --no-coverage --testdox \
  $D/Invoices/VismaTest.php $D/Orderpick/DpdLabelTest.php $D/Webshop/MollieRefundsTest.php $D/Invoices/InvoicePaymentsTest.php \
  $D/Mail/GraphTransportTest.php $D/Backups/BackupsTest.php $D/Settings/CaptchaTest.php $D/Adres/AddressLookupTest.php \
  $D/Klanten/VatTest.php $D/Planner/AnthropicPlanRecognizerTest.php $D/Purchasing/OrderDocumentReadTest.php $D/Settings/AiUsageTest.php \
  $D/Auth/TwoFactorTest.php $D/Webshop/ShopOrdersTest.php $D/Webshop/ShopApiTest.php $D/Webshop/BusinessOrdersTest.php $D/Team/UserManagementTest.php \
  $D/Articles/ArticleRelatedTest.php $D/Articles/ArticleSpecReadingTest.php $D/Articles/ArticleSpecResearchTest.php \
  2>&1 | sed 's/\x1b\[[0-9;]*m//g' > "$WORK/f11-phpunit.log" || true
tail -3 "$WORK/f11-phpunit.log"
cd "$ROOT/hub/backend"
TEST_DATABASE_URL=postgres://postgres:pw@localhost:5432/old_test node --import ./test/helpers/fast-scrypt.js --test \
  test/dpd.test.js test/visma.test.js test/captcha.test.js test/address-lookup.test.js test/mail-graph.test.js test/two-factor.test.js \
  test/invoice-payments.test.js test/web-payments.test.js test/web-payments-audit.test.js test/vat-check.test.js test/aiusage.test.js \
  test/order-reading.test.js test/seo.test.js test/shop-analytics.test.js test/drive-backup.test.js test/rate-limit-refund.test.js \
  > "$WORK/f11-oldtests.log" 2>&1 || true
grep -E '^# (tests|pass|fail)' "$WORK/f11-oldtests.log"
