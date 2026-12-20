#!/bin/bash

#
# @file:          fn_menu_main.sh
# @author:        lm
# @Last-modified: Sun 2026-12-20 11:31:42
#

fn_menu_main() {
    local key choice
    local -A text
    for key in menuTitle choose credits_k credits log_k log showSettings_k showSettings quit_k quit invalid_choice; do
        text[$key]=$(t "$key") || exit "$?"
    done

    while true; do
        clear
        printf '\n%s\n\n' "${text[menuTitle]}"
        printf '%s. %s\n' "${text[credits_k]}" "${text[credits]}"
        printf '%s. %s\n' "${text[log_k]}" "${text[log]}"
		printf '%s. %s\n' "${text[showSettings_k]}" "${text[showSettings]}"
        printf '\n%s. %s\n' "${text[quit_k]}" "${text[quit]}"
        printf '\n%s: ' "${text[choose]}"

        fn_readChoice choice || return 0
        [[ -n "$choice" ]] || continue	# if <CR> was entered, just re-display the menu

        case "$choice" in
            "${text[credits_k]}")
                printf '\n%s\n\n' "$(fn_credits)"
                fn_hitAnyKey
                ;;
            "${text[log_k]}")
                fn_menu_log
                ;;
			"${text[showSettings_k]}")
                fn_showSettings
                ;;
            "${text[quit_k]}")
                exit 0
                ;;
            '!')
                bash -i || :
                ;;
            *)
                printf '\n%s. %s %s, %s of %s.\n' "${text[invalid_choice]}" "${text[choose]}" "${text[credits_k]}" "${text[log_k]}" "${text[quit_k]}"
                fn_hitAnyKey
                ;;
        esac
    done
}
