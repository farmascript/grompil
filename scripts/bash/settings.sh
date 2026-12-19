#!/bin/bash

#
# @file:          menu.sh
# @author:        lm
# @Last-modified: Sat 2026-12-19 21:40:42

if [[ -n "${WSL_DISTRO_NAME:-}" || -n "${WSL_INTEROP:-}" ]]; then
    dir_base='/mnt/c/usr/Dropbox/php/grompil/scripts/bash'
else
    dir_base="$HOME/grompil_test/scripts/bash"
fi

# define colors
	colorTxtChoice=226 # geel
	setForegroundColor=$'\033[38;5;226m'	# 226 yellow
	setBackgroundColor=$'\033[48;5;17m'		# 17 blue
	resetColor=$'\033[39;49m'				# reset to default theme foreground and background color

# lang
source "$dir_base/lang/nl.sh"
source "$dir_base/fn/t.sh"