#!/bin/bash

#
# @file:          fn_menu_main.sh
# @author:        lm
# @Last-modified: Sat 2026-12-19 22:32:44
#

function fn_menu_main() {


while true; do 

clear
printf '\n%s\n\n' "$(t menu_title v)"

printf '%s. %s\n' "$(t credits k)"	"$(t credits v)"
printf '%s. %s\n' "$(t log k)"		"$(t log v)"
printf '\n%s. %s\n' "$(t back k)"	"$(t back v)"
printf "%s. %s\n" "$(t quit k)"		"$(t quit v)"

	while true; do
		printf "\n%s: " "$(t choose v)"
		if ! IFS= read -r -s -n 1 choice; then
			printf '\n'
			break
		fi
		printf "%s\n" "$choice"
		case "$choice" in

			$(t credits k))	printf '\n%s\n\n' "$(fn_credits)" ;;
			$(t log k))		printf '\n%s\n\n' "$(t log v)" ;;
			$(t back k))	break 1;;
			$(t quit k))	exit ;;

			*) printf "\n%s. %s %s, %s, %s of %s.\n" "$(t invalid_choice v)" "$(t choose v)" "$(t credits k)" "$(t log k)" "$(t back k)" "$(t quit k)" ;;
		esac
		fn_hitAnyKey 
		break
	done
done

}

