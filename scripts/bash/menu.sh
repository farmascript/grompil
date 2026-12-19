#!/bin/bash

#
# @file:          menu.sh
# @author:        lm
# @Last-modified: Sat 2026-12-19 21:41:13
#

set -Eeuo pipefail

source ./settings.sh

for bestand in fn/fn_*; do
    [[ -f "$bestand" ]] || continue
    source "$bestand"
done


fn_menu_main
