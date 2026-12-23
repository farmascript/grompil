#!/usr/bin/env python3
"""Create a private transactional Adminer SQL import from an APB TAR19 file."""

from __future__ import annotations

import argparse
from datetime import datetime
from pathlib import Path
import sys


RECORD_LENGTH = 34
RECORD_TYPE = b"TAR19"
REPOSITORY_ROOT = Path(__file__).resolve().parents[1]


def parse_records(source: Path) -> list[tuple[str, str, str]]:
    rows: list[tuple[str, str, str]] = []
    seen_gtins: set[str] = set()

    with source.open("rb") as stream:
        for line_number, raw_line in enumerate(stream, start=1):
            record = raw_line.rstrip(b"\r\n")
            if len(record) != RECORD_LENGTH:
                raise ValueError(
                    f"line {line_number}: expected {RECORD_LENGTH} bytes, got {len(record)}"
                )
            if record[:5] != RECORD_TYPE:
                raise ValueError(f"line {line_number}: expected record type TAR19")

            supplement = record[5:13]
            cnk_bytes = record[13:20]
            gtin_bytes = record[20:34]
            if len(supplement) != 8 or not supplement.isdigit():
                raise ValueError(f"line {line_number}: invalid supplement date")
            try:
                supplement_date = datetime.strptime(supplement.decode("ascii"), "%Y%m%d")
            except ValueError as error:
                raise ValueError(f"line {line_number}: invalid supplement date") from error
            if not cnk_bytes.isdigit():
                raise ValueError(f"line {line_number}: CNK must contain seven digits")
            if not gtin_bytes.isdigit():
                raise ValueError(f"line {line_number}: GTIN must contain fourteen digits")

            cnk = cnk_bytes.decode("ascii")
            gtin = gtin_bytes.decode("ascii")
            if gtin in seen_gtins:
                raise ValueError(f"line {line_number}: duplicate GTIN {gtin}")
            seen_gtins.add(gtin)
            rows.append((gtin, cnk, supplement_date.strftime("%Y-%m-%d")))

    if not rows:
        raise ValueError("input file contains no TAR19 records")
    return rows


def sql_statements(rows: list[tuple[str, str, str]], rows_per_insert: int):
    yield "-- Generated from validated APB TAR19 data. Keep this file outside Git."
    yield "BEGIN;"
    yield (
        "DO $$ BEGIN EXECUTE format('GRANT INSERT ON TABLE public.xt_apb_tar_gtin TO %I', "
        "current_user); END $$;"
    )
    yield "LOCK TABLE public.xt_apb_tar_gtin IN ACCESS EXCLUSIVE MODE;"
    yield "TRUNCATE TABLE public.xt_apb_tar_gtin;"

    for start in range(0, len(rows), rows_per_insert):
        chunk = rows[start : start + rows_per_insert]
        yield (
            "INSERT INTO public.xt_apb_tar_gtin (gtin, cnk, source_supplement_date) VALUES\n"
            + ",\n".join(
                f"    ('{gtin}', '{cnk}', DATE '{supplement_date}')"
                for gtin, cnk, supplement_date in chunk
            )
            + ";"
        )

    yield (
        "DO $$ BEGIN IF (SELECT count(*) FROM public.xt_apb_tar_gtin) <> "
        f"{len(rows)} THEN RAISE EXCEPTION 'TAR19 row count mismatch'; END IF; END $$;"
    )
    yield (
        "DO $$ BEGIN EXECUTE format('REVOKE INSERT ON TABLE public.xt_apb_tar_gtin FROM %I', "
        "current_user); END $$;"
    )
    yield "COMMIT;"


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("tar19_file", type=Path, help="APB TAR19a02.txt snapshot")
    parser.add_argument("output_sql", type=Path, help="SQL output path outside the Git repository")
    parser.add_argument(
        "--rows-per-insert",
        type=int,
        default=5000,
        help="rows per INSERT statement (default: 5000); all statements share one transaction",
    )
    args = parser.parse_args()

    if not args.tar19_file.is_file():
        parser.error(f"TAR19 file not found: {args.tar19_file}")
    if args.rows_per_insert < 1:
        parser.error("--rows-per-insert must be at least 1")

    output_path = args.output_sql.resolve()
    try:
        output_path.relative_to(REPOSITORY_ROOT)
    except ValueError:
        pass
    else:
        parser.error("keep generated APB SQL outside the Git repository")
    if output_path.exists():
        parser.error(f"output file already exists: {output_path}")

    try:
        rows = parse_records(args.tar19_file)
    except (OSError, ValueError) as error:
        parser.error(str(error))

    output_path.parent.mkdir(parents=True, exist_ok=True)
    try:
        with output_path.open("x", encoding="ascii", newline="\n") as output:
            for statement in sql_statements(rows, args.rows_per_insert):
                output.write(statement)
                output.write("\n\n")
    except OSError as error:
        print(f"Could not write SQL output: {error}", file=sys.stderr)
        return 1

    print(f"Validated {len(rows)} TAR19 rows.")
    print(f"Generated transactional SQL: {output_path}")
    print("Import through Adminer as xt_apb_tar_gtin's table owner, after the migration has run.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
