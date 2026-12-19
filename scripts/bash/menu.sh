#!/usr/bin/env bash

# Minimal menu using Bash builtins only.
set -euo pipefail

printf '\nBasismenu\n\n'
printf '1) Voorbeeld 1\n2) Voorbeeld 2\n3) Afsluiten\n\n'

while true; do
    printf 'Kies 1, 2 of 3: '
    if ! IFS= read -r -s -n 1 keuze; then
        printf '\n'
        break
    fi
    printf '%s\n' "$keuze"
    case "$keuze" in
        1)
            printf '\nJe koos: Voorbeeld 1\n\n'
            ;;
        2)
            printf '\nJe koos: Voorbeeld 2\n\n'
            ;;
        3)
            break
            ;;
        *)
            printf 'Ongeldige keuze. Kies 1, 2 of 3.\n'
            ;;
    esac
done
