#!/bin/sh
# Creates the database roles and the schema for the Laravel stack. Idempotent.
#
# Laravel gets its OWN schema (default `hub`) in the same database as the old app, next to the old
# app's schema (`aquatech`), which this script never touches. Two least-privilege roles; neither is
# superuser, none can create roles or databases:
#   app_migrate  owns the schema and runs migrations (DDL)        -> service `migrate`
#   app          reads and writes rows only (DML), no DDL          -> services `app`, `queue`, `scheduler`
#                owns nothing and has no BYPASSRLS, so the row-level security per organisation applies (ADR 0162)
# (The names are fixed: a migration revokes rights from the role `app` by name.)
#
# Two ways to run it:
#   1. Own PostgreSQL (local, CI smoke test): mounted in docker-entrypoint-initdb.d, runs once when
#      the data volume is initialised. Creates the database as well.
#   2. Existing server (next to the old app): run by a server task with a superuser connection in
#      the PG* variables; the database already exists and its other schemas and grants stay as they are.
# Environment: APP_DB_NAME (default aquatech), APP_DB_SCHEMA (default hub),
#              APP_MIGRATE_PASSWORD_FILE, APP_DB_PASSWORD_FILE, POSTGRES_USER (default postgres).
set -eu

migrate_pw="$(cat "$APP_MIGRATE_PASSWORD_FILE")"
app_pw="$(cat "$APP_DB_PASSWORD_FILE")"
db="${APP_DB_NAME:-aquatech}"
schema="${APP_DB_SCHEMA:-hub}"
superuser="${POSTGRES_USER:-postgres}"
case "$schema" in
  public | aquatech | pg_* | '') echo "10-roles: schema '$schema' is not allowed for Laravel" >&2; exit 1 ;;
esac

run_psql() { PGOPTIONS="-c client_min_messages=warning" psql -v ON_ERROR_STOP=1 -q --username "$superuser" "$@"; }

# Roles: create when missing, always (re)set the password and the attributes.
run_psql --dbname postgres -v migrate_pw="$migrate_pw" -v app_pw="$app_pw" <<'SQL'
SELECT 'CREATE ROLE app_migrate' WHERE NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'app_migrate') \gexec
SELECT 'CREATE ROLE app' WHERE NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'app') \gexec
ALTER ROLE app_migrate LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT NOREPLICATION NOBYPASSRLS PASSWORD :'migrate_pw';
ALTER ROLE app LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT NOREPLICATION NOBYPASSRLS PASSWORD :'app_pw';
SQL

# Database: only created (and closed for PUBLIC) when it does not exist yet. An existing database is
# the old app's: its owner and its grants are left alone.
if [ "$(run_psql --dbname postgres -tA -v db="$db" <<'SQL'
SELECT count(*) FROM pg_database WHERE datname = :'db';
SQL
)" = 0 ]; then
  run_psql --dbname postgres -v db="$db" <<'SQL'
CREATE DATABASE :"db" ENCODING 'UTF8' TEMPLATE template0;
REVOKE ALL ON DATABASE :"db" FROM PUBLIC;
SQL
fi

run_psql --dbname "$db" -v db="$db" -v schema="$schema" <<'SQL'
GRANT CONNECT, TEMPORARY ON DATABASE :"db" TO app_migrate, app;
CREATE SCHEMA IF NOT EXISTS :"schema" AUTHORIZATION app_migrate;
ALTER SCHEMA :"schema" OWNER TO app_migrate;
REVOKE ALL ON SCHEMA :"schema" FROM PUBLIC;
GRANT USAGE ON SCHEMA :"schema" TO app;
-- For psql sessions; Laravel sets its own search_path from DB_SCHEMA.
ALTER ROLE app_migrate IN DATABASE :"db" SET search_path = :"schema";
ALTER ROLE app IN DATABASE :"db" SET search_path = :"schema";
-- Everything app_migrate creates from now on is usable (not alterable) by app.
ALTER DEFAULT PRIVILEGES FOR ROLE app_migrate IN SCHEMA :"schema"
  GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO app;
ALTER DEFAULT PRIVILEGES FOR ROLE app_migrate IN SCHEMA :"schema"
  GRANT USAGE, SELECT, UPDATE ON SEQUENCES TO app;
ALTER DEFAULT PRIVILEGES FOR ROLE app_migrate IN SCHEMA :"schema"
  GRANT EXECUTE ON FUNCTIONS TO app;
SQL
echo "10-roles: roles app_migrate and app, schema $schema in database $db"
