#!/usr/bin/env python3
"""Create a private transactional Adminer import from the APB TAR66 snapshot."""

from __future__ import annotations

import argparse
from datetime import datetime
import gzip
from pathlib import Path
import sys
from typing import TextIO


REPOSITORY_ROOT = Path(__file__).resolve().parents[1]
EXPECTED_LENGTH = 23


def fail(line_number: int, message: str) -> ValueError:
    return ValueError(f"TAR66 line {line_number}: {message}")


def parse_date(value: bytes, line_number: int) -> str:
    if len(value) != 8 or not value.isdigit():
        raise fail(line_number, "invalid YYYYMMDD supplement date")
    try:
        return datetime.strptime(value.decode("ascii"), "%Y%m%d").strftime("%Y-%m-%d")
    except ValueError as error:
        raise fail(line_number, "invalid calendar date") from error


def parse_snapshot(path: Path, product_path: Path) -> list[tuple[str, str, str]]:
    product_cnks: set[str] = set()
    with product_path.open("rb") as stream:
        for line_number, raw in enumerate(stream, start=1):
            record = raw.rstrip(b"\r\n")
            if len(record) != 180 or record[:5] != b"TAR10":
                raise ValueError(f"TAR10 line {line_number}: invalid record length or type")
            cnk = record[14:21]
            if not cnk.isdigit():
                raise ValueError(f"TAR10 line {line_number}: invalid CNK")
            product_cnks.add(cnk.decode("ascii"))

    rows: list[tuple[str, str, str]] = []
    row_keys: set[tuple[str, str, str]] = set()
    with path.open("rb") as stream:
        for line_number, raw in enumerate(stream, start=1):
            record = raw.rstrip(b"\r\n")
            if len(record) != EXPECTED_LENGTH:
                raise fail(line_number, f"expected {EXPECTED_LENGTH} bytes, got {len(record)}")
            if record[:5] != b"TAR66":
                raise fail(line_number, "unexpected record type")
            supplement_date = parse_date(record[5:13], line_number)
            cnk_bytes = record[13:20]
            class_bytes = record[20:23]
            if not cnk_bytes.isdigit():
                raise fail(line_number, "CNK must contain seven digits")
            if not class_bytes.isdigit():
                raise fail(line_number, "attestation class code must contain three digits")
            cnk = cnk_bytes.decode("ascii")
            class_code = class_bytes.decode("ascii")
            if cnk not in product_cnks:
                raise fail(line_number, f"CNK {cnk} does not exist in TAR10")
            row = (cnk, supplement_date, class_code)
            if row in row_keys:
                raise fail(line_number, f"duplicate CNK/date/class key {cnk}/{supplement_date}/{class_code}")
            row_keys.add(row)
            rows.append(row)
    if not rows:
        raise ValueError("TAR66 snapshot contains no records")
    return rows


def sql_text(value: str) -> str:
    return "'" + value.replace("'", "''") + "'"


def write_sql(output: TextIO, rows: list[tuple[str, str, str]], rows_per_insert: int) -> None:
    output.write("-- Generated from validated APB TAR66 FULL data. Keep outside Git.\n")
    output.write("BEGIN;\n")
    output.write(
        "DO $$ BEGIN EXECUTE format('GRANT INSERT ON TABLE "
        "public.xt_apb_tar_attestation_class TO %I', current_user); END $$;\n"
    )
    output.write("LOCK TABLE public.xt_apb_tar_attestation_class IN ACCESS EXCLUSIVE MODE;\n")
    output.write("TRUNCATE TABLE public.xt_apb_tar_attestation_class;\n\n")
    for start in range(0, len(rows), rows_per_insert):
        chunk = rows[start : start + rows_per_insert]
        output.write(
            "INSERT INTO public.xt_apb_tar_attestation_class "
            "(cnk, source_supplement_date, attestation_class_code) VALUES\n"
        )
        output.write(
            ",\n".join(
                "    ("
                + sql_text(cnk)
                + ", DATE "
                + sql_text(supplement_date)
                + ", "
                + sql_text(class_code)
                + ")"
                for cnk, supplement_date, class_code in chunk
            )
        )
        output.write(";\n\n")
    output.write(
        "DO $$ BEGIN IF (SELECT count(*) FROM public.xt_apb_tar_attestation_class) <> "
        f"{len(rows)} THEN RAISE EXCEPTION 'APB TAR66 row count mismatch'; END IF; END $$;\n"
    )
    output.write(
        "DO $$ BEGIN EXECUTE format('REVOKE INSERT ON TABLE "
        "public.xt_apb_tar_attestation_class FROM %I', current_user); END $$;\n"
    )
    output.write("COMMIT;\n")


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("tar_full_directory", type=Path, help="directory containing TAR10a02.txt and TAR66a02.txt")
    parser.add_argument("output_sql_gz", type=Path, help="compressed SQL output outside the Git repository")
    parser.add_argument("--rows-per-insert", type=int, default=3000)
    args = parser.parse_args()
    if args.rows_per_insert < 1:
        parser.error("--rows-per-insert must be at least 1")
    if not args.tar_full_directory.is_dir():
        parser.error(f"TAR FULL directory not found: {args.tar_full_directory}")
    output_path = args.output_sql_gz.resolve()
    try:
        output_path.relative_to(REPOSITORY_ROOT)
    except ValueError:
        pass
    else:
        parser.error("keep generated APB SQL outside the Git repository")
    if output_path.exists():
        parser.error(f"output file already exists: {output_path}")
    try:
        rows = parse_snapshot(
            args.tar_full_directory / "TAR66a02.txt",
            args.tar_full_directory / "TAR10a02.txt",
        )
        output_path.parent.mkdir(parents=True, exist_ok=True)
        with gzip.open(output_path, "xt", encoding="utf-8", newline="\n", compresslevel=6) as output:
            write_sql(output, rows, args.rows_per_insert)
    except (OSError, ValueError) as error:
        print(f"Import generation failed: {error}", file=sys.stderr)
        return 1
    distinct_cnks = len({cnk for cnk, _, _ in rows})
    distinct_classes = len({class_code for _, _, class_code in rows})
    print(f"Validated TAR66 relations: {len(rows)}")
    print(f"Distinct CNKs: {distinct_cnks}")
    print(f"Distinct three-digit class codes: {distinct_classes}")
    print(f"Generated compressed transactional SQL: {output_path}")
    print("Import with Adminer as owner of xt_apb_tar_attestation_class, after the migration.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
