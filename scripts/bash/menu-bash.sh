#!/usr/bin/env bash

# Minimal menu using Bash builtins only.
set -euo pipefail

printf '\nBasismenu\n\n'
PS3='Kies 1, 2 of 3: '

select keuze in 'Voorbeeld 1' 'Voorbeeld 2' 'Afsluiten'; do
    case "$REPLY" in
        1)
            printf '\nJe koos: %s\n\n' "$keuze"
            ;;
        2)
            printf '\nJe koos: %s\n\n' "$keuze"
            ;;
        3)
            break
            ;;
        *)
            printf 'Ongeldige keuze. Kies 1, 2 of 3.\n'
            ;;
    esac
done
