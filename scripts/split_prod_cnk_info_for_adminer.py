#!/usr/bin/env python3
"""Validate and split prod_cnk_info.csv into headerless Adminer CSV chunks."""

from __future__ import annotations

import argparse
import csv
import io
import sys
from pathlib import Path


EXPECTED_HEADER = [
    "cnk", "pp", "btw", "codevvd", "codetype", "codewett", "pptype",
    "verkoopsvorm", "bewaarcode", "receptnodig", "stupnr", "ap",
]


def read_csv_text(path: Path) -> str:
    raw = path.read_bytes()
    try:
        return raw.decode("utf-8-sig")
    except UnicodeDecodeError:
        return raw.decode("cp1252")


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("csv_file", type=Path, help="prod_cnk_info.csv")
    parser.add_argument(
        "output_dir", type=Path,
        help="new or empty folder for the generated chunks",
    )
    parser.add_argument(
        "--rows-per-chunk", type=int, default=10000,
        help="rows per upload file (default: 10000)",
    )
    args = parser.parse_args()

    if not args.csv_file.is_file():
        parser.error(f"CSV file not found: {args.csv_file}")
    if args.rows_per_chunk < 1:
        parser.error("--rows-per-chunk must be at least 1")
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

    chunk_number = 0
    chunk_rows = 0
    imported_rows = 0
    skipped_09_rows = 0
    seen_cnk: set[str] = set()
    chunk_file = None
    writer = None

    def open_chunk() -> None:
        nonlocal chunk_number, chunk_rows, chunk_file, writer
        chunk_number += 1
        chunk_rows = 0
        chunk_file = (args.output_dir / f"prod_cnk_info_{chunk_number:04d}.csv").open(
            "w", encoding="utf-8", newline=""
        )
        writer = csv.writer(chunk_file, lineterminator="\n", quoting=csv.QUOTE_MINIMAL)

    try:
        for line_number, row in enumerate(reader, start=2):
            if len(row) != len(EXPECTED_HEADER):
                raise ValueError(f"line {line_number}: expected 12 fields, found {len(row)}")
            row = [value.strip() for value in row]
            cnk = row[0]
            if len(cnk) != 7 or not cnk.isdigit():
                raise ValueError(f"line {line_number}: invalid seven-digit CNK {cnk!r}")
            if cnk.startswith("09"):
                skipped_09_rows += 1
                continue
            if cnk in seen_cnk:
                raise ValueError(f"line {line_number}: duplicate CNK {cnk}")
            seen_cnk.add(cnk)
            for field_name, value in (("pp", row[1]), ("ap", row[11])):
                if value and not value.replace(".", "", 1).isdigit():
                    raise ValueError(f"line {line_number}: invalid {field_name} value {value!r}")

            if writer is None or chunk_rows >= args.rows_per_chunk:
                if chunk_file is not None:
                    chunk_file.close()
                open_chunk()
            assert writer is not None
            writer.writerow(row)
            chunk_rows += 1
            imported_rows += 1
    except (csv.Error, UnicodeError, ValueError) as error:
        if chunk_file is not None:
            chunk_file.close()
        print(f"Importvoorbereiding mislukt: {error}", file=sys.stderr)
        return 1
    finally:
        if chunk_file is not None and not chunk_file.closed:
            chunk_file.close()

    print(f"Te importeren CNK's (09 overgeslagen): {imported_rows}")
    print(f"Overgeslagen CNK's uit 09-reeks: {skipped_09_rows}")
    print(f"CSV-bestanden voor Adminer: {chunk_number}")
    print(f"Map: {args.output_dir.resolve()}")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
