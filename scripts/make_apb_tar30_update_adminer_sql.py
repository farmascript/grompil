#!/usr/bin/env python3
"""Create a repeatable Adminer import for APB TAR30 update records."""

from __future__ import annotations

import argparse
import gzip
from pathlib import Path
import zipfile


REPOSITORY_ROOT = Path(__file__).resolve().parents[1]
FULL_PRODUCT_MEMBER = "TAR10a02.txt"
UPDATE_MEMBER = "TAR30a02.UPD"
RECORD_LENGTH = 62
CHANGE_TYPES = {"1", "2", "5", "7", "8"}


def fail(line_number: int, message: str) -> ValueError:
    return ValueError(f"TAR30 update line {line_number}: {message}")


def product_cnks(full_zip_path: Path) -> set[str]:
    with zipfile.ZipFile(full_zip_path) as archive:
        try:
            data = archive.read(FULL_PRODUCT_MEMBER)
        except KeyError as error:
            raise ValueError(f"FULL archive is missing {FULL_PRODUCT_MEMBER}") from error

    result: set[str] = set()
    for line_number, raw in enumerate(data.splitlines(), start=1):
        record = raw.rstrip(b"\r")
        if len(record) != 180 or record[:5] != b"TAR10":
            raise ValueError(f"TAR10 line {line_number}: invalid record length or type")
        cnk = record[14:21]
        if not cnk.isdigit():
            raise ValueError(f"TAR10 line {line_number}: invalid CNK")
        result.add(cnk.decode("ascii"))
    if not result:
        raise ValueError("FULL archive contains no TAR10 products")
    return result


def parse_date(value: bytes, line_number: int, label: str) -> str:
    if len(value) != 8 or not value.isdigit():
        raise fail(line_number, f"{label} must contain eight YYYYMMDD digits")
    text = value.decode("ascii")
    try:
        year, month, day = int(text[:4]), int(text[4:6]), int(text[6:8])
        from datetime import date

        return date(year, month, day).isoformat()
    except ValueError as error:
        raise fail(line_number, f"invalid {label}") from error


def read_updates(update_zip_path: Path, known_cnks: set[str]):
    with zipfile.ZipFile(update_zip_path) as archive:
        try:
            data = archive.read(UPDATE_MEMBER)
        except KeyError as error:
            raise ValueError(f"UPDATE archive is missing {UPDATE_MEMBER}") from error

    rows = []
    seen: set[bytes] = set()
    for line_number, raw in enumerate(data.splitlines(), start=1):
        record = raw.rstrip(b"\r")
        if len(record) != RECORD_LENGTH or record[:5] != b"TAR30":
            raise fail(line_number, f"expected a {RECORD_LENGTH}-byte TAR30 record")
        if record in seen:
            raise fail(line_number, "duplicate source record")
        seen.add(record)

        source_date = parse_date(record[5:13], line_number, "supplement date")
        change_type = record[13:14].decode("ascii")
        if change_type not in CHANGE_TYPES:
            raise fail(line_number, f"unsupported APB change type {change_type!r}")
        cnk_bytes = record[14:21]
        if not cnk_bytes.isdigit():
            raise fail(line_number, "CNK must contain seven digits")
        cnk = cnk_bytes.decode("ascii")
        if cnk not in known_cnks:
            raise fail(line_number, f"CNK {cnk} is absent from the FULL TAR10 product set")
        effective_date = parse_date(record[21:29], line_number, "effective date")
        rows.append((cnk, source_date, change_type, effective_date, record.decode("cp1252")))
    if not rows:
        raise ValueError("TAR30 update member contains no records")
    return rows


def sql_text(value: str) -> str:
    return "'" + value.replace("'", "''") + "'"


def write_sql(stream, rows, rows_per_insert: int) -> None:
    stream.write("-- Generated from APB TAR30a02.UPD. Source records are retained as events.\n")
    stream.write("-- APB change types 5 and 8 are removals, not active tariff rates.\n")
    stream.write("BEGIN;\n")
    stream.write(
        "DO $$ BEGIN EXECUTE format('GRANT INSERT ON TABLE public.xt_apb_tar30_rule TO %I', current_user); END $$;\n"
    )
    for start in range(0, len(rows), rows_per_insert):
        chunk = rows[start : start + rows_per_insert]
        values = []
        for cnk, source_date, change_type, effective_date, source_record in chunk:
            values.append(
                "(" + ", ".join((
                    sql_text(cnk),
                    f"DATE {sql_text(source_date)}",
                    sql_text(change_type),
                    f"DATE {sql_text(effective_date)}",
                    sql_text(source_record),
                )) + ")"
            )
        stream.write(
            "INSERT INTO public.xt_apb_tar30_rule "
            "(cnk, source_supplement_date, change_type, effective_date, source_record) VALUES\n"
            + ",\n".join(values)
            + "\nON CONFLICT (source_record) DO NOTHING;\n\n"
        )
    expected_records = ",\n".join(sql_text(row[4]) for row in rows)
    stream.write(
        "DO $$ DECLARE found_count INTEGER; BEGIN\n"
        "    SELECT count(*) INTO found_count FROM public.xt_apb_tar30_rule\n"
        "    WHERE source_record = ANY(ARRAY[\n"
        + expected_records
        + "\n    ]::CHAR(62)[]);\n"
        f"    IF found_count <> {len(rows)} THEN RAISE EXCEPTION 'TAR30 update verification failed: expected {len(rows)}, found %', found_count; END IF;\n"
        "END $$;\n"
    )
    stream.write(
        "DO $$ BEGIN EXECUTE format('REVOKE INSERT ON TABLE public.xt_apb_tar30_rule FROM %I', current_user); END $$;\n"
    )
    stream.write("COMMIT;\n")


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("full_zip", type=Path, help="APB TARcpl.zip used to validate CNKs")
    parser.add_argument("update_zip", type=Path, help="APB TARupd.zip")
    parser.add_argument("output_sql_gz", type=Path, help="compressed SQL output outside the Git repository")
    parser.add_argument("--rows-per-insert", type=int, default=250)
    args = parser.parse_args()
    if args.rows_per_insert < 1:
        parser.error("--rows-per-insert must be at least 1")
    if not args.full_zip.is_file() or not args.update_zip.is_file():
        parser.error("both APB ZIP archives must exist")
    output_path = args.output_sql_gz.resolve()
    try:
        output_path.relative_to(REPOSITORY_ROOT)
    except ValueError:
        pass
    else:
        parser.error("keep generated APB SQL outside the Git repository")

    updates = read_updates(args.update_zip.resolve(), product_cnks(args.full_zip.resolve()))
    output_path.parent.mkdir(parents=True, exist_ok=True)
    with gzip.open(output_path, "wt", encoding="cp1252", newline="\n") as stream:
        write_sql(stream, updates, args.rows_per_insert)
    print(f"Validated {len(updates)} TAR30 update records and wrote {output_path}")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
