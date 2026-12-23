#!/usr/bin/env python3
"""Create a private transactional Adminer import from the APB TAR FULL snapshot."""

from __future__ import annotations

import argparse
from datetime import datetime
import gzip
from pathlib import Path
import sys
from typing import TextIO


REPOSITORY_ROOT = Path(__file__).resolve().parents[1]
EXPECTED_LENGTHS = {"TAR10": 180, "TAR15": 130, "TAR21": 139}


def fail(line_number: int, record_type: str, message: str) -> ValueError:
    return ValueError(f"{record_type} line {line_number}: {message}")


def parse_date(value: bytes, line_number: int, record_type: str) -> str:
    if len(value) != 8 or not value.isdigit():
        raise fail(line_number, record_type, "invalid YYYYMMDD date")
    try:
        return datetime.strptime(value.decode("ascii"), "%Y%m%d").strftime("%Y-%m-%d")
    except ValueError as error:
        raise fail(line_number, record_type, "invalid calendar date") from error


def parse_scaled(value: bytes, width: int, line_number: int, field: str) -> str:
    if len(value) != width or not value.isdigit():
        raise fail(line_number, "TAR21", f"{field} must contain {width} digits")
    amount = int(value)
    return f"{amount // 100}.{amount % 100:02d}"


def read_records(path: Path, record_type: str):
    length = EXPECTED_LENGTHS[record_type]
    with path.open("rb") as stream:
        for line_number, raw in enumerate(stream, start=1):
            record = raw.rstrip(b"\r\n")
            if len(record) != length:
                raise fail(line_number, record_type, f"expected {length} bytes, got {len(record)}")
            if record[:5] != record_type.encode("ascii"):
                raise fail(line_number, record_type, "unexpected record type")
            yield line_number, record


def parse_snapshot(directory: Path):
    products: list[tuple[str, str, str, str]] = []
    names: list[tuple[str, int, str, str]] = []
    prices: list[tuple[str, str, str, str, str, str, str]] = []
    product_cnks: set[str] = set()
    name_keys: set[tuple[str, int]] = set()
    price_keys: set[tuple[str, str]] = set()

    for line_number, record in read_records(directory / "TAR10a02.txt", "TAR10"):
        supplement = parse_date(record[5:13], line_number, "TAR10")
        change_type = record[13:14]
        cnk_bytes = record[14:21]
        if change_type not in (b"1", b"2"):
            raise fail(line_number, "TAR10", "FULL snapshot must use change type 1 or 2")
        if not cnk_bytes.isdigit():
            raise fail(line_number, "TAR10", "CNK must contain seven digits")
        cnk = cnk_bytes.decode("ascii")
        if cnk in product_cnks:
            raise fail(line_number, "TAR10", f"duplicate CNK {cnk}")
        product_cnks.add(cnk)
        products.append((cnk, supplement, change_type.decode("ascii"), record.decode("cp1252")))

    for line_number, record in read_records(directory / "TAR15a02.txt", "TAR15"):
        cnk_bytes = record[5:12]
        synonym_bytes = record[12:13]
        if not cnk_bytes.isdigit() or not synonym_bytes.isdigit():
            raise fail(line_number, "TAR15", "CNK and synonym number must be numeric")
        cnk = cnk_bytes.decode("ascii")
        synonym_no = int(synonym_bytes)
        if not 1 <= synonym_no <= 9:
            raise fail(line_number, "TAR15", "synonym number must be from 1 through 9")
        key = (cnk, synonym_no)
        if key in name_keys:
            raise fail(line_number, "TAR15", f"duplicate CNK/synonym key {cnk}/{synonym_no}")
        name_keys.add(key)
        name_fr = record[13:63].decode("cp1252").rstrip(" ")
        name_nl = record[63:113].decode("cp1252").rstrip(" ")
        if not name_fr or not name_nl:
            raise fail(line_number, "TAR15", "French and Dutch names must both be present")
        names.append((cnk, synonym_no, name_fr, name_nl))

    for line_number, record in read_records(directory / "TAR21a02.txt", "TAR21"):
        cnk_bytes = record[5:12]
        if not cnk_bytes.isdigit():
            raise fail(line_number, "TAR21", "CNK must contain seven digits")
        cnk = cnk_bytes.decode("ascii")
        effective = parse_date(record[12:20], line_number, "TAR21")
        key = (cnk, effective)
        if key in price_keys:
            raise fail(line_number, "TAR21", f"duplicate CNK/effective-date key {cnk}/{effective}")
        price_keys.add(key)
        values = (
            parse_scaled(record[20:24], 4, line_number, "VAT"),
            parse_scaled(record[66:75], 9, line_number, "public price"),
            parse_scaled(record[75:84], 9, line_number, "reimbursement basis"),
            parse_scaled(record[84:93], 9, line_number, "ex-factory price"),
            parse_scaled(record[93:102], 9, line_number, "risk reimbursement basis"),
            parse_scaled(record[102:111], 9, line_number, "pharmacy price"),
        )
        prices.append((cnk, effective, *values))

    if not products or not names or not prices:
        raise ValueError("TAR10, TAR15 and TAR21 must all contain records")
    if product_cnks != {cnk for cnk, _, _, _ in names}:
        raise ValueError("TAR15 CNK set does not match TAR10")
    if product_cnks != {cnk for cnk, *_ in prices}:
        raise ValueError("TAR21 CNK set does not match TAR10")
    return products, names, prices


