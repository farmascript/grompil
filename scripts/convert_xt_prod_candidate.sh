#!/usr/bin/env bash
set -euo pipefail

if [[ $# -lt 1 || $# -gt 2 ]]; then
    printf 'Gebruik: %s <kandidaat.csv> [uitvoer.csv]\n' "$0" >&2
    exit 2
fi

input_file=$1
output_file=${2:-"${input_file%.*}_xt_prod.csv"}

if [[ ! -f "$input_file" ]]; then
    printf 'CSV-bestand niet gevonden: %s\n' "$input_file" >&2
    exit 2
fi

python3 - "$input_file" "$output_file" <<'PY'
import csv
import re
import sys
from pathlib import Path

source = Path(sys.argv[1])
destination = Path(sys.argv[2])
temporary = destination.with_name(destination.name + ".tmp")
if source.resolve() == destination.resolve():
    raise SystemExit("Invoer- en uitvoerbestand mogen niet hetzelfde bestand zijn.")
destination.parent.mkdir(parents=True, exist_ok=True)
csv.field_size_limit(10 * 1024 * 1024)


def detect_encoding(path):
    for candidate in ("utf-8-sig", "cp1252", "latin-1"):
        try:
            with path.open("r", encoding=candidate, newline="") as handle:
                for _ in handle:
                    pass
            return candidate
        except UnicodeDecodeError:
            continue
    raise SystemExit("Kan de tekencodering niet bepalen.")


def normalized_description(value):
    value = (value or "").strip()
    value = re.sub(r"(?:@@@\s*)+$", "", value).strip()
    return re.sub(r"\s+", " ", value)


def split_combined_description(value, line_number):
    if "@@@" not in value:
        raise ValueError(f"regel {line_number}: NL/FR-scheiding @@@ ontbreekt")
    dutch, french = value.split("@@@", 1)
    french = french.lstrip(" ,\t")
    return normalized_description(dutch), normalized_description(french)


def get_descriptions(row, line_number):
    fields = row[2:]
    if len(fields) == 1:
        return split_combined_description(fields[0], line_number)
    if len(fields) < 2:
        raise ValueError(f"regel {line_number}: Nederlandse of Franse omschrijving ontbreekt")

    # Unquoted commas can split a description into extra CSV fields. The first
    # terminal @@@ marks the end of Dutch; remaining fields form the French text.
    dutch_end = next(
        (index for index, value in enumerate(fields[:-1])
         if re.search(r"@@@\s*$", value)),
        None,
    )
    if dutch_end is None:
        dutch_raw, french_raw = fields[0], ",".join(fields[1:])
    else:
        dutch_raw = ",".join(fields[:dutch_end + 1])
        french_raw = ",".join(fields[dutch_end + 1:])
    return normalized_description(dutch_raw), normalized_description(french_raw)


encoding = detect_encoding(source)
seen = set()
processed = 0
skipped_09 = 0
duplicates = 0
line_number = 0

try:
    with source.open("r", encoding=encoding, newline="") as input_handle:
        reader = csv.reader(input_handle, strict=True)
        with temporary.open("w", encoding="utf-8", newline="") as output_handle:
            # Quote empty descriptions too, so PostgreSQL COPY reads them as
            # empty strings instead of NULL under the default CSV NULL rules.
            writer = csv.writer(output_handle, lineterminator="\n", quoting=csv.QUOTE_ALL)
            writer.writerow(["cnk", "volgcode", "description_nl", "description_fr", "source_code"])

            for line_number, row in enumerate(reader, start=1):
                if not row or all(not value.strip() for value in row):
                    continue
                if line_number == 1 and not re.fullmatch(r"\d{7}", row[0].strip()):
                    # Permit the column header used by the source exports.
                    if "cnk" not in row[0].lower():
                        raise ValueError("eerste regel bevat geen geldige CNK en geen herkenbare header")
                    continue
                if len(row) < 3:
                    raise ValueError(f"regel {line_number}: verwacht minstens CNK, volgcode en omschrijving")

                cnk = row[0].strip()
                volgcode_text = row[1].strip()
                if not re.fullmatch(r"\d{7}", cnk):
                    raise ValueError(f"regel {line_number}: CNK moet uit precies 7 cijfers bestaan")
                if cnk.startswith("09"):
                    skipped_09 += 1
                    continue
                if not re.fullmatch(r"\d+", volgcode_text):
                    raise ValueError(f"regel {line_number}: volgcode moet een niet-negatief geheel getal zijn")
                volgcode = int(volgcode_text)
                key = (cnk, volgcode)
                if key in seen:
                    duplicates += 1
                    raise ValueError(f"regel {line_number}: dubbele combinatie CNK + volgcode {cnk}/{volgcode}")
                seen.add(key)

                description_nl, description_fr = get_descriptions(row, line_number)
                writer.writerow([cnk, volgcode, description_nl, description_fr, "temp"])
                processed += 1

    temporary.replace(destination)
except (csv.Error, OSError, ValueError) as error:
    temporary.unlink(missing_ok=True)
    raise SystemExit(f"Conversie afgebroken: {error}") from error

print(f"Tekencodering invoer: {encoding}")
print(f"Omgezette regels: {processed}")
print(f"Overgeslagen CNK's beginnend met 09: {skipped_09}")
print(f"Dubbele CNK + volgcode-combinaties: {duplicates}")
print(f"Uitvoerbestand: {destination}")
PY
