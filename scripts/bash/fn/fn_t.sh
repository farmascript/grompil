#!/usr/bin/env bash

#
# @file:          fn_t.sh
# @author:        lm
# @Last-modified: Wed 2026-12-23 12:33:28
#

# Keep translations available when this file is loaded before the language file.

declare -A l

_t_error() {
	printf 't: %s\n' "$1" >&2
	local target_pid="${menu_pid:-$BASHPID}"
	if [[ "$BASHPID" != "$target_pid" ]]; then
		kill -s USR1 "$target_pid"
	fi
	exit 2
}

# function is named t, fn_t is too long
t() {

	local key='' color_key color_name color no_color=false
	case $# in
		1) key=$1 ;;
		2)
			if [[ $1 == -nocol ]]; then
				key=$2
				no_color=true
			elif [[ $2 == -nocol ]]; then
				key=$1
				no_color=true
			else
				_t_error 'Expected a translation key and optional -nocol.'
			fi
			;;
		*) _t_error 'Expected a translation key and optional -nocol.' ;;
	esac
	[[ -n "$key" ]] || _t_error 'Expected one non-empty translation key.'
	[[ ${l[$key]+defined} ]] || _t_error "Undefined translation key '$key'."

	if [[ "$key" == *_k ]]; then
		[[ -n "${l[$key]}" ]] || _t_error "Empty keyboard key '$key'."
		printf '%s' "${l[$key]}"
	elif [[ "$no_color" == true ]]; then
		printf '%s' "${l[$key]}"
	else
		color_key="${key}_c"
		color_name="${l[$color_key]-c_x_white}"
		[[ "$color_name" =~ ^c_x_[a-zA-Z0-9_]+$ ]] || _t_error "Invalid color reference '$color_name' in '$color_key'."
		[[ -v "$color_name" ]] || _t_error "Undefined settings color '$color_name'."
		color="${!color_name}"
		[[ "$color" =~ ^[0-9]{1,3}$ ]] && (( 10#$color <= 255 )) \
			|| _t_error "Invalid xterm color '$color' in '$color_name'; expected 0-255."
		[[ ${c_reset+defined} ]] || _t_error "Undefined settings variable 'c_reset'."
		printf '\033[38;5;%sm%s%s' "$color" "${l[$key]}" "$c_reset"
	fi
}
