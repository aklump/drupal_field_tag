#!/usr/bin/env bash
# @file Compile documentation using Knowledge

# ========= Start config =========
PHP="$(phpenv prefix 8.2)/bin/php"
know="$HOME/Code/Packages/php/knowledge/app/bin/book.php"
# ========= End config =========

if [[ ! -x "$PHP" || ! -f "$know" ]]; then
  echo 'You must install https://github.com/aklump/knowledge to compile documentation' && exit 1
fi

if ! "$PHP" "$know" bind ./knowledge; then
  echo 'You must install https://github.com/aklump/knowledge to compile documentation' && exit 1
fi
