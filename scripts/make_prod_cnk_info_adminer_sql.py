#!/usr/bin/env python3
"""Convert prod_cnk_info.csv to small transactional SQL uploads for Adminer."""

from __future__ import annotations

import argparse
import csv
import io
import re
import sys
from pathlib import Path


EXPECTED_HEADER = [
    "cnk", "pp", "btw", "codevvd", "codetype", "codewett", "pptype",
    "verkoopsvorm", "bewaarcode", "receptnodig", "stupnr", "ap",
]
STAGE_COLUMNS = [
    "cnk", "pp", "btw", "code_vvd", "code_type", "code_wett", "pp_type",
    "verkoops_vorm", "bewaarcode", "recept_nodig", "stup_nr", "ap",
]
PRICE_PATTERN = re.compile(r"^[0-9]+(?:\.[0-9]{1,4})?$")


def read_csv_text(path: Path) -> str:
    raw = path.read_bytes()
    try:
        return raw.decode("utf-8-sig")
    except UnicodeDecodeError:
        return raw.decode("cp1252")


def sql_literal(value: str) -> str:
    if "\x00" in value:
        raise ValueError("a field contains a zero byte, which PostgreSQL text cannot store")
    return "'" + value.replace("'", "''") + "'"


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("csv_file", type=Path, help="original prod_cnk_info.csv")
    parser.add_argument("output_dir", type=Path, help="new or empty folder for .sql files")
    parser.add_argument(
        "--rows-per-file", type=int, default=10000,
        help="rows per SQL upload file (default: 10000)",
    )
    args = parser.parse_args()

    if not args.csv_file.is_file():
        parser.error(f"CSV file not found: {args.csv_file}")
    if args.rows_per_file < 1:
        parser.error("--rows-per-file must be at least 1")
    if args.output_dir.exists() and any(args.output_dir.iterdir()):
        parser.error(f"output folder is not empty: {args.output_dir}")
    args.output_dir.mkdir(parents=True, exist_ok=True)

    reader = csv.reader(io.StringIO(read_csv_text(args.csv_file), newline=""))
    try:
        header = [field.strip().lstrip("\ufeff").lower() for field in next(reader)]
    except StopIteration:
        parser.error("CSV file is empty")
    if header != EXPECTED_HEADER:
        parser.error("unexpected CSV header: " + ",".join(header))

    seen_cnk: set[str] = set()
    chunk_number = 0
    imported_rows = 0
    skipped_09_rows = 0
    output = None
    rows_in_file = 0

    def begin_file() -> None:
        nonlocal chunk_number, output, rows_in_file
        chunk_number += 1
        rows_in_file = 0
        path = args.output_dir / f"prod_cnk_info_{chunk_number:04d}.sql"
        output = path.open("w", encoding="utf-8", newline="\n")
        output.write("BEGIN;\n")
        output.write(
            "INSERT INTO public.grompil_prod_cnk_info_stage ("
            + ", ".join(STAGE_COLUMNS)
            + ") VALUES\n"
        )

    def finish_file() -> None:
        nonlocal output
        if output is not None:
            output.write(";\nCOMMIT;\n")
            output.close()
            output = None

    try:
        for record_number, row in enumerate(reader, start=2):
            if len(row) != len(EXPECTED_HEADER):
                raise ValueError(
                    f"record {record_number}: expected 12 fields, found {len(row)}"
                )
            row = [value.strip() for value in row]
            cnk = row[0]
            if len(cnk) != 7 or not cnk.isdigit():
                raise ValueError(f"record {record_number}: invalid seven-digit CNK {cnk!r}")
            if cnk.startswith("09"):
                skipped_09_rows += 1
                continue
            if cnk in seen_cnk:
                raise ValueError(f"record {record_number}: duplicate CNK {cnk}")
            seen_cnk.add(cnk)
            for name, value in (("pp", row[1]), ("ap", row[11])):
                if value and not PRICE_PATTERN.fullmatch(value):
                    raise ValueError(f"record {record_number}: invalid {name} value {value!r}")
            values = ", ".join(sql_literal(value) for value in row)

            if output is None or rows_in_file >= args.rows_per_file:
                finish_file()
                begin_file()
            assert output is not None
            if rows_in_file:
                output.write(",\n")
            output.write("(" + values + ")")
            rows_in_file += 1
            imported_rows += 1
    except (csv.Error, UnicodeError, ValueError) as error:
        finish_file()
        print(f"SQL-bestanden niet volledig aangemaakt: {error}", file=sys.stderr)
        return 1
    finally:
        finish_file()

    print(f"Te importeren CNK's (09 overgeslagen): {imported_rows}")
    print(f"Overgeslagen CNK's uit 09-reeks: {skipped_09_rows}")
    print(f"SQL-bestanden voor Adminer: {chunk_number}")
    print(f"Map: {args.output_dir.resolve()}")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
