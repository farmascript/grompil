#!/usr/bin/env python3
"""Create a private transactional Adminer import from APB TAR23, TAR30 and TAR31."""

from __future__ import annotations

import argparse
from datetime import datetime
import gzip
from pathlib import Path
import sys
from typing import TextIO


REPOSITORY_ROOT = Path(__file__).resolve().parents[1]
EXPECTED = {
    "TAR23": ("TAR23a02.txt", 90),
    "TAR30": ("TAR30a02.txt", 62),
    "TAR31": ("TAR31a02.txt", 35),
}


def fail(record_type: str, line_number: int, message: str) -> ValueError:
    return ValueError(f"{record_type} line {line_number}: {message}")


def parse_date(value: bytes, record_type: str, line_number: int, *, nullable: bool = False) -> str | None:
    if nullable and value == b"00000000":
        return None
    if len(value) != 8 or not value.isdigit():
        raise fail(record_type, line_number, "date must contain eight YYYYMMDD digits")
    try:
        return datetime.strptime(value.decode("ascii"), "%Y%m%d").strftime("%Y-%m-%d")
    except ValueError as error:
        raise fail(record_type, line_number, "invalid calendar date") from error


def read_product_cnks(path: Path) -> set[str]:
    result: set[str] = set()
    with path.open("rb") as stream:
        for line_number, raw in enumerate(stream, start=1):
            record = raw.rstrip(b"\r\n")
            if len(record) != 180 or record[:5] != b"TAR10":
                raise ValueError(f"TAR10 line {line_number}: invalid record length or type")
            cnk = record[14:21]
            if not cnk.isdigit():
                raise ValueError(f"TAR10 line {line_number}: invalid CNK")
            result.add(cnk.decode("ascii"))
    return result


def parse_snapshot(directory: Path):
    product_cnks = read_product_cnks(directory / "TAR10a02.txt")
    parsed: dict[str, list[tuple[str, str, str | None, str | None, str | None, str]]] = {}
    expected_counts = {"TAR23": 86870, "TAR30": 51070, "TAR31": 5003}

    for record_type, (filename, expected_length) in EXPECTED.items():
        rows: list[tuple[str, str, str | None, str | None, str | None, str]] = []
        seen_records: set[bytes] = set()
        with (directory / filename).open("rb") as stream:
            for line_number, raw in enumerate(stream, start=1):
                record = raw.rstrip(b"\r\n")
                if len(record) != expected_length:
                    raise fail(record_type, line_number, f"expected {expected_length} bytes, got {len(record)}")
                if record[:5] != record_type.encode("ascii"):
                    raise fail(record_type, line_number, "unexpected record type")
                if record in seen_records:
                    raise fail(record_type, line_number, "duplicate source record")
                seen_records.add(record)

                source_date = parse_date(record[5:13], record_type, line_number)
                change_type = None
                if record_type == "TAR23":
                    valid_from = parse_date(record[13:21], record_type, line_number, nullable=True)
                    valid_until = parse_date(record[21:29], record_type, line_number, nullable=True)
                    cnk_bytes = record[29:36]
                elif record_type == "TAR30":
                    change_type = record[13:14].decode("ascii")
                    if change_type not in ("1", "2"):
                        raise fail(record_type, line_number, "change type must be 1 or 2")
                    cnk_bytes = record[14:21]
                    valid_from = parse_date(record[21:29], record_type, line_number, nullable=True)
                    valid_until = None
                else:
                    valid_from = parse_date(record[13:21], record_type, line_number, nullable=True)
                    valid_until = None
                    cnk_bytes = record[21:28]
                    effective_date = valid_from
                if not cnk_bytes.isdigit():
                    raise fail(record_type, line_number, "CNK must contain seven digits")
                cnk = cnk_bytes.decode("ascii")
                if cnk not in product_cnks:
                    raise fail(record_type, line_number, f"CNK {cnk} does not exist in TAR10")
                if valid_from and valid_until and valid_until < valid_from:
                    raise fail(record_type, line_number, "valid-until date precedes valid-from date")
                rows.append((cnk, source_date, valid_from, valid_until, change_type, record.decode("cp1252")))
        if len(rows) != expected_counts[record_type]:
            raise ValueError(
                f"{record_type}: expected {expected_counts[record_type]} records, found {len(rows)}"
            )
        parsed[record_type] = rows
    return parsed


def sql_text(value: str) -> str:
    return "'" + value.replace("'", "''") + "'"


def sql_date(value: str | None) -> str:
    return "NULL" if value is None else f"DATE {sql_text(value)}"


