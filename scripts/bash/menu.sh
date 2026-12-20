#!/bin/bash

#
# @file:          menu.sh
# @author:        lm
# @Last-modifiedSun 2026-12-20 19:16:32
#

set -Eeuo pipefail

# catch errors in functions and subshells
	readonly menu_pid="$BASHPID"
	trap 'exit 2' USR1

# load settings
	source ./settings.sh

# load functions
	for bestand in fn/fn_*; do
	    [[ -f "$bestand" ]] || continue
	    source "$bestand"
	done

# get default language from settings
	lang="${defaultLang:-nl}"

# lang last used
	if [[ -f "$f_langChoice" ]]; then
	    lang=$(<"$f_langChoice")
	else
	    lang=$defaultLang
	fi
	source "$dir_lang/$lang.sh"

# establish lang
	# fn_menuChooseLang

# run main menu
	fn_menu_main
