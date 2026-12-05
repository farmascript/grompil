#!/usr/bin/env bash

set -euo pipefail

# defines
errorLogFile="$HOME/grompil_test/error_log"

if ! command -v gum >/dev/null 2>&1; then
    printf 'Gum is niet gevonden. Installeer Gum en probeer opnieuw.\n' >&2
    exit 1
fi

while true; do
    clear

    # Opgemaakte titel / banner
    gum style \
        --foreground 212 --border-foreground 212 --border double \
        --align center --width 50 --margin "1 2" --padding "1 2" \
        'Welkom bij gromPil!'

    if logGrootte=$(stat -c '%s' -- "$errorLogFile" 2>/dev/null); then
        logOptie="toon log - $errorLogFile ($logGrootte bytes)"
    else
        logOptie="toon log - $errorLogFile (niet beschikbaar)"
    fi

    if ! keuze=$(gum choose --header 'Kies een actie' "$logOptie" 'exit'); then
        continue
    fi

    case "$keuze" in
        "$logOptie")
            if ! tail -n 40 -- "$errorLogFile"; then
                printf 'Het logbestand kon niet worden gelezen.\n' >&2
            fi
            ;;
        'exit')
            break
            ;;
    esac

    printf '\n'
    read -r -p 'tik <CR> om verder te gaan' antwoord
done
