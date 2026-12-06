toon_banner() {
	gum style \
		--foreground 212 --border-foreground 212 --border normal \
		--align center --width 64 --margin "1 2" --padding "0 2" \
		"${l[menu_title]} · ${l[version]} $version"
}
