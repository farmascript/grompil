#!/usr/bin/env bash

#
# @file:          fn_showMessage.sh
# @Last-modified: Mon 2026-12-21 22:08:41
#

fn_showMessage() {
	if (( $# < 1 || $# > 4 )); then
		printf 'Gebruik: fn_showMessage message [err|succes|info] [colorBckgrnd] [colorTxt]\n' >&2
		return 2
	fi

	local message=$1 status=${2:-err} default_background
	case $status in
		err) default_background=c_x_red ;;
		succes) default_background=c_x_green ;;
		info) default_background=c_x_black ;;
		*) printf 'fn_showMessage: %s: %s\n' "$(t missingStatus)" "$status" >&2; return 2 ;;
	esac

	local colorBckgrnd=${3:-$default_background} colorTxt=${4:-c_x_white}
	local color_name
	for color_name in "$colorBckgrnd" "$colorTxt"; do
		if [[ ! $color_name =~ ^c_x_[[:alnum:]_]+$ || ! ${!color_name-} =~ ^[0-9]{1,3}$ ]] || (( 10#${!color_name} > 255 )); then
			printf 'fn_showMessage: ongeldige kleur %s\n' "$color_name" >&2
			return 2
		fi
	done

	local terminal_size rows columns
	if ! terminal_size=$(stty size) || ! read -r rows columns <<< "$terminal_size" || (( rows < 3 || columns < 6 )); then
		printf 'fn_showMessage: terminalafmetingen ontbreken.\n' >&2
		return 1
	fi

	local message_row=$((rows - 2)) prompt_row=$((rows - 1))
	local message_width=$((columns - 5))
	local text_color=$'\e[38;5;'"${!colorTxt}m"
	local background_color=$'\e[48;5;'"${!colorBckgrnd}m"
	local clear_line=$'\e[2K' previous_line=$'\e[1F'
	local sgr_pattern=$'\e\\[[0-9;:]*m'
	while [[ $message =~ $sgr_pattern ]]; do
		message=${message//"${BASH_REMATCH[0]}"/}
	done
	message=${message//[[:cntrl:]]/ }
	message=${message:0:message_width}
	printf '\e[%d;1H%s' "$prompt_row" "$clear_line"
	printf '\e[%d;1H%s%s%s %s %s\r\n' \
		"$message_row" \
		"$clear_line" \
		"$text_color" \
		"$background_color" \
		"$message" \
		"$c_reset"

	fn_hitAnyKey '' no_newline
	printf '%s%s%s%s' "$c_reset" "$clear_line" "$previous_line" "$clear_line"
}
