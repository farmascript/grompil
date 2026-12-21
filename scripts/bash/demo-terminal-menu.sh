#!/usr/bin/env bash
set -euo pipefail

if ! terminal_size=$(stty size); then
    printf 'Open deze demo in een interactieve terminal.\n' >&2
    exit 1
fi
read -r rows columns <<< "$terminal_size"
if (( rows < 10 || columns < 35 )); then
    printf 'Maak de terminal minstens 10 regels hoog en 35 kolommen breed.\n' >&2
    exit 1
fi

clear_screen=$'\e[2J\e[H'
clear_line=$'\e[2K'
active_color=$'\e[38;5;16;48;5;220m'
reset_color=$'\e[0m'
message_row=$((rows - 2))
input_row=$((rows - 1))
choices=('1. Eerste keuze' '2. Tweede keuze' '3. Derde keuze' '4. Vierde keuze' '5. Vijfde keuze')
highlight_width=0
for choice in "${choices[@]}"; do
    if (( ${#choice} >= highlight_width )); then
        highlight_width=$((${#choice} + 1))
    fi
done
active=0
confirmed=false

printf '%s' "$clear_screen"
printf 'Demo-menu'
printf '\e[%d;1H%s' "$message_row" 'Dit is een demobericht.'

while true; do
    for i in "${!choices[@]}"; do
        printf '\e[%d;1H%s' "$((i + 3))" "$clear_line"
        if (( i == active )); then
            printf '%s%-*s%s' "$active_color" "$highlight_width" "${choices[i]}" "$reset_color"
        else
            printf '%s' "${choices[i]}"
        fi
    done
    if $confirmed; then
        printf '\e[%d;1H%sKeuze %d ontvangen.' "$message_row" "$clear_line" "$((active + 1))"
        break
    fi
    printf '\e[%d;1H%s' "$input_row" '↑/↓ + Enter, 1–5 direct, q stopt'

    IFS= read -rsn1 key || break
    if [[ $key == $'\e' ]]; then
        IFS= read -rsn1 -t 0.2 prefix || break
        [[ $prefix == '[' || $prefix == O ]] || continue
        IFS= read -rsn1 -t 0.2 direction || continue
        case $direction in
            A) active=$(((active + ${#choices[@]} - 1) % ${#choices[@]})) ;;
            B) active=$(((active + 1) % ${#choices[@]})) ;;
        esac
        continue
    fi

    case $key in
        [1-5])
            active=$((key - 1))
            confirmed=true
            ;;
        '') confirmed=true ;;
        q) break ;;
    esac
done
printf '\e[%d;1H' "$rows"
