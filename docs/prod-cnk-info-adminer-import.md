# Import `prod_cnk_info.csv` through Adminer

This procedure imports the shared CNK data into the existing `dt_company_product_prices` table. It avoids a direct `psql` connection, which the current hosting database does not permit. The scripts and exact procedure are versioned so the local and test databases can receive the same changes in the same order.

## One-time schema prerequisite

Apply `migrations/20261205_100000_prod_cnk_info_prices.sql` once to each database if it has not already been applied. Do not rerun it after it has succeeded; it is the schema change that adds the catalog fields and indexes.

## Prepare the CSV chunks

Run this from the repository root, using the original CSV and a new output folder:

Windows PowerShell:

```powershell
py scripts\split_prod_cnk_info_for_adminer.py `
  temp\prod_cnk_info.csv `
  temp\prod_cnk_info_adminer_chunks
```

Ubuntu/WSL:

```bash
python3 scripts/split_prod_cnk_info_for_adminer.py \
  /path/to/prod_cnk_info.csv \
  /path/to/prod_cnk_info_adminer_chunks
```

The default is 10,000 rows per file. If Adminer reports a smaller upload limit, use a lower value such as `--rows-per-chunk 3000`. The splitter checks the CSV header and row structure, validates CNKs and prices, rejects duplicate non-09 CNKs, skips CNKs beginning with `09`, and writes headerless UTF-8 CSV chunks. Keep the output folder; the same files are used for both databases.

## Load locally first

1. In Adminer, select the local database and run `migrations/20261205_120000_prod_cnk_info_adminer_stage.sql`. This creates and clears the import staging table.
2. Open `grompil_prod_cnk_info_stage`, choose **Import**, and import each generated CSV chunk in order. Select CSV, comma as separator, double quote as enclosure, UTF-8 as encoding, and leave the “first row contains column names” option off. The chunk files have no header and their columns follow the staging table's order.
3. Run `migrations/20261205_120100_prod_cnk_info_adminer_merge.sql` in Adminer's SQL command. Review the result row: `staged_rows` is the number uploaded, `skipped_09_rows` should be zero because the splitter already removed them, and `imported_rows` is the number of catalog CNKs merged. The merge is repeatable: an existing shared catalog row for a CNK is updated, not duplicated.
4. After confirming the merge, run `migrations/20261205_120200_prod_cnk_info_adminer_cleanup.sql` to remove the staging table.

## Repeat on the test database

Select the test database and repeat the same four steps with the same generated CSV chunks. This keeps local and test data aligned. Do not generate different chunks between the two runs unless the source CSV itself has changed.

If the merge reports an error, Adminer rolls back that merge transaction. Keep the staging table so the loaded rows can be inspected; correct the issue or reload the stage before retrying. Running the prepare script again intentionally drops and recreates the staging table, clearing its contents.
