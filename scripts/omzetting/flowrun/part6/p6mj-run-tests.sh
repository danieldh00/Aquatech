#!/usr/bin/env bash
# Part 6: runs the existing PHPUnit + old node tests for the mail jobs, reminders, retention, Visma/Mollie/DPD/Drive on own throwaway databases.
set -uo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../../../.." && pwd)"
export PGPASSWORD=pw PATH=/opt/php85/bin:$PATH
for database in p6mj_new2 p6mj_old2; do psql -h localhost -U postgres -c "drop database if exists $database" -c "create database $database owner app" >/dev/null 2>&1; done
cd "$ROOT/backend"; D=tests/Feature/Domains
DB_DATABASE=p6mj_new2 DB_SCHEMA=public php vendor/bin/phpunit --no-coverage --testdox \
  $D/Webshop/StockAlertsTest.php $D/Invoices/PaymentRemindersTest.php $D/Quotes/QuoteFollowUpTest.php $D/Invoices/VismaTest.php $D/Invoices/InvoicePaymentsTest.php \
  $D/Webshop/MollieRefundsTest.php $D/Orderpick/DpdLabelTest.php $D/Backups/BackupsTest.php $D/Invoices/LegacyVismaImportTest.php tests/Unit/Pariteit/WinkelmailsTest.php \
  2>&1 | sed 's/\x1b\[[0-9;]*m//g' > /tmp/flowrun/p6mj-phpunit.log
grep -E "^(OK|FAILURES|Tests:|ERRORS)|✘" /tmp/flowrun/p6mj-phpunit.log | head
ls tests/Feature/Domains/*/ | grep -i "season\|retention\|aiusage\|portal" | head
