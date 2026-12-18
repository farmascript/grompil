# SAM public product lookup

The read-only lookup helper is in `includes/sam_products.php`:

```php
$matches = grompil_sam_product_search('Haldol 5 mg/ml');
$matches = grompil_sam_product_search('0046128');
```

After deployment, the authenticated JSON test endpoint is available at
`/sam-products.php?q=0046128` or `/sam-products.php?q=Haldol%205%20mg%2Fml`.
It returns a compact JSON summary without the full source JSON payloads.

Platform operators can also use the localized browser test page at
`sam-products-test.php`. It is registered in the URL-manager catalog as
**Test SAM products / SAM-producten testen** and is hidden from other users.
The page shows suggestions while typing. Compact searches such as `hald50`
match name fragment `hald` plus numeric component `50`; an alphabetic run such
as `dafcod` is also tried as `daf` + `cod`. Numeric components are searched in
the prescription name and package display. The localized SAM `PackDisplayValue`
(for example `5 x 1 ml`) is exposed as `pack_display_nl` / `pack_display_fr`,
shown in results, and included in search.

The suggestion line displays the CNK, prescription name, package display,
status letters, and readable ATC hierarchy. Matching text is highlighted. A
new query or status-filter change hides the previous result panel so that it
cannot be confused with the new suggestions.

The test page filters on AMP and AMPP status together. All three checkboxes
(`AUTHORIZED`, `REVOKED`, `SUSPENDED`) are selected by default; a row is returned
when both its AMP and AMPP statuses match selected values.

The ATC column and suggestion line show the readable ATC hierarchy through the
pharmacological subgroup. For example, `N05AD01` displays
`Nervous System · Psycholeptics · Antipsychotics · Butyrophenone Derivatives`;
the final substance-level label (`Haloperidol`) is omitted. These descriptions
are English-only in the supplied SAM REF export.

To populate the reference descriptions, create `xt_sam_atc_classifications` with
`scripts/schema_sam_atc_classifications.sql`, then export the REF file:

```powershell
php scripts/sam_atc_classifications_export.php "C:\path\to\REF-export.xml"
```

Import the generated CSV into `public.xt_sam_atc_classifications` with columns
`atc_code, description` (for example using Adminer or psql `\\copy`). Then
run the matching `schema_grant_local.sql`, `schema_grant_test.sql`, or
`schema_grant_production.sql` so the application role can read the table.
This is a small, separate reference import; it does not require re-importing
the SAM product CSV.

## Full snapshot synchronization

`scripts/sam_sync_full_test.sh` is the single Bash entrypoint for the daily
SAM full snapshot workflow. It currently processes AMP (public products), REF
(ATC classifications), and CMP (compounding formulas and ingredients). Each
XML format has a small PHP extractor; the Bash runner handles the shared
download, validation, staging, and atomic publication. The other files in the
SAM archive are not yet imported and will be added as their target structures
and mappings are defined.

The runner stages all three CSVs in one PostgreSQL transaction, validates
non-empty data, source keys and the shared SAM ID, then rolls back by default.
The first run checks connectivity, CSV compatibility, staging permissions, and
data quality without changing the live tables. With `--apply`, all three
snapshots are replaced in one transaction; a failure rolls the whole publish
back, leaving the prior published data intact.

CMP data is kept in `xt_sam_compounding_catalog` as a versioned source mirror.
It preserves formula and ingredient identities, code metadata, validity dates,
multilingual names/synonyms, and the original source data slice. It is
deliberately separate from the canonical compounding-material and RIZIV
reimbursement tables; later analysis can map/merge the overlaps without
discarding source details.

Before the runner can be used, create the new CMP table using
`scripts/schema_xt_sam_compounding_catalog.sql` and run the corresponding
`schema_grant_local.sql`, `schema_grant_test.sql`, or
`schema_grant_production.sql` as appropriate. The application role needs
`SELECT`, `INSERT`, and `DELETE` on the CMP mirror for search and snapshot
replacement.

The runner can discover and fetch the latest full export automatically. SAM's
version endpoint is queried with the selected XSD version (default `6`). If
that version is not already cached, the ZIP is downloaded to a temporary file,
checked with `unzip -t`, and then moved into the cache. A matching, valid cached
archive is reused on later runs. The cache is one replaceable “latest” ZIP under
`~/sam/download/`, so daily runs do not accumulate one full archive per day.

Start with a check-only run:

