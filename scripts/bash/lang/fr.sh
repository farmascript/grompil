#!/usr/bin/env bash


#
# @file:          fr.sh
# @Last-modified: Sun 2026-12-20 21:45:24
#


declare -gA l=(
    [menuTitle]='Logiciel gromPil'
    [menuTitle_c]=c_x_yellow

    [choose]='Choisissez une option'

    [credits_k]='c'
    [credits]='crédits'
	[credits_c]=c_x_green

    [log_k]='g'
    [log]='gestion du journal'

    [back_k]='r'
    [back]='retour'
    [back_c]=c_x_green

    [quit_k]='q'
    [quit]='quitter'
    [quit_c]=c_x_green

    [invalid_choice]='choix non valide'
    [invalid_choice_c]=c_x_red

    [hit_any_key]='appuyez sur une touche pour continuer...'

    [showSettings]='afficher les paramètres'
    [showSettings_k]='p'

    [logFileNotFound]='fichier journal introuvable'
    [logSizeUnit]='octets'
    [logShow]=' afficher le fichier journal'
    [logEmpty]='vider le fichier journal'

    [menu_start]='Accueil'
    [menu_log]='journal'
    [menu_lang]='choix de la langue'
	
	[langChoiceTxt]='choix de la langue'
	[langChoiceTxt_k]='l'
	[langChoiceTxt_c]=c_x_green

)
