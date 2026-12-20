#
# @file:          fn_menu_log.sh
# @author:        lm
# @Last-modified: Sun 2026-12-20 12:31:10
#

fn_menu_log() {
    local key choice
    local -A text

    for key in menuTitle logSizeUnit logFileNotFound log choose back_k back quit_k quit invalid_choice; do
        text[$key]=$(t "$key") || exit "$?"	
    done

	errorLogFile="$dir_logs/error_log"
	if logGrootte=$(stat -c '%s' -- "$errorLogFile" 2>/dev/null); then
            logOptie="$errorLogFile: $logGrootte ${text[logSizeUnit]}"
    else
            logOptie="${text[logFileNotFound]}: $errorLogFile"
    fi

	

    while true; do
        clear
		printf '\n%s\n\n' "${text[menuTitle]}"
		printf '\n%s\n\n' "$logOptie"
        printf '%s\n\n' "${text[log]}"
        printf '%s. %s\n' "${text[back_k]}" "${text[back]}"
        printf '%s. %s\n' "${text[quit_k]}" "${text[quit]}"
        printf '\n%s: ' "${text[choose]}"

        fn_readChoice choice || return 0
        [[ -n "$choice" ]] || continue	# if <CR> was entered, just re-display the menu

        case "$choice" in
            "${text[back_k]}")
                return 0
                ;;
            "${text[quit_k]}")
                exit 0
                ;;
            *)
                printf '\n%s. %s %s of %s.\n' "${text[invalid_choice]}" "${text[choose]}" "${text[back_k]}" "${text[quit_k]}"
                fn_hitAnyKey
                ;;
        esac
    done
}
