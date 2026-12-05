#!/usr/bin/env bash
set -euo pipefail

if ! command -v gum >/dev/null 2>&1; then
    printf 'Gum is niet gevonden. Installeer Gum en probeer opnieuw.\n' >&2
    exit 1
fi

if ! keuze=$(gum choose --header 'Kies een actie' 'toon log'); then
    exit 0
fi

case "$keuze" in
    'toon log')
        tail -n 40 -- "$HOME/grompil_test/error_log"
        ;;
esac
