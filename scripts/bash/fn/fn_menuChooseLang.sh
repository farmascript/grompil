#!/usr/bin/env bash"

#
# @file:          fn_menuChooseLang.sh
# @Last-modified: Fri 2026-12-25 20:21:02
#

fn_menuChooseLang() {
	local choice lang

	while true; do
		clear

        printf '\n%s\n%s\n\n' \
            "$(t menuTitle)" \
            "$(fn_menu_show menu_lang)"

        printf '%s. %s\n' \
            n Nederlands \
            f Français \
            e English

		printf '\n%s: '		"$(t choose)"

		fn_readChoice choice || return 0
		[[ -n "$choice" ]] || continue

        case "$choice" in
            '') continue ;;
            n)  lang=nl ;;
            f)  lang=fr ;;
            e)  lang=en ;;
            *)
				printf '\n%s. %s %s,%s,%s.\n' "$(t invalid_choice)" "$(t choose)" n f e
                fn_hitAnyKey
                continue
                ;;
        esac

        source "$dir_lang/$lang.sh" || return
        printf '%s\n' "$lang" > "$f_langChoice" || return
        return 0

	done
}