#
# @file:          fn_menu_dummy.sh
# @author:        lm
# @Last-modified: Sat 2026-12-26 09:06:29
#

fn_menu_dummy() {
	local choice errorLogFile logGrootte logFound

	errorLogFile="$dir_logs/error_log"


	while true; do
		clear

		printf '\n%s\n%s\n\n' \
			"$(t menuTitle)" \
			"$(fn_menu_show menu_log)"

		if logGrootte=$(stat -c '%s' -- "$errorLogFile" 2>/dev/null); then
				printf '%s: %s %s\n\n%s' "$errorLogFile" "$logGrootte" "$(t logSizeUnit)" "$(t log)"
		else
				printf '%s: %s' "$(t logFileNotFound)" "$errorLogFile"
		fi

		printf '\n\n'

		printf '%s. %s\n' \
			"$(t back_k)" "$(t back)" \
			"$(t quit_k)" "$(t quit)" 

		printf '\n%s ' "$(t choose)" 
		fn_readChoice choice || return 0
		
		[[ -n "$choice" ]] || continue

		case "$choice" in
			"$(t back_k)")
				return 0
				;;
			"$(t quit_k)")
				exit 0
				;;
			*)
				printf '\n%s. %s:  %s, %s\n' \
					"$(t invalid_choice)" \
					"$(t choose)" \
					"$(t back_k)" \
					"$(t quit_k)"
				fn_hitAnyKey
				;;
		esac
		
	done
}
