#!/usr/bin/env python3
"""Split a generated SQL or SQL.GZ file into smaller transactional Adminer imports."""

from __future__ import annotations

import argparse
import gzip
from pathlib import Path
import sys


TABLES = (
    "xt_apb_tar_product",
    "xt_apb_tar_name",
    "xt_apb_tar_price",
)
GRANT = (
    "DO $$ BEGIN EXECUTE format('GRANT INSERT ON TABLE "
    "public.xt_apb_tar_product, public.xt_apb_tar_name, public.xt_apb_tar_price TO %I', "
    "current_user); END $$;\n"
)
REVOKE_COMMIT = (
    "DO $$ BEGIN EXECUTE format('REVOKE INSERT ON TABLE "
    "public.xt_apb_tar_product, public.xt_apb_tar_name, public.xt_apb_tar_price FROM %I', "
    "current_user); END $$;\nCOMMIT;\n"
)
TRUNCATE = (
    "LOCK TABLE public.xt_apb_tar_product, public.xt_apb_tar_name, "
    "public.xt_apb_tar_price IN ACCESS EXCLUSIVE MODE;\n"
    "TRUNCATE TABLE public.xt_apb_tar_name, public.xt_apb_tar_price, "
    "public.xt_apb_tar_product;\n"
)


def open_sql(path: Path):
    if path.suffix.lower() == ".gz":
        return gzip.open(path, "rt", encoding="utf-8", newline="")
    return path.open("r", encoding="utf-8", newline="")


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("source_sql", type=Path)
    parser.add_argument("output_directory", type=Path)
    parser.add_argument("--max-uncompressed-mb", type=int, default=12)
    args = parser.parse_args()
    if not args.source_sql.is_file():
        parser.error(f"SQL source not found: {args.source_sql}")
    if args.max_uncompressed_mb < 1:
        parser.error("--max-uncompressed-mb must be at least 1")
    out_dir = args.output_directory.resolve()
    if out_dir.exists() and any(out_dir.iterdir()):
        parser.error(f"output directory is not empty: {out_dir}")
    out_dir.mkdir(parents=True, exist_ok=True)

    chunks: list[tuple[str, str]] = []
    tail: list[str] = []
    table = ""
    statement: list[str] = []
    chunk_statements: list[str] = []
    chunk_table = ""
    chunk_bytes = 0
    limit = args.max_uncompressed_mb * 1024 * 1024
    insert_phase = False

    def flush_chunk() -> None:
        nonlocal chunk_statements, chunk_table, chunk_bytes
        if chunk_statements:
            chunks.append((chunk_table, "".join(chunk_statements)))
            chunk_statements = []
            chunk_table = ""
            chunk_bytes = 0

    try:
        with open_sql(args.source_sql) as source:
            for line in source:
                if not insert_phase and line.startswith("INSERT INTO public."):
                    insert_phase = True
                if not insert_phase:
                    continue
                if not statement:
                    table = next((name for name in TABLES if f"INSERT INTO public.{name} " in line), "")
                    if not table:
                        if line.startswith("DO $$"):
                            tail.append(line)
                            tail.extend(source.readlines())
                            break
                        continue
                statement.append(line)
                if line.rstrip().endswith(");"):
                    sql_statement = "".join(statement)
                    statement = []
                    statement_bytes = len(sql_statement.encode("utf-8"))
                    if chunk_table and (chunk_table != table or chunk_bytes + statement_bytes > limit):
                        flush_chunk()
                    if not chunk_table:
                        chunk_table = table
                    chunk_statements.append(sql_statement)
                    chunk_bytes += statement_bytes
            if statement:
                raise ValueError("source ended in the middle of an INSERT statement")
            flush_chunk()
    except (OSError, EOFError, ValueError) as error:
        print(f"Could not split SQL: {error}", file=sys.stderr)
        return 1

    if not chunks or not tail:
        parser.error("source SQL has no complete INSERT statements or final assertions")

    width = max(2, len(str(len(chunks))))
    for index, (chunk_table, insert_sql) in enumerate(chunks, start=1):
        part = out_dir / f"TAR-core-import-owner-part-{index:0{width}d}.sql.gz"
        content = (
            f"-- Part {index} of {len(chunks)}; import parts in numeric order.\n"
            "BEGIN;\n"
            + GRANT
            + (TRUNCATE if index == 1 else "")
            + insert_sql
            + ("\n".join(tail) if index == len(chunks) else "")
            + ("" if index == len(chunks) else REVOKE_COMMIT)
        )
        with gzip.open(part, "wt", encoding="utf-8", newline="\n", compresslevel=6) as output:
            output.write(content)

    manifest = out_dir / "IMPORT_ORDER.txt"
    manifest.write_text(
        "Import the TAR-core-import-owner-part-*.sql.gz files in numeric order.\n"
        "Each file is one transaction. Part 01 clears the three tables; later parts append.\n"
        "If any part fails, start again at part 01. The last part checks all exact row counts.\n",
        encoding="utf-8",
    )
    print(f"Created {len(chunks)} compressed Adminer parts in {out_dir}")
    print(f"Maximum uncompressed SQL per part: {args.max_uncompressed_mb} MiB")
    print("Import the .sql.gz files in numeric order; leave them compressed.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
