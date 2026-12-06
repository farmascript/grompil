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
	taal=nl
	while getopts ':l:' optie; do
		case "$optie" in
			l) taal=$OPTARG ;;
			*) printf 'Gebruik: %s [-l taalcode]\n' "${0##*/}" >&2; exit 2 ;;
		esac
	done
	shift "$((OPTIND - 1))"
	if (( $# > 0 )); then
		printf 'Gebruik: %s [-l taalcode]\n' "${0##*/}" >&2
		exit 2
	fi
	if [[ ! $taal =~ ^[a-z]{2}$ || ! -r $dirLang/$taal.sh ]]; then
		printf 'Onbekende of onbeschikbare taal: %s\n' "$taal" >&2
		exit 2
	fi
	source "$dirLang/$taal.sh"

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

source "$dirGum/menu-banner.sh"
source "$dirGum/menu-log.sh"

while true; do
	clear

	toon_banner

	if ! keuze=$(gum choose --header "${l[choose_action]}"$'\n' --label-delimiter '|' \
		"$txtLogMenu"$'\n'"|choiceLogMenu" \
		"$textExit|choiceExit"
	); then
		break
	fi

	case "$keuze" in
		choiceLogMenu) menu_log || break ;;
		choiceExit) break ;;
	esac
done
