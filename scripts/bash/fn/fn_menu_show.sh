#!/usr/bin/env bash"

#
# @file:          fn_menu_show.sh
# @Last-modified: Sun 2026-12-20 21:22:47
#

fn_menu_show() {

	local key=${1-}
	[[ $# == 1 && -n $key ]] || _t_error 'Expected one non-empty translation key.'
	[[ ${l[$key]+defined} ]] || _t_error "Undefined translation key '$key'."

	local title=${l[$key]}
	local title_color=$'\e[38;5;'"${c_x_green}m"
	local title_reset=$'\e[0m'

	printf '\nmenu %s** %s **%s\n' "$title_color" "$title" "$title_reset"
}