def write_rows(output: TextIO, table: str, columns: str, rows, rows_per_insert: int, record_type: str) -> None:
    for start in range(0, len(rows), rows_per_insert):
        chunk = rows[start : start + rows_per_insert]
        output.write(f"INSERT INTO public.{table} ({columns}) VALUES\n")
        if record_type == "TAR30":
            rendered = (
                "    ("
                + ", ".join(
                    (
                        sql_text(cnk),
                        f"DATE {sql_text(source_date)}",
                        sql_text(change_type or ""),
                        sql_date(valid_from),
                        sql_text(source_record),
                    )
                )
                + ")"
                for cnk, source_date, valid_from, _, change_type, source_record in chunk
            )
        elif record_type == "TAR23":
            rendered = (
                "    ("
                + ", ".join(
                    (
                        sql_text(cnk),
                        f"DATE {sql_text(source_date)}",
                        sql_date(valid_from),
                        sql_date(valid_until),
                        sql_text(source_record),
                    )
                )
                + ")"
                for cnk, source_date, valid_from, valid_until, _, source_record in chunk
            )
        else:
            rendered = (
                "    ("
                + ", ".join(
                    (
                        sql_text(cnk),
                        f"DATE {sql_text(source_date)}",
                        sql_date(valid_from),
                        sql_text(source_record),
                    )
                )
                + ")"
                for cnk, source_date, valid_from, _, _, source_record in chunk
            )
        output.write(",\n".join(rendered))
        output.write(";\n\n")


def write_sql(output: TextIO, records, rows_per_insert: int) -> None:
    output.write("-- Generated from validated APB TAR23/30/31 FULL files. Keep outside Git.\n")
    output.write("BEGIN;\n")
    output.write(
        "DO $$ BEGIN EXECUTE format('GRANT INSERT ON TABLE public.xt_apb_tar23_rule, "
        "public.xt_apb_tar30_rule, public.xt_apb_tar31_rule TO %I', current_user); END $$;\n"
    )
    output.write(
        "LOCK TABLE public.xt_apb_tar23_rule, public.xt_apb_tar30_rule, "
        "public.xt_apb_tar31_rule IN ACCESS EXCLUSIVE MODE;\n"
    )
    output.write(
        "TRUNCATE TABLE public.xt_apb_tar23_rule, public.xt_apb_tar30_rule, "
        "public.xt_apb_tar31_rule;\n\n"
    )
    definitions = {
        "TAR23": ("xt_apb_tar23_rule", "cnk, source_supplement_date, valid_from, valid_until, source_record"),
        "TAR30": ("xt_apb_tar30_rule", "cnk, source_supplement_date, change_type, effective_date, source_record"),
        "TAR31": ("xt_apb_tar31_rule", "cnk, source_supplement_date, effective_date, source_record"),
    }
    for record_type, rows in records.items():
        table, columns = definitions[record_type]
        write_rows(output, table, columns, rows, rows_per_insert, record_type)
    for record_type, (table, _) in definitions.items():
        output.write(
            f"DO $$ BEGIN IF (SELECT count(*) FROM public.{table}) <> {len(records[record_type])} "
            f"THEN RAISE EXCEPTION '{record_type} row count mismatch'; END IF; END $$;\n"
        )
    output.write(
        "DO $$ BEGIN EXECUTE format('REVOKE INSERT ON TABLE public.xt_apb_tar23_rule, "
        "public.xt_apb_tar30_rule, public.xt_apb_tar31_rule FROM %I', current_user); END $$;\n"
    )
    output.write("COMMIT;\n")


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("tar_full_directory", type=Path, help="directory containing TAR10/23/30/31 FULL files")
    parser.add_argument("output_sql_gz", type=Path, help="compressed SQL output outside the Git repository")
    parser.add_argument("--rows-per-insert", type=int, default=1000)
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
        records = parse_snapshot(args.tar_full_directory)
        output_path.parent.mkdir(parents=True, exist_ok=True)
        with gzip.open(output_path, "xt", encoding="utf-8", newline="\n", compresslevel=6) as output:
            write_sql(output, records, args.rows_per_insert)
    except (OSError, ValueError) as error:
        print(f"Import generation failed: {error}", file=sys.stderr)
        return 1
    for record_type, rows in records.items():
        print(f"Validated {record_type} records: {len(rows)}")
    print(f"Generated compressed transactional SQL: {output_path}")
    print("Import with Adminer as owner of the three xt_apb_tar*_rule tables, after the migration.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
