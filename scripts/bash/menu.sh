#!/usr/bin/env bash

#
# @file:          menu.sh
# @author:        lm
# @Last-modifiedTue 2026-12-22 22:03:44
#

set -Eeuo pipefail

# catch errors in functions and subshells
	readonly menu_pid="$BASHPID"
	trap 'exit 2' USR1

# read the system-specific start directory
	startmap_bestand="$HOME/.grompil-startmap"
	if [[ ! -f "$startmap_bestand" || ! -r "$startmap_bestand" ]] || ! GROMPIL_STARTMAP=$(<"$startmap_bestand") || [[ -z "$GROMPIL_STARTMAP" ]]; then
	    printf 'Vul de startmap in %s in.\n' "$startmap_bestand" >&2
	    exit 1
	fi
	export GROMPIL_STARTMAP

# load settings
	source $GROMPIL_STARTMAP/settings.sh

# load functions
	for bestand in $GROMPIL_STARTMAP/fn/fn_*; do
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

# test begin
	# fn_showMessage "Bestand niet gevonden"
	# fn_showMessage "Wijzigingen opgeslagen" succes '' c_x_black
	# fn_showMessage "Geen openstaande bestellingen" info
	# fn_showMessage "Eigen kleuren" info c_x_blue c_x_white
	# fn_showMessage "missing" xxxx
	# exit
# test end

# run main menu
	fn_menu_main
