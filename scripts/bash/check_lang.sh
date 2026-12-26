#!/usr/bin/env bash
# Controleer vertaalsleutels zonder de menu's uit te voeren.
# Gebruik: bash check_lang.sh [basismap]
# Exitstatus: 0 = in orde, 1 = ontbrekende/lege/ongebruikte keys,
#             2 = controle niet volledig mogelijk.
# Ontbrekende keys worden automatisch toegevoegd als [key]='!key!'.
set -euo pipefail

if (( $# > 1 )) || [[ ${1-} == -h || ${1-} == --help ]]; then
    printf 'Gebruik: bash check_lang.sh [basismap]\n'
    printf 'Standaard: de map waarin dit script staat, met taalbestanden in lang/.\n'
    printf "Ontbrekende keys worden toegevoegd als [key]='!key!'.\n"
    (( $# <= 1 )) && exit 0
    exit 2
fi

script_dir=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)
if ! basismap=$(cd -- "${1:-$script_dir}" && pwd -P); then exit 2; fi
if [[ ! -d "$basismap/lang" ]]; then
    printf 'Taalmap niet gevonden: %s/lang\n' "$basismap" >&2
    exit 2
fi

for programma in awk find sort mktemp; do
    if ! command -v "$programma" >/dev/null 2>&1; then
        printf 'Vereist programma niet beschikbaar: %s\n' "$programma" >&2
        exit 2
    fi
done

if ! werkmap=$(mktemp -d); then exit 2; fi
tijdelijk_taalbestand=''
trap 'if [[ -n "$tijdelijk_taalbestand" ]]; then rm -f -- "$tijdelijk_taalbestand"; fi; rm -rf -- "$werkmap"' EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

voeg_ontbrekende_keys_toe() {
    local taalbestand=$1
    shift
    local sleutel subscript waarde regel

    : > "$werkmap/toevoegingen"
    for sleutel in "$@"; do
        printf -v subscript '%q' "$sleutel"
        waarde="!$sleutel!"
        # Ook apostrofs in een key blijven een letterlijke Bash-string.
        waarde=${waarde//\'/\'\\\'\'}
        printf "\t[%s]='%s'\n" "$subscript" "$waarde" >> "$werkmap/toevoegingen"
    done

    if [[ ! -w "$taalbestand" ]] ||
            ! tijdelijk_taalbestand=$(mktemp "${taalbestand}.tmp.XXXXXX") ||
            ! cp -p -- "$taalbestand" "$tijdelijk_taalbestand"; then
        printf 'Kan taalbestand niet bijwerken: %s\n' "$taalbestand" >&2
        return 2
    fi

    # Zoek het einde van l=(...), met respect voor quotes en haakjes in waarden.
    # Bestaande regels en CRLF blijven behouden, ook bij een array op één regel.
    if ! LC_ALL=C awk -v toevoegingen="$werkmap/toevoegingen" '
        BEGIN {
            while ((getline regel < toevoegingen) > 0) nieuw[++aantal] = regel
            close(toevoegingen)
        }
        {
            if (NR == 1 && /\r$/) cr = "\r"
            start = 1
            if (!actief && !klaar) {
                if (match($0, /^[[:space:]]*(declare[[:space:]]+(-[[:alnum:]]+[[:space:]]+)*)?l[[:space:]]*=[[:space:]]*\(/)) {
                    actief = 1
                    diepte = 1
                    start = RSTART + RLENGTH
                }
            }
            if (actief) {
                for (i = start; i <= length($0); i++) {
                    teken = substr($0, i, 1)
                    if (quote == "\047") {
                        if (teken == "\047") quote = ""
                        continue
                    }
                    if (teken == "\\") { i++; continue }
                    if (teken == "\"") { quote = (quote == "\"" ? "" : "\""); continue }
                    if (quote == "\"") continue
                    if (teken == "\047") { quote = "\047"; continue }
                    if (teken == "#" && (i == 1 || substr($0, i - 1, 1) ~ /[[:space:];|&()]/)) break
                    if (teken == "(") diepte++
                    if (teken == ")" && --diepte == 0) {
                        voor = substr($0, 1, i - 1)
                        if (voor ~ /[^[:space:]]/) printf "%s%s\n", voor, cr
                        for (j = 1; j <= aantal; j++) printf "%s%s\n", nieuw[j], cr
                        if (voor ~ /[^[:space:]]/) print substr($0, i)
                        else print $0
                        actief = 0
                        klaar = 1
                        next
                    }
                }
            }
            print
        }
        END { if (!klaar) exit 2 }
    ' "$taalbestand" > "$tijdelijk_taalbestand"; then
        printf 'Geen geschikte l=(...)-array gevonden in %s.\n' "$taalbestand" >&2
        return 2
    fi

    # Vervang het bestand pas als de nieuwe Bash-code geldig is, alle nieuwe
    # keys bestaan en de bestaande vertalingen exact dezelfde waarden hebben.
    if ! bash -n "$tijdelijk_taalbestand" || ! (
        declare -gA l=()
        declare -A origineel=()
        source "$taalbestand" > /dev/null || exit 2
        for sleutel in "${!l[@]}"; do origineel["$sleutel"]=${l[$sleutel]}; done
        source "$tijdelijk_taalbestand" > /dev/null || exit 2
        for sleutel in "${!origineel[@]}"; do
            [[ ${l[$sleutel]+aanwezig} && ${l[$sleutel]} == "${origineel[$sleutel]}" ]] || exit 2
        done
        for sleutel in "$@"; do
            [[ ${l[$sleutel]+aanwezig} && ${l[$sleutel]} == "!$sleutel!" ]] || exit 2
        done
        (( ${#l[@]} == ${#origineel[@]} + $# )) || exit 2
    ); then
        printf 'Toevoegen mislukt; taalbestand niet gewijzigd: %s\n' "$taalbestand" >&2
        return 2
    fi

    if ! mv -f -- "$tijdelijk_taalbestand" "$taalbestand"; then return 2; fi
    tijdelijk_taalbestand=''
    while IFS= read -r regel; do
        printf '  TOEGEVOEGD %s\n' "${regel#$'\t'}"
    done < "$werkmap/toevoegingen"
}

# NUL-scheiding laat ook bestandsnamen met spaties toe.
if ! find "$basismap" \( -path "$basismap/lang" -o -path "$script_dir/check_lang.sh" \) \
        -prune -o -type f -name '*.sh' -print0 > "$werkmap/scripts" ||
        ! find "$basismap/lang" -type f -name '*.sh' -print0 > "$werkmap/talen"; then
    exit 2
fi

declare -A gebruikt=() kleuren=() locaties=()
declare -a taalbestanden=() onopgelost=()
aantal_scripts=0
: > "$werkmap/gebruik"
while IFS= read -r -d '' bestand; do
    if ! LC_ALL=C awk -v bestand="${bestand#"$basismap/"}" \
            -f "$script_dir/check_lang.awk" "$bestand" >> "$werkmap/gebruik"; then
        exit 2
    fi
    aantal_scripts=$((aantal_scripts + 1))
done < "$werkmap/scripts"

while IFS=$'\t' read -r soort sleutel bestand regel; do
    case $soort in
        use)
            gebruikt["$sleutel"]=1
            locaties["$sleutel"]=${locaties[$sleutel]-"$bestand:$regel"}
            ;;
        color) kleuren["$sleutel"]=1 ;;
        dynamic) onopgelost+=("$bestand:$regel: $sleutel") ;;
    esac
done < "$werkmap/gebruik"

while IFS= read -r -d '' bestand; do taalbestanden+=("$bestand"); done < "$werkmap/talen"
if (( ${#taalbestanden[@]} == 0 )); then
    printf 'Geen taalbestanden gevonden in %s/lang.\n' "$basismap" >&2
    exit 2
fi
if (( aantal_scripts == 0 )); then
    printf 'Geen .sh-bestanden gevonden om te controleren.\n' >&2
    exit 2
fi

printf 'Basismap: %s\nScripts: %d; taalbestanden: %d\n' \
    "$basismap" "$aantal_scripts" "${#taalbestanden[@]}"
if (( ${#onopgelost[@]} )); then
    printf '\nNiet opgeloste dynamische sleutels:\n'
    printf '  %s\n' "${onopgelost[@]}"
    printf 'Voeg bij die aanroep een commentaar toe: # lang-check: key1 key2 ...\n'
fi

# Een kleurkey is optioneel. Alleen een daadwerkelijk gebruikte kleurkey
# wordt meegerekend; t -nocol en *_k raadplegen geen *_c-instelling.
if (( ${#gebruikt[@]} )); then
    printf '%s\n' "${!gebruikt[@]}" | LC_ALL=C sort > "$werkmap/vereist"
else
    : > "$werkmap/vereist"
fi

totaal_ontbrekend=0
totaal_toegevoegd=0
totaal_ongebruikt=0
declare -A beschikbaar=()
declare -a ontbrekende_keys=()
for taalbestand in "${taalbestanden[@]}"; do
    # De bestaande taalbestanden zijn Bash-data. Lees ze in een subshell,
    # zodat declare -gA l de omgeving van deze controle niet verandert.
    if ! bash -n "$taalbestand" || ! (
        declare -A l=()
        source "$taalbestand" > /dev/null || exit 2
        for sleutel in "${!l[@]}"; do
            if [[ -z ${l[$sleutel]} ]]; then toestand=leeg; else toestand=aanwezig; fi
            printf '%s\t%s\n' "$sleutel" "$toestand"
        done
    ) > "$werkmap/taal"; then
        printf 'Kan taalbestand niet lezen: %s\n' "$taalbestand" >&2
        exit 2
    fi

    beschikbaar=()
    while IFS=$'\t' read -r sleutel toestand; do beschikbaar["$sleutel"]=$toestand; done < "$werkmap/taal"
    printf '\n%s\n' "${taalbestand#"$basismap/"}"
    ontbrekend=0
    ontbrekende_keys=()
    while IFS= read -r sleutel; do
        if [[ ! ${beschikbaar[$sleutel]+aanwezig} ]]; then
            printf '  ONTBREEKT  %-24s gebruikt in %s\n' "$sleutel" "${locaties[$sleutel]}"
            ontbrekende_keys+=("$sleutel")
        elif [[ ${beschikbaar[$sleutel]} == leeg ]]; then
            printf '  LEEG       %-24s gebruikt in %s\n' "$sleutel" "${locaties[$sleutel]}"
        else
            continue
        fi
        ontbrekend=$((ontbrekend + 1))
    done < "$werkmap/vereist"

    if (( ${#ontbrekende_keys[@]} )); then
        voeg_ontbrekende_keys_toe "$taalbestand" "${ontbrekende_keys[@]}" || exit 2
        totaal_toegevoegd=$((totaal_toegevoegd + ${#ontbrekende_keys[@]}))
    fi

    ongebruikt=0
    if (( ${#beschikbaar[@]} )); then
        printf '%s\n' "${!beschikbaar[@]}" | LC_ALL=C sort > "$werkmap/gedefinieerd"
    else
        : > "$werkmap/gedefinieerd"
    fi
    while IFS= read -r sleutel; do
        if [[ ${gebruikt[$sleutel]+aanwezig} ]]; then continue; fi
        if [[ ${kleuren[$sleutel]+aanwezig} ]]; then
            if [[ ${beschikbaar[$sleutel]} == leeg ]]; then
                printf '  LEEG       %s (kleurinstelling)\n' "$sleutel"
                ontbrekend=$((ontbrekend + 1))
            fi
            continue
        fi
        if (( ${#onopgelost[@]} )); then label='MOGELIJK ONGEBRUIKT'; else label=ONGEBRUIKT; fi
        printf '  %-19s %s\n' "$label" "$sleutel"
        ongebruikt=$((ongebruikt + 1))
    done < "$werkmap/gedefinieerd"
    printf '  Ontbrekend/leeg: %d; ongebruikt: %d\n' "$ontbrekend" "$ongebruikt"
    totaal_ontbrekend=$((totaal_ontbrekend + ontbrekend))
    totaal_ongebruikt=$((totaal_ongebruikt + ongebruikt))
done

printf '\nTotaal: %d ontbrekend/leeg; %d toegevoegd; %d ongebruikt; %d onopgeloste dynamische aanroepen.\n' \
    "$totaal_ontbrekend" "$totaal_toegevoegd" "$totaal_ongebruikt" "${#onopgelost[@]}"
if (( ${#onopgelost[@]} )); then exit 2; fi
if (( totaal_ontbrekend || totaal_ongebruikt )); then exit 1; fi
