#!/usr/bin/env bash"

#
# @file:          nl.sh
# @Last-modified: Sun 2026-12-20 12:27:01
#

declare -A l=(
    [menuTitle]='gromPil software'
    [menuTitle_c]=c_x_yellow

	[choose]='Kies een optie'

    [credits_k]='c'
    [credits]='credits'

    [log_k]='l'
    [log]='logging functies'

    [back_k]='t'
    [back]='terug'
	[back_c]=c_x_green
	
    [quit_k]='q'
    [quit]='stoppen'
	[quit_c]=c_x_green

    [invalid_choice]='Ongeldige keuze'
	[invalid_choice_c]=c_x_red

	[hit_any_key]='Druk op een toets om door te gaan...'

	[showSettings]='Toon instellingen'
	[showSettings_k]='i'

	[logFileNotFound]='logbestand niet gevonden'
	[logSizeUnit]='bytes'
)