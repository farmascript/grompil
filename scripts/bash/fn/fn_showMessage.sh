#!/usr/bin/env bash"

#
# @file:          fn_showMessages.sh
# @Last-modified: Mon 2026-12-21 20:55:45
#

fn_showMessages() {
	
	local msg="${1:-error}"
	local errNr="${2:-1}"
	local color="${3:-c_x_red}"
	local line=

	printf '\n\e[38;5;%sm%s\e[0m\n' "$color" "$msg"
}