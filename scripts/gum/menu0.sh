#!/usr/bin/env bash

set -euo pipefail

clear

# defines
errorLogFile="$HOME/grompil_test/error_log"

# 1. Opgemaakte titel / banner
gum style \
        --foreground 212 --border-foreground 212 --border double \
        --align center --width 50 --margin "1 2" --padding "1 2" \
        'Welkom bij gromPil!'

if ! command -v gum >/dev/null 2>&1; then
    printf 'Gum is niet gevonden. Installeer Gum en probeer opnieuw.\n' >&2
    exit 1
fi

if ! keuze=$(gum choose --header 'Kies een actie' 'toon log'); then
    exit 0
fi

case "$keuze" in
    'toon log')
        tail -n 40 -- "$errorLogFile"
        ;;
esac