#!/usr/bin/env bash"

#
# @file:          fn_showError.sh
# @Last-modified: Sun 2026-12-20 21:01:08
#

fn_showError() {
	
	local msg="${1:-error}"
	local errNr="${2:-1}"
	local color="${3:-c_x_red}"

	printf '\n\e[38;5;%sm%s\e[0m\n' "$color" "$msg"
}