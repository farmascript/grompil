#!/usr/bin/env bash

#
# @file:          fn_menu_main.sh
# @author:        lm
# @Last-modified: Sat 2026-12-26 09:14:38
#

fn_menu_main() {
	local choice message

	while true; do
		clear

	tput sc;fn_cal;tput rc

		printf '\n%s\n' "$(t menuTitle)"
		printf '%s\n' "$(fn_menu_show "menu_start")"

		printf '\n'

		printf '%s. %s\n' \
			"$(t searchProducts_k)" "$(t searchProducts)" \
			"$(t searchChemicals_k)" "$(t searchChemicals)"

		printf '\n'

		printf '%s. %s\n' \
			"$(t log_k)" "$(t log)" \
			"$(t showSettings_k)" "$(t showSettings)"

		printf '%s. %s\n' \
			"$(t dummy_k)" "$(t dummy)" \

		printf '%s. %s\n' \
			"$(t langChoiceTxt_k)" "$(t langChoiceTxt)" \
		 	"$(t credits_k)" "$(t credits)" \
			"$(t quit_k)" "$(t quit)"

		printf '\n%s: ' "$(t choose)"
		fn_readChoice choice || return 0

		[[ -n "$choice" ]] || continue

		case "$choice" in
			"$(t credits_k)")
				printf '\n%s\n\n' "$(fn_credits)"
				fn_hitAnyKey
				;;
			"$(t log_k)")
				fn_menu_log
				;;
			"$(t showSettings_k)")
				fn_showSettings
				;;
			"$(t dummy_k)")
				fn_menu_dummy
				;;
			"$(t langChoiceTxt_k)")
				fn_menuChooseLang
				;;
			"$(t searchProducts_k)")
				fn_a_searchProducts
				;;
			"$(t searchChemicals_k)")
				fn_a_searchChemicals
				;;
			"$(t quit_k)")
				exit 0
				;;
			'!')
				bash -i || :
				;;
			*)
				printf -v message '\n%s: %s. %s %s,%s,%s,%s,%s,%s.\n' "$choice" "$(t invalid_choice)" \
					"$(t choose)" \
					"$(t credits_k)" \
					"$(t log_k)" \
					"$(t showSettings_k)" \
					"$(t langChoiceTxt_k)" \
					"$(t searchProducts_k)"\
					"$(t quit_k)"
				fn_showMessage "$message" err '' c_x_black
				;;
		esac
	done
}
