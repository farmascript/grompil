#
# @file:          fn_hitAnyKey.sh
# @author:        lm
# @Last-modified: Sat 2026-12-19 22:24:48
#

fn_hitAnyKey() {
	local prompt="${1-}" key
	[[ -n "$prompt" ]] || prompt="$(t hit_any_key v)"
	printf '%s' "$prompt"
	read -r -s -n 1 key
	printf '\n'
}
