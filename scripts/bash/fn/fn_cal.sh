#!/bin/bash

#
# @file:          fn_cal.sh
# @author:        lm
# @Last-modified: Thu 2026-12-24 20:36:50
#

fn_cal() {
    local rij=0 kolom kalender regel zichtbaar breedte max_breedte=0 schermbreedte
    local index maand_index maand jaar titel dag rest kalender_commando
    local ansi_re=$'\033''\[[0-9;]*m'
    local header_re='^[[:space:]]*([[:alpha:]]+)[[:space:]]+([0-9]{4})[[:space:]]*$'
    local -a regels
    local -a maanden=(January February March April May June July August September October November December)

    case $# in
        0) ;;
        2)
            if [[ ! $1 =~ ^[0-9]+$ || ! $2 =~ ^[0-9]+$ ]]; then
                printf 'fn_cal: row and column must be non-negative integers.\n' >&2
                return 2
            fi
            rij=$((10#$1))
            kolom=$((10#$2))
            ;;
        *)
            printf 'Usage: fn_cal [row column]\n' >&2
            return 2
            ;;
    esac

    if command -v ncal >/dev/null 2>&1; then
        kalender_commando='LC_ALL=C ncal -w -M'
    elif command -v cal >/dev/null 2>&1 &&
            [[ $(LC_ALL=C cal --help 2>&1) == *--vertical* ]]; then
        kalender_commando='LC_ALL=C cal --vertical --monday --week --color=always'
    else
        printf 'fn_cal: ncal or cal with --vertical support is required.\n' >&2
        return 1
    fi

    if ! kalender=$(script -q -e -c "$kalender_commando" /dev/null </dev/null); then
        printf 'fn_cal: could not generate the calendar.\n' >&2
        return 1
    fi
    mapfile -t regels <<< "$kalender"

    regel=${regels[0]%$'\r'}
    if [[ ! $regel =~ $header_re ]]; then
        printf 'fn_cal: unexpected calendar header.\n' >&2
        return 1
    fi
    maand=${BASH_REMATCH[1]}
    jaar=${BASH_REMATCH[2]}
    titel=''
    for maand_index in "${!maanden[@]}"; do
        if [[ $maand == "${maanden[$maand_index]}" ]]; then
            # lang-check: calMonth1 calMonth2 calMonth3 calMonth4 calMonth5 calMonth6 calMonth7 calMonth8 calMonth9 calMonth10 calMonth11 calMonth12
            maand=$(t -nocol "calMonth$((maand_index + 1))") || return
            titel="$maand $jaar"
            break
        fi
    done
    if [[ -z "$titel" ]]; then
        printf 'fn_cal: unknown calendar month.\n' >&2
        return 1
    fi

    for index in "${!regels[@]}"; do
        regel=${regels[$index]%$'\r'}
        if [[ $regel =~ ^(Su|Mo|Tu|We|Th|Fr|Sa)([[:space:]].*)$ ]]; then
            dag=${BASH_REMATCH[1]}
            rest=${BASH_REMATCH[2]}
            # lang-check: calDaySu calDayMo calDayTu calDayWe calDayTh calDayFr calDaySa
            dag=$(t -nocol "calDay$dag") || return
            regel="$dag$rest"
        fi
        regels[$index]=$regel
        if (( index > 0 )); then
            zichtbaar=$regel
            while [[ $zichtbaar =~ $ansi_re ]]; do
                zichtbaar=${zichtbaar/"${BASH_REMATCH[0]}"/}
            done
            breedte=${#zichtbaar}
            if (( breedte > max_breedte )); then
                max_breedte=$breedte
            fi
        fi
    done
    if (( ${#titel} > max_breedte )); then max_breedte=${#titel}; fi
    printf -v 'regels[0]' '%*s%s' "$(( (max_breedte - ${#titel}) / 2 ))" '' "$titel"

    if (( $# == 0 )); then
        schermbreedte=$(tput cols) || return
        kolom=$(( (schermbreedte - max_breedte) / 2 ))
        if (( kolom < 0 )); then kolom=0; fi
    fi

    for regel in "${regels[@]}"; do
        regel=${regel%$'\r'}
        tput cup "$rij" "$kolom" || return
        printf '%s' "$regel"
        rij=$((rij + 1))
    done

    tput cup "$rij" 0
}