def sql_text(value: str) -> str:
    return "'" + value.replace("'", "''") + "'"


def emit_inserts(
    output: TextIO,
    table: str,
    columns: str,
    rows: list[tuple],
    render,
    rows_per_insert: int,
) -> None:
    for start in range(0, len(rows), rows_per_insert):
        chunk = rows[start : start + rows_per_insert]
        output.write(f"INSERT INTO public.{table} ({columns}) VALUES\n")
        output.write(",\n".join("    (" + render(row) + ")" for row in chunk))
        output.write(";\n\n")


def write_sql(output: TextIO, products, names, prices, rows_per_insert: int) -> None:
    output.write("-- Generated from validated APB TAR FULL files. Keep outside Git.\n")
    output.write("BEGIN;\n")
    output.write(
        "DO $$ BEGIN EXECUTE format('GRANT INSERT ON TABLE "
        "public.xt_apb_tar_product, public.xt_apb_tar_name, public.xt_apb_tar_price TO %I', "
        "current_user); END $$;\n"
    )
    output.write(
        "LOCK TABLE public.xt_apb_tar_attestation_class, public.xt_apb_tar_product, "
        "public.xt_apb_tar_name, public.xt_apb_tar_price IN ACCESS EXCLUSIVE MODE;\n"
    )
    output.write(
        "TRUNCATE TABLE public.xt_apb_tar_attestation_class, public.xt_apb_tar_name, "
        "public.xt_apb_tar_price, public.xt_apb_tar_product;\n\n"
    )
    emit_inserts(
        output,
        "xt_apb_tar_product",
        "cnk, source_supplement_date, change_type, source_record",
        products,
        lambda r: f"{sql_text(r[0])}, DATE {sql_text(r[1])}, {sql_text(r[2])}, {sql_text(r[3])}",
        rows_per_insert,
    )
    emit_inserts(
        output,
        "xt_apb_tar_name",
        "cnk, synonym_no, name_fr, name_nl",
        names,
        lambda r: f"{sql_text(r[0])}, {r[1]}, {sql_text(r[2])}, {sql_text(r[3])}",
        rows_per_insert,
    )
    emit_inserts(
        output,
        "xt_apb_tar_price",
        "cnk, price_effective_date, vat_percent, public_price, reimbursement_basis, "
        "ex_factory_price, risk_reimbursement_basis, pharmacy_price",
        prices,
        lambda r: (
            f"{sql_text(r[0])}, DATE {sql_text(r[1])}, "
            + ", ".join(f"NUMERIC {sql_text(value)}" for value in r[2:])
        ),
        rows_per_insert,
    )
    output.write(
        "DO $$ BEGIN IF (SELECT count(*) FROM public.xt_apb_tar_product) <> "
        f"{len(products)} OR (SELECT count(*) FROM public.xt_apb_tar_name) <> {len(names)} "
        f"OR (SELECT count(*) FROM public.xt_apb_tar_price) <> {len(prices)} "
        "THEN RAISE EXCEPTION 'APB TAR core row count mismatch'; END IF; END $$;\n"
    )
    output.write(
        "DO $$ BEGIN EXECUTE format('REVOKE INSERT ON TABLE "
        "public.xt_apb_tar_product, public.xt_apb_tar_name, public.xt_apb_tar_price FROM %I', "
        "current_user); END $$;\nCOMMIT;\n"
    )


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("tar_full_directory", type=Path, help="directory containing TAR10/15/21 FULL files")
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
        products, names, prices = parse_snapshot(args.tar_full_directory)
        output_path.parent.mkdir(parents=True, exist_ok=True)
        with gzip.open(output_path, "xt", encoding="utf-8", newline="\n", compresslevel=6) as output:
            write_sql(output, products, names, prices, args.rows_per_insert)
    except (OSError, ValueError) as error:
        print(f"Import generation failed: {error}", file=sys.stderr)
        return 1
    print(f"Validated TAR10 products: {len(products)}")
    print(f"Validated TAR15 names: {len(names)}")
    print(f"Validated TAR21 prices: {len(prices)}")
    print(f"Generated compressed transactional SQL: {output_path}")
    print("Import with Adminer as owner of the three xt_apb_tar_* tables, after the migration.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
