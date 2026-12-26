#!/usr/bin/env bash"

#
# @file:          nl.sh
# @Last-modified: Sat 2026-12-26 09:36:15
#

declare -gA l=(
	[menuTitle]='gromPil software'
	[menuTitle_c]=c_x_yellow

	[choose]='Kies een optie'

	[credits_k]='r'
	[credits]='credits'
	[credits_c]=c_x_green

	[log_k]='l'
	[log]='logging functies'

	[back_k]='t'
	[back]='terug'
	[back_c]=c_x_green
	
	[quit_k]='q'
	[quit]='stoppen'
	[quit_c]=c_x_green

	[invalid_choice]='ongeldige keuze'
	[invalid_choice_c]=c_x_red

	[hit_any_key]='druk op een toets om door te gaan...'

	[showSettings]='toon instellingen'
	[showSettings_k]='i'

	[logFileNotFound]='logbestand niet gevonden'
	[logSizeUnit]='bytes'
	[logShow]=' logbestand tonen'
	[logShow_k]='t'
	[logEmpty]='logbestand leegmaken'
	[logEmpty_k]='l'

	[menu_start]='Start'
	[menu_log]='logging'
	[menu_lang]='taalkeuze'
	
	[langChoiceTxt]='taalkeuzes'
	[langChoiceTxt_k]='t'
	[langChoiceTxt_c]=c_x_green

	[searchProducts]='zoek producten'
	[searchProducts_k]='z'
	[searchChemicals]='zoek chemicaliën'
	[searchChemicals_k]='c'

	[missingStatus]='status ontbreekt'

	[calDaySu]='zo'
	[calDayMo]='ma'
	[calDayTu]='di'
	[calDayWe]='wo'
	[calDayTh]='do'
	[calDayFr]='vr'
	[calDaySa]='za'
	[calMonth1]='januari'
	[calMonth2]='februari'
	[calMonth3]='maart'
	[calMonth4]='april'
	[calMonth5]='mei'
	[calMonth6]='juni'
	[calMonth7]='juli'
	[calMonth8]='augustus'
	[calMonth9]='september'
	[calMonth10]='oktober'
	[calMonth11]='november'
	[calMonth12]='december'

	[dummy]='dummy'
	[dummy_k]=d
	[menu_dummy]='dummy menu'
)
