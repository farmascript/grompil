#!/usr/bin/env bash"

#
# @file:          fn_menuChooseLang.sh
# @Last-modified: Sun 2026-12-20 21:14:47
#

fn_menuChooseLang() {
	local choice lang

	while true; do
		clear
		printf '\n%s\n' "$(t menuTitle)"
		printf '%s\n\n' "$(fn_menu_show "menu_lang")"
		printf '%s. %s\n' 'n' 'Nederlands'
		printf '%s. %s\n' 'f' 'Français'
		printf '\n'
		printf '%s: ' "$(t choose)"

		fn_readChoice choice || return 0
		[[ -n "$choice" ]] || continue

		case "$choice" in
			'n')
				lang=nl
				break
				;;
			'f')
				lang=fr
				break
				;;
			*)
				printf '\n%s. %s %s of %s.\n' "$(t invalid_choice)" "$(t choose)" 'n' 'f'
				fn_hitAnyKey
				;;
		esac
	done

	source "$dir_bash/lang/$lang.sh"

	printf '%s\n' "$lang" > $f_langChoice

}