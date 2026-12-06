menu_log() {
	local txtLog txtEmptyLog txtBack logGrootte logOptie keuze dummy
	printf -v txtLog '%s%s%s%s' "$setForegroundColor" "$setBackgroundColor" "${l[show_log]}" "$resetColor"
	printf -v txtEmptyLog '%s%s%s%s' "$setForegroundColor" "$setBackgroundColor" "${l[empty_log]}" "$resetColor"
	printf -v txtBack '%s%s%s%s' "$setForegroundColor" "$setBackgroundColor" "${l[back]}" "$resetColor"

	while true; do
		clear || return
		toon_banner || return
		if logGrootte=$(stat -c '%s' -- "$errorLogFile" 2>/dev/null); then
			logOptie="$txtLog [$errorLogFile ($logGrootte ${l[log_size_unit]})]"
		else
			logOptie="$txtLog [$errorLogFile (${l[not_available]})]"
		fi

		keuze=$(gum choose --header "${l[log_menu]}"$'\n' --label-delimiter '|' \
			"$logOptie|choiceToonLog" \
			"$txtEmptyLog"$'\n'"|emptyLog" \
			"$txtBack|choiceBack"
		) || return

		case "$keuze" in
			choiceToonLog)
				if ! tail -n 40 -- "$errorLogFile"; then
					printf '%s\n' "${l[log_not_readable]}" >&2
				fi
				;;
			emptyLog)
				if : > "$errorLogFile"; then
					printf '%s\n' "${l[log_cleared]}"
				else
					printf '%s\n' "${l[log_not_cleared]}" >&2
				fi
				;;
			choiceBack)
				return 0
				;;
		esac

		printf '\n'
		read -r -p "${l[continue_prompt]}" dummy || return
	done
}
