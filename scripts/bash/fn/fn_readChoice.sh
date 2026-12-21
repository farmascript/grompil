#!/usr/bin/env bash

#
# @file:          fn_readChoice.sh
# @author:        lm
# @Last-modified: Mon 2026-12-21 20:49:11
#

# Read one key directly into the caller's variable, without requiring Enter.
fn_readChoice() {
    local -n result="$1"

    if ! IFS= read -r -s -n 1 result; then
        printf '\n'
        return 1
    fi

    printf '%s\n' "$result"
}
