#!/usr/bin/env bash

set -euo pipefail

# define arrays
	declare -A l

# define files
	errorLogFile="$HOME/grompil_test/error_log"

# define dirs
	dirGum="$HOME/grompil_test/scripts/gum"
	dirLang="$dirGum/lang"

# get lang
	source "$dirLang/nl.sh"

# define colors
	colorTxtChoice=226 # geel (ANSI-kleurcode 0-255)
	setForegroundColor=$'\033[38;5;226m'
	setBackgroundColor=$'\033[48;5;17m'
	resetColor=$'\033[39;49m'

# define menu texts
	printf -v txtLog '%s%s%s%s' "$setForegroundColor" "$setBackgroundColor" "${l[show_log]}" "$resetColor"
	printf -v txtEmptyLog '%s%s%s%s' "$setForegroundColor" "$setBackgroundColor" "${l[empty_log]}" "$resetColor"
	printf -v textExit '%s%s%s%s' "$setForegroundColor" "$setBackgroundColor" "${l[exit]}" "$resetColor"

# safety test
	if ! command -v gum >/dev/null 2>&1; then
		printf "${l[gum_not_found]}\n" >&2
		exit 1
	fi

#version
	version='0.0.1'


while true; 
do
	clear
	
	# check grootte van het logbestand
	if logGrootte=$(stat -c '%s' -- "$errorLogFile" 2>/dev/null); then
		logOptie="$txtLog [$errorLogFile ($logGrootte bytes)]"
	else
		logOptie="$txtLog [$errorLogFile (niet beschikbaar)]"
	fi

	# splash banner
	gum style \
		--foreground 212 --border-foreground 212 --border double \
		--align center --width 50 --margin "1 2" --padding "1 2" \
		"${l[menu_title]}" \
		"${l[version]} $version"



	if ! keuze=$(gum choose --header $'Kies een actie\n' --label-delimiter '|' \
		"$logOptie|choiceToonLog" \
		"$txtEmptyLog|emptyLog" \
		"$textExit|choiceExit" \
		); \
	then
		break
	fi

	case "$keuze" in
		'choiceToonLog')
			if ! tail -n 40 -- "$errorLogFile"; then
				printf "${l[log_not_readable]}\n" >&2
			fi
			;;
		'emptyLog')
			if ! > "$errorLogFile"; then
				printf "${l[log_not_cleared]}\n" >&2
			else
				printf "${l[log_cleared]}\n"
			fi
			;;
		'choiceExit')
			break
			;;
	esac

	printf '\n'
	read -r -p "${l[continue_prompt]}" dummy

done

printf '\n'
read -r -p "${l[continue_prompt]}" dummy
