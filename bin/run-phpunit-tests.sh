#!/usr/bin/env bash
x(){ echo "No script dir" >&2;return 1 2>/dev/null||exit 1;};if [ -n "${BASH_VERSION:-}" ];then s="${BASH_SOURCE[0]}";elif [ -n "${ZSH_VERSION:-}" ];then eval 's="${(%):-%x}"';else x;fi;[ -n "$s" ]||x;while [ -h "$s" ];do d="$(cd -P "$(dirname "$s")"&&pwd)"||x;s="$(readlink "$s")"||x;[[ $s != /* ]]&&s="$d/$s";done;__DIR__="$(cd -P "$(dirname "$s")"&&pwd)"||x;unset s d;unset -f x

# ========= Begin Configuration =========
PHP="${PHP:-$(command -v php)}"
#PHP=/opt/homebrew/opt/php@8.5/bin/php

# Paths should be relative to THIS file:
#DRUPAL_ROOT="../web/"
INSTALL_PATH="../tests/"
CONFIG="../tests/phpunit.xml"
VENDOR_PATH="../vendor/"
# ========= End Configuration =========

# ========= Validation =========
[[ ! -x "$PHP" ]] && echo "❌️ No PHP found; set the PHP environment variable to one" && exit 7
[[ -z "$INSTALL_PATH" ]] && echo "❌️ \$INSTALL_PATH cannot be empty" && exit 3
INSTALL_PATH="$(cd "$__DIR__/$INSTALL_PATH" 2>/dev/null && pwd)"
[[ -z "$INSTALL_PATH" ]] && echo "❌️ \$INSTALL_PATH does not exist; check the \$INSTALL_PATH variable in $0" && exit 3
export INSTALL_PATH

CONFIG="$__DIR__/$CONFIG"
[[ ! -f "$CONFIG" ]] && echo "❌️ \"$CONFIG\" does not exist; check the \$CONFIG variable in $0" && exit 4

VENDOR_PATH="$(cd "$__DIR__/$VENDOR_PATH" 2>/dev/null && pwd)"
[[ -z "$VENDOR_PATH" ]] && echo "❌️ \$VENDOR_PATH cannot be empty" && exit 4
[[ ! -d  "$VENDOR_PATH" ]] && echo "❌️ \"$VENDOR_PATH\" does not exist; check the \$VENDOR_PATH variable in $0" && exit 5
[[ ! -f $VENDOR_PATH/bin/phpunit ]] && echo "❌️ missing dependencies; try \`composer install\`" && echo && exit 6
export VENDOR_PATH

# ========= Internal config =========
# shellcheck disable=SC2034
coverage_reports="$INSTALL_PATH/reports"

# DynamicConfig points BROWSERTEST_OUTPUT_DIRECTORY here but doesn't create it,
# and the directory is gitignored, so a fresh worktree has none and every run
# warns "not a writable directory" before the PHPUnit banner.
mkdir -p "$INSTALL_PATH/test_output"

phpunit_args="$@"

# ========= Drupal Integration =========
#[[ -z "$DRUPAL_ROOT" ]] && echo "\$DRUPAL_ROOT cannot be empty" && exit 3
#DRUPAL_ROOT="$(cd "$__DIR__/$DRUPAL_ROOT" && pwd)"
#[[ -d "$DRUPAL_ROOT" ]] || exit 1
#export DRUPAL_ROOT
#

# ========= Stale autoload cache detection =========
# The bootstrap caches Drupal's namespace map in .bootstrap.cache and only
# rebuilds it on --flush.  Adding, removing, moving or re-symlinking a module
# leaves that map pointing at paths that no longer exist (`Class "..." not
# found`).  Adding or removing an entry changes its parent directory's mtime,
# so flush when any of those directories is newer than the cache.  This uses
# only bash builtins (no forks) to keep cached runs fast; the trade-off is that
# only modules/, themes/, profiles/ and their direct subdirectories (contrib/,
# custom/, ...) are watched.  A module nested deeper still needs `--flush`.
#bootstrap_cache="$INSTALL_PATH/.bootstrap.cache"
#if [[ -f "$bootstrap_cache" ]]; then
#  for watched_dir in "$DRUPAL_ROOT"/{modules,themes,profiles}{,/*}/; do
#    if [[ "$watched_dir" -nt "$bootstrap_cache" ]]; then
#      echo "♻️  Module layout changed; flushing the stale autoload map cache." >&2
#      rm -f "$bootstrap_cache"
#      break
#    fi
#  done
#fi

#phpunit_args=()
#for arg in "$@"; do
#  if [[ "$arg" == "--flush" && -f "$INSTALL_PATH/vendor/aklump/drupal-phpunit-integration/bootstrap.php" ]]; then
#    php "$INSTALL_PATH/vendor/aklump/drupal-phpunit-integration/bootstrap.php" --flush
#  else
#    phpunit_args=("${phpunit_args[@]}" "$arg")
#  fi
#done

# ========= Execute PHPUnit =========
"$PHP" "$VENDOR_PATH/bin/phpunit" -c "$CONFIG" "${phpunit_args[@]}"
#"$PHP" "$VENDOR_PATH/bin/phpunit" -c "$CONFIG" --testdox "${phpunit_args[@"
#export XDEBUG_MODE=$XDEBUG_MODE,coverage;"$PHP" "$VENDOR_PATH/bin/phpunit" -c "$CONFIG" --coverage-html="$coverage_reports" "${phpunit_args[@"
#echo "$coverage_reports/index.html"
