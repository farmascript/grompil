#!/usr/bin/env python3
"""Split the generated TAR23/30/31 SQL into small transactional Adminer files."""

from __future__ import annotations

import argparse
import gzip
from pathlib import Path
import sys


REQUIRED_TABLES = {
    "xt_apb_tar23_rule",
    "xt_apb_tar30_rule",
    "xt_apb_tar31_rule",
}


def open_sql(path: Path):
    return gzip.open(path, "rt", encoding="utf-8", newline="") if path.suffix.lower() == ".gz" else path.open(
        "r", encoding="utf-8", newline=""
    )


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
    output_directory = args.output_directory.resolve()
    if output_directory.exists() and any(output_directory.iterdir()):
        parser.error(f"output directory is not empty: {output_directory}")
    output_directory.mkdir(parents=True, exist_ok=True)

    preamble: list[str] = []
    statements: list[str] = []
    tail: list[str] = []
    in_inserts = False
    current: list[str] = []
    try:
        with open_sql(args.source_sql) as source:
            for line in source:
                if not in_inserts and line.startswith("INSERT INTO public."):
                    in_inserts = True
                if not in_inserts:
                    preamble.append(line)
                    continue
                if current or line.startswith("INSERT INTO public."):
                    current.append(line)
                    if line.rstrip().endswith(");"):
                        statements.append("".join(current))
                        current = []
                else:
                    tail.append(line)
            if current:
                raise ValueError("source ended in the middle of an INSERT statement")
    except (OSError, EOFError, ValueError) as error:
        print(f"Could not read SQL source: {error}", file=sys.stderr)
        return 1

    grant_line = next((line for line in preamble if "GRANT INSERT ON TABLE" in line), None)
    lock_line = next((line for line in preamble if line.startswith("LOCK TABLE ")), None)
    truncate_line = next((line for line in preamble if line.startswith("TRUNCATE TABLE ")), None)
    revoke_line = next((line for line in tail if "REVOKE INSERT ON TABLE" in line), None)
    if not grant_line or not lock_line or not truncate_line or not revoke_line or not statements:
        parser.error("source SQL is missing grants, truncation, complete inserts, or final revoke")

    found_tables = {
        line.split("INSERT INTO public.", 1)[1].split(" ", 1)[0]
        for line in statements
        if line.startswith("INSERT INTO public.")
    }
    if found_tables != REQUIRED_TABLES:
        parser.error(f"source SQL tables differ from expected TAR rules: {sorted(found_tables)}")

    limit = args.max_uncompressed_mb * 1024 * 1024
    chunks: list[list[str]] = []
    chunk: list[str] = []
    chunk_bytes = 0
    for statement in statements:
        statement_bytes = len(statement.encode("utf-8"))
        if statement_bytes > limit:
            parser.error("one INSERT statement exceeds the requested part size")
        if chunk and chunk_bytes + statement_bytes > limit:
            chunks.append(chunk)
            chunk = []
            chunk_bytes = 0
        chunk.append(statement)
        chunk_bytes += statement_bytes
    if chunk:
        chunks.append(chunk)

    assertions = [line for line in tail if line != revoke_line and line.strip() not in ("", "COMMIT;")]
    width = max(2, len(str(len(chunks))))
    for index, statements_chunk in enumerate(chunks, start=1):
        content = ["BEGIN;\n", grant_line]
        if index == 1:
            content.extend((lock_line, truncate_line))
        content.extend(statements_chunk)
        if index == len(chunks):
            content.extend(assertions)
        content.extend((revoke_line, "COMMIT;\n"))
        part = output_directory / f"TAR-rules-import-owner-part-{index:0{width}d}.sql.gz"
        with gzip.open(part, "wt", encoding="utf-8", newline="\n", compresslevel=6) as output:
            output.writelines(content)

    manifest = output_directory / "IMPORT_ORDER.txt"
    manifest.write_text(
        "Import TAR-rules-import-owner-part-*.sql.gz files in numeric order.\n"
        "Part 01 clears the three TAR rule tables; the final part checks exact row counts.\n"
        "If any part fails, start again at part 01. Keep every .sql.gz part compressed.\n",
        encoding="utf-8",
    )
    print(f"Created {len(chunks)} compressed Adminer parts in {output_directory}")
    print(f"Maximum uncompressed SQL per part: {args.max_uncompressed_mb} MiB")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
