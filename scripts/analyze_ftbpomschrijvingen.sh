#!/usr/bin/env bash
set -euo pipefail

if [[ $# -lt 1 || $# -gt 2 ]]; then
    printf 'Gebruik: %s <FTBPOMSCHRIJVING.csv> [uitvoermap]\n' "$0" >&2
    exit 2
fi

input_file=$1
output_dir=${2:-ftbpomschrijvingen-analyse}

if [[ ! -f "$input_file" ]]; then
    printf 'CSV-bestand niet gevonden: %s\n' "$input_file" >&2
    exit 2
fi

mkdir -p "$output_dir"

python3 - "$input_file" "$output_dir" <<'PY'
import csv
import sys
from collections import Counter, defaultdict
from pathlib import Path

csv_path = Path(sys.argv[1])
output_dir = Path(sys.argv[2])
required = {
    "PT_CNKNUMMER",
    "PT_VOLGNUMMER",
    "PT_OMSCHRIJVING$$",
    "PT_OMSCHRIJVINGFR",
}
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
    raise SystemExit("Kan de tekencodering van het CSV-bestand niet bepalen.")


encoding = detect_encoding(csv_path)


def rows_from_csv():
    with csv_path.open("r", encoding=encoding, newline="") as handle:
        reader = csv.DictReader(handle, strict=True)
        if reader.fieldnames is None:
            raise SystemExit("Het CSV-bestand heeft geen kolomheader.")
        missing = required.difference(reader.fieldnames)
        if missing:
            raise SystemExit(
                "Verwachte kolommen ontbreken: " + ", ".join(sorted(missing))
                + "\nGevonden kolommen: " + ", ".join(reader.fieldnames)
            )
        for record_number, row in enumerate(reader, start=2):
            yield record_number, row


total_rows = 0
invalid_cnk_rows = 0
blank_sequence_rows = 0
blank_nl_rows = 0
blank_fr_rows = 0
malformed_rows = 0
cnk_counts = Counter()
cnk_sequence_counts = Counter()
cnk_sequences = defaultdict(set)
sequence_counts = Counter()

try:
    for _, row in rows_from_csv():
        total_rows += 1
        if None in row or any(row.get(column) is None for column in required):
            malformed_rows += 1
        cnk = (row.get("PT_CNKNUMMER") or "").strip()
        sequence = (row.get("PT_VOLGNUMMER") or "").strip()
        if not cnk.isdigit() or len(cnk) != 7:
            invalid_cnk_rows += 1
            continue
        if sequence == "":
            blank_sequence_rows += 1
        if not (row.get("PT_OMSCHRIJVING$$") or "").strip():
            blank_nl_rows += 1
        if not (row.get("PT_OMSCHRIJVINGFR") or "").strip():
            blank_fr_rows += 1
        cnk_counts[cnk] += 1
        cnk_sequence_counts[(cnk, sequence)] += 1
        cnk_sequences[cnk].add(sequence)
        sequence_counts[sequence] += 1
except csv.Error as error:
    raise SystemExit(f"CSV-fout tijdens lezen: {error}") from error

duplicate_cnks = {cnk for cnk, count in cnk_counts.items() if count > 1}
multiple_sequence_cnks = {
    cnk: sequences for cnk, sequences in cnk_sequences.items() if len(sequences) > 1
}
duplicate_pairs = {
    pair for pair, count in cnk_sequence_counts.items() if count > 1
}

with csv_path.open("r", encoding=encoding, newline="") as handle:
    reader = csv.DictReader(handle, strict=True)
    fieldnames = list(reader.fieldnames or [])
    safe_fieldnames = [name for name in fieldnames if name is not None]
    with (output_dir / "cnk_met_meerdere_volgnummers.csv").open(
        "w", encoding="utf-8-sig", newline=""
    ) as output:
        writer = csv.DictWriter(output, fieldnames=["PT_CNKNUMMER", "volgnummers", "aantal"])
        writer.writeheader()
        for cnk, sequences in sorted(multiple_sequence_cnks.items()):
            writer.writerow({
                "PT_CNKNUMMER": cnk,
                "volgnummers": " | ".join(sorted(sequences)),
                "aantal": len(sequences),
            })

    with (output_dir / "cnk_duplicaten.csv").open(
        "w", encoding="utf-8-sig", newline=""
    ) as output:
        writer = csv.DictWriter(output, fieldnames=safe_fieldnames, extrasaction="ignore")
        writer.writeheader()
        for _, row in rows_from_csv():
            cnk = (row.get("PT_CNKNUMMER") or "").strip()
            if cnk in duplicate_cnks:
                writer.writerow(row)

    with (output_dir / "dubbele_cnk_volgnummer_combinaties.csv").open(
        "w", encoding="utf-8-sig", newline=""
    ) as output:
        writer = csv.DictWriter(output, fieldnames=safe_fieldnames, extrasaction="ignore")
        writer.writeheader()
        for _, row in rows_from_csv():
            pair = (
                (row.get("PT_CNKNUMMER") or "").strip(),
                (row.get("PT_VOLGNUMMER") or "").strip(),
            )
            if pair in duplicate_pairs:
                writer.writerow(row)

with (output_dir / "volgnummer_verdeling.csv").open(
    "w", encoding="utf-8-sig", newline=""
) as output:
    writer = csv.writer(output)
    writer.writerow(["PT_VOLGNUMMER", "aantal_regels"])
    writer.writerows(sorted(sequence_counts.items(), key=lambda item: item[0]))

unique_cnks = len(cnk_counts)
duplicate_cnk_groups = len(duplicate_cnks)
duplicate_pair_groups = len(duplicate_pairs)
summary = [
    f"Bestand: {csv_path}",
    f"Tekencodering: {encoding}",
    f"Dataregels (exclusief header): {total_rows}",
    f"Unieke geldige CNK's (7 cijfers): {unique_cnks}",
    f"Ongeldige CNK-regels: {invalid_cnk_rows}",
    f"CNK's met meerdere regels: {duplicate_cnk_groups}",
    f"CNK's met meerdere verschillende volgnummers: {len(multiple_sequence_cnks)}",
    f"Dubbele combinaties CNK + volgnummer: {duplicate_pair_groups}",
    f"Regels zonder volgnummer: {blank_sequence_rows}",
    f"Regels zonder Nederlandse omschrijving: {blank_nl_rows}",
    f"Regels zonder Franse omschrijving: {blank_fr_rows}",
    f"Regels met extra CSV-velden: {malformed_rows}",
    "",
    f"Rapportmap: {output_dir}",
    "  cnk_met_meerdere_volgnummers.csv",
    "  cnk_duplicaten.csv",
    "  dubbele_cnk_volgnummer_combinaties.csv",
    "  volgnummer_verdeling.csv",
]
(output_dir / "samenvatting.txt").write_text("\n".join(summary) + "\n", encoding="utf-8")
print("\n".join(summary))
PY