```bash
bash scripts/sam_sync_full_test.sh --latest-full
```

After reviewing a successful check-only run, use `--apply` to publish the
snapshot:

```bash
bash scripts/sam_sync_full_test.sh --latest-full --apply
```

Set `SAM_XSD_VERSION` to override XSD 6 or `SAM_DOWNLOAD_DIR` to change the
cache directory. The latest-version endpoint is
`samv2-full-getLastVersion?xsd=6`; the corresponding archive URL uses
`samv2-download?type=FULL&xsd=6&version=<version>`.

On the test server, configure `PGHOST`, `PGDATABASE`, `PGUSER`, and a protected
`.pgpass` file (or `PGPASSFILE`). Point `--source-dir` at a directory with
exactly one `AMP-*.xml`, one `REF-*.xml`, and one `CMP-*.xml` from the same
full SAM export:

```bash
bash scripts/sam_sync_full_test.sh --source-dir /path/to/sam-export
```

If the full ZIP is already downloaded, pass its path directly. The runner
checks and extracts it without downloading it again:

```bash
bash scripts/sam_sync_full_test.sh --archive /home/grompilc/sam/download/samv2_full_xsd6_v12666.zip
```

For a direct ZIP download, the script also accepts an archive URL:

```bash
bash scripts/sam_sync_full_test.sh --download-url 'https://.../full-export.zip'
```

Only after a successful check-only run, add `--apply` to replace
`xt_sam_public_products`, `xt_sam_atc_classifications`, and
`xt_sam_compounding_catalog`. The database role needs `DELETE` and `INSERT`
privileges on each snapshot table. Temporary extraction files and CSV files are
removed at exit. Run logs are kept under `~/sam/logs/`, and temporary work
files are created under `~/sam/tmp/`. These locations can be overridden with
`SAM_LOG_DIR` and `SAM_TMP_DIR`.

The hosting Bash environment may not support process substitution through
`/dev/fd`. See [Bash scripts on shared hosting](bash-on-shared-hosting.md) for
the error symptoms and implementation guidance; the SAM runner avoids that
feature. During the large AMP XML extraction, it prints a heartbeat every 30
seconds; this stage can take a while because the expanded AMP file is very
large. Pressing Ctrl+C stops the run and removes its temporary working files;
the permanent catalog tables are unchanged unless `--apply` was supplied.

## APB product and tariff data (planned)

APB files are the agreed next source for a broader product-data and tariffing
workstream, including specialties and magistral preparations. APB's technical
documentation is pending. Until the formats, identifiers, update/version
rules, effective dates and tariff fields are reviewed, this SAM synchronization
remains a SAM-only import and no APB data is loaded by it. Design a separate,
auditable APB import after source mapping; preserve the distinction between
the APB source snapshot, SAM registrations, chemical identities, company
prices and dated RIZIV reimbursement rules.

The architecture agreement for the future tariffing of specialties and
magistral preparations is in [tariffing-architecture.md](tariffing-architecture.md).

Initially use this only with the test database. Keep production credentials
out of the test server environment.

The per-installation maximum number of product results is configured in
`settings_local.php` with `'sam_product_search_limit' => 20`. The default is
20, and values above 100 are capped at 100. The result page and JSON endpoint
also report when matching rows remain beyond the displayed limit. The cap
limits the response and the number of result rows rendered in the browser; it
is a practical payload and interface limit, not a PostgreSQL restriction. The
total match count is still calculated for the “shown of total” message.

Numeric input is an exact CNK lookup. For text input, the first word must begin
the Dutch/French product or package name; any following words act as extra
filters within that same name. Text searches shorter than three characters
return no matches. Substring search on the first word, abbreviation guesses,
and typo-tolerant matching are omitted so the database can use compact B-tree
prefix indexes without optional extensions. A CNK may map to more than one SAM
registration, so a CNK lookup can return multiple rows.

For an existing catalog, run `scripts/schema_sam_public_products_pack_display.sql`
as the table owner. It creates the localized package columns and fills them
from the preserved `ampp_data_json`. Run
`scripts/schema_sam_public_products_search.sql` to add the B-tree indexes used
by case-insensitive prefix searches. It does not require `pg_trgm` or another
optional extension. Existing dispensing databases receive the matching indexes
through `migrations/20261218_140000_product_prefix_search.sql`.

Callers must apply authentication and company access checks before showing
results. The helper returns SAM snapshot data; it does not decide whether a
product can legally or commercially be sold.
