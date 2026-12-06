#!/usr/bin/env bash

set -euo pipefail

# version
	version='0.0.4'

# define arrays
	declare -A l

# define files
	errorLogFile="$HOME/grompil_test/error_log"

# define dirs
	dirGum="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
	dirLang="$dirGum/lang"

# get lang
	source "$dirLang/nl.sh"

# define colors
	colorTxtChoice=226 # geel
	setForegroundColor=$'\033[38;5;226m'	# 226 yellow
	setBackgroundColor=$'\033[48;5;17m'		# 17 blue
	resetColor=$'\033[39;49m'				# reset to default theme foreground and background color

# define menu texts
	printf -v txtLogMenu '%s%s%s%s' "$setForegroundColor" "$setBackgroundColor" "${l[log_menu]}" "$resetColor"
	printf -v textExit 		'%s%s%s%s' "$setForegroundColor" "$setBackgroundColor" "${l[exit]}" "$resetColor"

# safety test
	if ! command -v gum >/dev/null 2>&1; then
		printf '%s\n' "${l[gum_not_found]}" >&2
		exit 1
	fi

source "$dirGum/menu-log.sh"

while true; do
	clear

	gum style \
		--foreground 212 --border-foreground 212 --border double \
		--align center --width 50 --margin "1 2" --padding "1 2" \
		"${l[menu_title]}" \
		"${l[version]} $version"

	if ! keuze=$(gum choose --header "${l[choose_action]}"$'\n' --label-delimiter '|' \
		"$txtLogMenu|choiceLogMenu" \
		"$textExit|choiceExit"
	); then
		break
	fi

	case "$keuze" in
		choiceLogMenu) menu_log || break ;;
		choiceExit) break ;;
	esac
done
