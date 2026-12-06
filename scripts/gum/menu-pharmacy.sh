menu_pharmacy() {
	local keuze
	local kleur="$setForegroundColor$setBackgroundColor"

	while true; do
		clear || return
		toon_banner || return

		keuze=$(gum choose --header "${l[pharmacy_menu]}"$'\n' --label-delimiter '|' \
			"$kleur${l[pharmacy_dispense_without_prescription]}$resetColor|dispenseWithoutPrescription" \
			"$kleur${l[pharmacy_dispense_with_prescription]}$resetColor"$'\n'"|dispenseWithPrescription" \
			"$kleur${l[pharmacy_view_order_lists]}$resetColor|viewOrderLists" \
			"$kleur${l[pharmacy_send_orders]}$resetColor|sendOrders" \
			"$kleur${l[pharmacy_check_deliveries]}$resetColor"$'\n'"|checkDeliveries" \
			"$kleur${l[pharmacy_manage_patients]}$resetColor"$'\n'"|managePatients" \
			"$kleur${l[back]}$resetColor|choiceBack"
		) || return 0

		if [[ $keuze == choiceBack ]]; then
			return 0
		fi
		# De overige keuzes blijven in dit menu tot hun acties zijn ingevuld.
	done
}
