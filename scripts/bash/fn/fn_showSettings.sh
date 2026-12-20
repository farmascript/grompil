#!/bin/bash

#
# @file:          fn_showSettings.sh
# @author:        lm
# @Last-modified: Sun 2026-12-20 12:07:20
#

fn_showSettings() {
	clear
	printf '\n%s\n\n' "${text[menuTitle]}"
	printf '%s\n\n' "$(t "showSettings")"
	printf '  %s: %s\n' "dir_base"		"$dir_base"
	printf '  %s: %s\n' "dir_bash"		"$dir_bash"
	printf '  %s: %s\n' "dir_config"	"$dir_config"
	printf '  %s: %s\n' "dir_logs"		"$dir_logs"
	printf '\n'
	
	fn_hitAnyKey
}