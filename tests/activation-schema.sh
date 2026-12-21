#!/usr/bin/env bash
# Usage: bash tests/activation-schema.sh WORDPRESS_CORE_DIR MYSQL_OR_MARIADB_BASEDIR [all|legacy-upgrade]
# Uses a new private, socket-only database server; never uses a site's wp-config.
set -euo pipefail
umask 077
repo=$(cd "$(dirname "$0")/.." && pwd)
core=$(cd "${1:?supply a WordPress core directory}" && pwd)
base=$(cd "${2:?supply a MySQL or MariaDB installation directory}" && pwd)
case ${3:-all} in
    all) modes=(wp strict); phases=(legacy upgrade fresh) ;;
    legacy-upgrade) modes=(wp); phases=(legacy upgrade) ;;
    *) echo 'Expected all or legacy-upgrade' >&2; exit 2 ;;
esac
test -f "$core/wp-settings.php"
d=$(mktemp -d /tmp/wp-activation-XXXXXX)
pid=''
cleanup() {
    local status=$? stopped=0
    if [[ -n "$pid" ]]; then
        kill "$pid" 2>/dev/null || :
        wait "$pid" || stopped=$?
        # A server terminated by our SIGTERM may return 143 instead of 0.
        if (( status == 0 && stopped != 0 && stopped != 143 )); then status=$stopped; fi
    fi
    if (( status == 0 )); then
        rm -rf -- "$d" || status=$?
    fi
    if (( status != 0 )); then echo "Fixture diagnostics retained at $d" >&2; fi
    exit "$status"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
echo "Disposable fixture: $d"
export HOME="$d" TMPDIR="$d"
cd "$d"
git -C "$repo" show 35f28ced4fa4ac9e72441096ded5c5440a2393fe:includes/class-substack-sync-activator.php > baseline.php
args=(--no-defaults "--basedir=$base" "--datadir=$d/db" "--socket=$d/db.sock" "--pid-file=$d/db.pid" --skip-networking)
if [[ -x "$base/bin/mariadbd" ]]; then
    server="$base/bin/mariadbd"
    installer="$base/bin/mariadb-install-db"
    [[ -x "$installer" ]] || installer="$base/bin/mysql_install_db"
    "$installer" --no-defaults "--basedir=$base" "--datadir=$d/db" --auth-root-authentication-method=normal --skip-test-db > init.log 2>&1
else
    server="$base/bin/mysqld"
    args+=(--mysqlx=OFF)
    "$server" "${args[@]}" --initialize-insecure > init.log 2>&1
fi
"$server" "${args[@]}" > server.log 2>&1 &
pid=$!
for ((i=0; i<100; i++)); do
    kill -0 "$pid" || { cat server.log >&2; exit 1; }
    # shellcheck disable=SC2016 # $argv belongs to PHP, not the shell.
    if php -r 'mysqli_report(MYSQLI_REPORT_OFF); exit(@mysqli_connect("localhost", "root", "", null, 0, $argv[1]) ? 0 : 1);' "$d/db.sock"; then break; fi
    sleep 0.2
done
(( i < 100 )) || { echo 'Private database startup timed out' >&2; exit 1; }
for mode in "${modes[@]}"; do
    for phase in "${phases[@]}"; do
        php "$repo/tests/activation-schema.php" "$core" "$d" "$mode" "$phase"
    done
done
