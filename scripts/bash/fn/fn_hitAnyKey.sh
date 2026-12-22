#
# @file:          fn_hitAnyKey.sh
# @author:        lm
# @Last-modified: Sun 2026-12-20 10:17:27
#

fn_hitAnyKey() {
	local prompt="${1-}" key
	if [[ -z "$prompt" ]]; then
		prompt=$(t hit_any_key) || exit "$?"
	fi
	printf '%s' "$prompt"
	read -r -s -n 1 key
	if [[ ${2-} != no_newline ]]; then
		printf '\n'
	fi
}
