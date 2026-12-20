#
# @file:          fn_menu_log.sh
# @author:        lm
# @Last-modified: Sun 2026-12-20 21:21:46
#

fn_menu_log() {
    local choice errorLogFile logGrootte logFound

    errorLogFile="$dir_logs/error_log"
    if logGrootte=$(stat -c '%s' -- "$errorLogFile" 2>/dev/null); then
        logFound=true
    else
        logFound=false
    fi

    while true; do
        clear
        printf '\n%s\n' "$(t menuTitle)"
		printf '%s\n\n' "$(fn_menu_show "menu_log")"

        if [[ "$logFound" == true ]]; then
            printf '%s: %s %s\n\n%s' "$errorLogFile" "$logGrootte" "$(t logSizeUnit)" "$(t log)"
        else
            printf '%s: %s' "$(t logFileNotFound)" "$errorLogFile"
        fi
        printf '\n\n%s. %s' "$(t back_k)" "$(t back)"
        printf '\n%s. %s\n\n' "$(t quit_k)" "$(t quit)"
        printf '%s: ' "$(t choose)"

        fn_readChoice choice || return 0
        [[ -n "$choice" ]] || continue

        case "$choice" in
            "${l[back_k]}")
                return 0
                ;;
            "${l[quit_k]}")
                exit 0
                ;;
            *)
                printf '\n%s. %s %s of %s.\n' "$(t invalid_choice)" "$(t choose)" "${l[back_k]}" "${l[quit_k]}"
                fn_hitAnyKey
                ;;
        esac
    done
}
