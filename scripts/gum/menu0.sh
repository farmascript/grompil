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

taal_beschikbaar() {
	[[ $1 =~ ^[a-z]{2}$ && -f $dirLang/$1.sh && -r $dirLang/$1.sh ]]
}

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
	if ! taal_beschikbaar "$taal"; then
		printf 'Onbekende of onbeschikbare taal: %s\n' "$taal" >&2
		exit 2
	fi
	source "$dirLang/$taal.sh"

# define colors
	colorTxtChoice=226 # geel
	setForegroundColor=$'\033[38;5;226m'	# 226 yellow
	setBackgroundColor=$'\033[48;5;17m'		# 17 blue
	resetColor=$'\033[39;49m'				# reset to default theme foreground and background color

# safety test
	if ! command -v gum >/dev/null 2>&1; then
		printf '%s\n' "${l[gum_not_found]}" >&2
		exit 1
	fi

source "$dirGum/menu-banner.sh"
source "$dirGum/menu-log.sh"
source "$dirGum/menu-pharmacy.sh"

kies_taal() {
	local bestand code keuze
	local -a talen=()
	for bestand in "$dirLang"/*.sh; do
		code=${bestand##*/}
		code=${code%.sh}
		if taal_beschikbaar "$code"; then
			talen+=("$code")
		fi
	done
	(( ${#talen[@]} > 0 )) || return 0
	keuze=$(gum choose --header "${l[choose_language]}" --selected "$taal" -- "${talen[@]}") || return 0
	taal_beschikbaar "$keuze" || return 0
	source "$dirLang/$keuze.sh"
	taal=$keuze
}

while true; do
	clear

	toon_banner

	printf -v txtPharmacy '%s%s%s%s' "$setForegroundColor" "$setBackgroundColor" "${l[pharmacy_menu]}" "$resetColor"
	printf -v txtLogMenu '%s%s%s%s' "$setForegroundColor" "$setBackgroundColor" "${l[log_menu]}" "$resetColor"
	printf -v txtLanguage '%s%s%s%s' "$setForegroundColor" "$setBackgroundColor" "${l[language]}" "$resetColor"
	printf -v textExit '%s%s%s%s' "$setForegroundColor" "$setBackgroundColor" "${l[exit]}" "$resetColor"

	if ! keuze=$(gum choose --header "${l[choose_action]}"$'\n' --label-delimiter '|' \
		"$txtPharmacy|choicePharmacy" \
		"$txtLogMenu|choiceLogMenu" \
		"$txtLanguage"$'\n'"|choiceLanguage" \
		"$textExit|choiceExit"
	); then
		break
	fi

	case "$keuze" in
		choicePharmacy) menu_pharmacy ;;
		choiceLogMenu) menu_log || break ;;
		choiceLanguage) kies_taal ;;
		choiceExit) break ;;
	esac
done
