#!/usr/bin/env bash
set -euo pipefail
shopt -s globstar nullglob

if [[ ${1:-} == --help && $# == 1 ]]; then
    printf 'Gebruik: bash %s\nControleert de taalsleutels van de Gum-scripts.\n' "${0##*/}"
    printf 'Exitcodes: 0 = geen afwijkingen, 1 = afwijkingen, 2 = controlefout.\n'
    exit 0
fi
if (( $# != 0 )); then
    printf 'Gebruik: bash %s\n' "${0##*/}" >&2
    exit 2
fi

cd -- "$(dirname -- "${BASH_SOURCE[0]}")" || exit 2
checker=${BASH_SOURCE[0]##*/}
languages=(lang/*.sh)
if (( ${#languages[@]} == 0 )); then
    printf 'Geen taalbestanden gevonden in lang/.\n' >&2
    exit 2
fi

declare -A used=() defined=()
reference='\$\{l\[([^]]*)\]'
literal_key="^([a-zA-Z0-9_]+|'[a-zA-Z0-9_]+'|\"[a-zA-Z0-9_]+\")$"
comment='^[[:space:]]*#'
dynamic=()
source_count=0

for file in **/*.sh; do
    [[ $file != "$checker" && $file != lang/* && -f $file ]] || continue
    [[ -r $file ]] || { printf 'Kan %s niet lezen.\n' "$file" >&2; exit 2; }
    source_count=$((source_count + 1))
    line_number=0
    while IFS= read -r line || [[ -n $line ]]; do
        line_number=$((line_number + 1))
        [[ ! $line =~ $comment ]] || continue
        while [[ $line =~ $reference ]]; do
            match=${BASH_REMATCH[0]}
            key=${BASH_REMATCH[1]}
            line=${line#*"$match"}
            if [[ $key =~ $literal_key ]]; then
                key=${key//[\"\']/}
                used[$key]=${used[$key]:-"$file:$line_number"}
            else
                dynamic+=("$file:$line_number (index: $key)")
            fi
        done
    done < "$file"
done

if (( source_count == 0 )); then
    printf 'Geen Gum-bronscripts gevonden.\n' >&2
    exit 2
fi

# Here-strings also work on hosts without /dev/fd.
sorted_keys=$(printf '%s\n' "${!used[@]}" | LC_ALL=C sort) || exit 2
mapfile -t used_keys <<< "$sorted_keys"
printf 'Taalsleutels in de Gum-broncode (%d)\n' "${#used[@]}"
for key in "${used_keys[@]}"; do
    [[ -n $key ]] && printf '  %s (%s)\n' "$key" "${used[$key]}"
done

status=0
if (( ${#dynamic[@]} > 0 )); then
    printf '\nDynamische verwijzingen voor handmatige controle\n'
    printf '  %s\n' "${dynamic[@]}"
    status=1
fi

array_start='^[[:space:]]*l[[:space:]]*=\([[:space:]]*(#.*)?$'
array_end='^[[:space:]]*\)[[:space:]]*(#.*)?$'
definition='^[[:space:]]*\[([^]]+)\][[:space:]]*='

for file in "${languages[@]}"; do
    [[ -r $file ]] || { printf 'Kan %s niet lezen.\n' "$file" >&2; exit 2; }
    defined=()
    in_array=false
    array_found=false
    while IFS= read -r line || [[ -n $line ]]; do
        if [[ $line =~ $array_start ]]; then
            in_array=true
        elif $in_array && [[ $line =~ $array_end ]]; then
            array_found=true
            break
        elif $in_array && [[ $line =~ $definition ]]; then
            key=${BASH_REMATCH[1]}
            if [[ ! $key =~ $literal_key ]]; then
                printf 'Kan de taalsleutel [%s] in %s niet lezen.\n' "$key" "$file" >&2
                exit 2
            fi
            key=${key//[\"\']/}
            defined[$key]=1
        fi
    done < "$file"
    if ! $array_found; then
        printf 'Geen leesbare l-array gevonden in %s.\n' "$file" >&2
        exit 2
    fi

    missing=()
    unused=()
    for key in "${used_keys[@]}"; do
        [[ -z $key || -v defined[$key] ]] || missing+=("$key (${used[$key]})")
    done
    sorted_keys=$(printf '%s\n' "${!defined[@]}" | LC_ALL=C sort) || exit 2
    mapfile -t defined_keys <<< "$sorted_keys"
    for key in "${defined_keys[@]}"; do
        [[ -z $key || -v used[$key] ]] || unused+=("$key")
    done

    printf '\n%s\n  Ontbrekende sleutels (%d)\n' "$file" "${#missing[@]}"
    if (( ${#missing[@]} > 0 )); then
        printf '    %s\n' "${missing[@]}"
        status=1
    fi
    printf '  Zonder letterlijke verwijzing (%d)\n' "${#unused[@]}"
    if (( ${#unused[@]} > 0 )); then
        printf '    %s\n' "${unused[@]}"
        status=1
    fi
done

exit "$status"
