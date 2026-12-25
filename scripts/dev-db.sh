#!/usr/bin/env bash
# Project-local MySQL 8.4 for development. Data lives in .local/mysql.
# Never touches a system-wide MySQL and never registers a login service.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
BIN="$(brew --prefix mysql@8.4)/bin"
DIR="$ROOT/.local/mysql"; DATA="$DIR/data"; PORT="${DB_PORT:-3306}"
# Unix socket paths are limited to ~100 characters, so the socket sits in a short path.
SOCK="/tmp/iyanext-mysql-$(id -u).sock"
SECRETS="$ROOT/.local/db.env"

up() { "$BIN/mysqladmin" --no-defaults -uroot --socket="$SOCK" ${ROOT_PW:+-p"$ROOT_PW"} ping >/dev/null 2>&1; }
load() { [ -f "$SECRETS" ] && . "$SECRETS"; ROOT_PW="${DB_ROOT_PASSWORD:-}"; }

start() {
  load
  if up; then echo "already running on $PORT"; return; fi
  "$BIN/mysqld" --no-defaults --datadir="$DATA" --socket="$SOCK" --port="$PORT" \
    --bind-address=127.0.0.1 --mysqlx=OFF --pid-file="$DIR/mysqld.pid" --log-error="$DIR/error.log" \
    --character-set-server=utf8mb4 --collation-server=utf8mb4_0900_ai_ci --daemonize
  for _ in $(seq 1 60); do up && { echo "running on $PORT"; return; }; sleep 0.5; done
  tail -20 "$DIR/error.log"; exit 1
}

init() {
  [ -d "$DATA" ] && { echo "already initialised: $DATA"; start; return; }
  mkdir -p "$DIR"
  "$BIN/mysqld" --no-defaults --initialize-insecure --datadir="$DATA" --log-error="$DIR/error.log"
  start
  umask 077
  local r a m; r=$(openssl rand -hex 16); a=$(openssl rand -hex 16); m=$(openssl rand -hex 16)
  "$BIN/mysql" --no-defaults -uroot --socket="$SOCK" <<SQL
CREATE DATABASE iyanext; CREATE DATABASE iyanext_test;
CREATE USER 'iyanext_app'@'%' IDENTIFIED BY '$a';
CREATE USER 'iyanext_migrator'@'%' IDENTIFIED BY '$m';
GRANT SELECT, INSERT, UPDATE, DELETE ON iyanext.* TO 'iyanext_app'@'%';
GRANT ALL ON \`iyanext%\`.* TO 'iyanext_migrator'@'%';
ALTER USER 'root'@'localhost' IDENTIFIED BY '$r';
SQL
  printf 'DB_ROOT_PASSWORD=%s\nDB_APP_PASSWORD=%s\nDB_MIGRATOR_PASSWORD=%s\n' "$r" "$a" "$m" > "$SECRETS"
  echo "initialised; passwords in .local/db.env"
}

stop() { load; if up; then "$BIN/mysqladmin" --no-defaults -uroot -p"$ROOT_PW" --socket="$SOCK" shutdown 2>/dev/null; echo stopped; else echo "not running"; fi; }
status() { load; up && echo "running on $PORT" || echo "not running"; }

case "${1:-}" in init|start|stop|status) "$1";; *) echo "usage: $0 init|start|stop|status"; exit 1;; esac
