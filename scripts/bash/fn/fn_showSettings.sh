#!/usr/bin/env bash

#
# @file:          fn_showSettings.sh
# @author:        lm
# @Last-modified: Mon 2026-12-21 20:52:36
#

fn_showSettings() {
	clear
	printf '\n%s\n\n' "$(t menuTitle)"
	printf '%s\n\n' "$(t showSettings)"

	local name
	
	for name in \
		dir_base \
		dir_bash \
		dir_config \
		dir_lang \
		dir_logs \
		'' \
		f_langChoice \
		f_cnk_omschr \
		f_cnk_chemic \
		'' \
		defaultLang \
		''; \
		do
			if [[ -z $name ]]; then
				printf '\n'
			else
				printf '  %s:\t %s\n' "$name" "${!name}"
			fi
		done
	
	fn_hitAnyKey
}
