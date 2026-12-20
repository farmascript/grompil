#!/bin/bash

#
# @file:          menu.sh
# @author:        lm
# @Last-modified: Sun 2026-12-20 11:35:51

# define some directories

	if [[ -n "${WSL_DISTRO_NAME:-}" || -n "${WSL_INTEROP:-}" ]]; then
	    dir_base='/mnt/c/usr/Dropbox/php/grompil/scripts/bash'
	else
	    dir_base="$HOME/grompil_test/scripts/bash"
	fi
	
	dir_logs="$dir_base/logs"
	dir_config="$dir_base/config"

# colors with Xterm number"
	c_x_yellow=226
	c_x_green=46
	c_x_cyan=51	
	c_x_red=196
	c_x_blue=21
	c_x_white=15
	
# define color strings
	# c_txt=226 # geel
	# c_fg=$'\033[38;5;226m'	# 226 yellow
	# c_bg=$'\033[48;5;17m'	# 17 blue
	c_reset=$'\033[39;49m'	# reset to default theme foreground and background color



# lang
source "$dir_base/lang/nl.sh"
source "$dir_base/fn/t.sh"