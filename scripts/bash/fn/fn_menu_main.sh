#!/usr/bin/env bash

#
# @file:          fn_menu_main.sh
# @author:        lm
# @Last-modified: Thu 2026-12-24 10:50:54 on: 
#

fn_menu_main() {
    local choice

    while true; do
        clear
	tput sc;fn_cal;tput rc
        printf '\n%s\n' "$(t menuTitle)"
		printf '%s\n' "$(fn_menu_show "menu_start")"
		printf '\n'
		printf '%s %s\n' "$(t searchProducts_k)" "$(t searchProducts)"
		printf '%s %s\n' "$(t searchChemicals_k)" "$(t searchChemicals)"
		printf '\n'
        printf '%s. %s\n' "$(t log_k)" "$(t log)"
        printf '%s. %s\n' "$(t showSettings_k)" "$(t showSettings)"
		printf '\n'
		printf '%s. %s\n' "$(t langChoiceTxt_k)" "$(t langChoiceTxt)"
        printf '%s. %s\n' "$(t credits_k)" "$(t credits)"
        printf '%s. %s\n\n' "$(t quit_k)" "$(t quit)"
        printf '%s: ' "$(t choose)"

        fn_readChoice choice || return 0
        [[ -n "$choice" ]] || continue

        case "$choice" in
            "${l[credits_k]}")
                printf '\n%s\n\n' "$(fn_credits)"
                fn_hitAnyKey
                ;;
            "${l[log_k]}")
                fn_menu_log
                ;;
            "${l[showSettings_k]}")
                fn_showSettings
                ;;
			"${l[langChoiceTxt_k]}")
				fn_menuChooseLang
				;;
			"${l[searchProducts_k]}")
				fn_a_searchProducts
				;;
			"${l[searchChemicals_k]}")
				fn_a_searchChemicals
				;;
            "${l[quit_k]}")
                exit 0
                ;;
            '!')
                bash -i || :
                ;;
            *)
                printf -v message '\n%s: %s. %s %s, %s, %s of %s.\n' "$choice" "$(t invalid_choice)" "$(t choose)" "${l[credits_k]}" "${l[log_k]}" "${l[showSettings_k]}" "${l[quit_k]}"
				fn_showMessage "$message" err '' c_x_black
                # fn_hitAnyKey
                ;;
        esac
    done
}
