#!/usr/bin/env bash

#
# @file:          t.sh
# @author:        lm
# @Last-modified: Sat 2026-12-19 22:42:51
#

# Keep translations available when this file is loaded before the language file.

declare -A l

t() {

    local key="${1-}" part="${2-v}" lookup

    [[ -n "$key" && $# -le 2 ]] || return 2
    [[ "$part" == k || "$part" == v ]] || return 2

    if (( $# == 1 )) && [[ "$key" == *' k' || "$key" == *' v' ]]; then
        lookup="$key"
    else
        lookup="$key $part"
    fi
    printf '%s' "${l[$lookup]-${l[$key]-$key}}"
	
}

# key='credits'
# lookup='credits k'
#
# zoekt in deze volgorde:
# 1. Bestaat l["credits k"]? Gebruik die waarde: c.
# 2. Anders: bestaat l["credits"]? Gebruik die waarde.
# 3. Anders: gebruik de tekst in $key: credits.
# Het minteken - betekent hier “anders gebruik …”, geen aftrekking.