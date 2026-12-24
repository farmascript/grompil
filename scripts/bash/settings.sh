#!/usr/bin/env bash

#
# @file:          menu.sh
# @author:        lm
# @Last-modifiedThu 2026-12-24 20:31:33

# define system location
	if [[ -n "${WSL_DISTRO_NAME:-}" || -n "${WSL_INTEROP:-}" ]]; then
	    dir_base='/mnt/c/usr/Dropbox/php/grompil'
	    dir_dropbox='/mnt/c/usr/Dropbox/'
	else
	    dir_base="$HOME/grompil_test"
	    dir_dropbox=''
	fi

# define some directories
	dir_logs="$dir_base"
	dir_config="$dir_base/scripts/bash"
	dir_bash="$dir_base/scripts/bash"
	dir_lang="$dir_bash/lang"
	dir_farmaFiles=/mnt/c/usr/dropbox/ff_exp/results

# define some files
	f_cnk_omschr=$dir_farmaFiles/uitvoer.txt
	f_cnk_chemic=$dir_farmaFiles/uitvoer_chem.txt
	f_langChoice=$dir_config/langChoice.txt

	f_apb_tar_names=$dir_dropbox/apb_files/tar/full/tarcpl/TAR15a02.txt

# colors with Xterm number"
	c_x_yellow=226
	c_x_green=46
	c_x_cyan=51	
	c_x_red=196
	c_x_blue=21
	c_x_white=15
	c_x_black=0

# define color strings
	# c_txt=226 # geel
	# c_fg=$'\033[38;5;226m'	# 226 yellow
	# c_bg=$'\033[48;5;17m'	# 17 blue
	c_reset=$'\033[39;49m'	# reset to default theme foreground and background color

# define some settings
	defaultLang='nl'
