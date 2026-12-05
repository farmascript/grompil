# Import `prod_cnk_info.csv` through Adminer

This procedure imports the shared CNK data into the existing `dt_company_product_prices` table. It avoids a direct `psql` connection, which the current hosting database does not permit. The scripts and exact procedure are versioned so the local and test databases can receive the same changes in the same order.

## One-time schema prerequisite

Apply `migrations/20261205_100000_prod_cnk_info_prices.sql` once to each database if it has not already been applied. Do not rerun it after it has succeeded; it is the schema change that adds the catalog fields and indexes.

## Prepare the SQL chunks

Run this from the repository root, using the original CSV and a new output folder. This creates SQL files, not CSV upload files: each file names the staging table explicitly and wraps its insert in a transaction.

Windows PowerShell:

```powershell
py scripts\make_prod_cnk_info_adminer_sql.py `
  temp\prod_cnk_info.csv `
  temp\prod_cnk_info_adminer_sql
```

Ubuntu/WSL:

```bash
python3 scripts/make_prod_cnk_info_adminer_sql.py \
  /path/to/prod_cnk_info.csv \
  /path/to/prod_cnk_info_adminer_sql
```

The default is 10,000 rows per file. If Adminer reports a smaller upload limit, use a lower value such as `--rows-per-file 3000`. The converter checks the CSV header and row structure, validates CNKs and prices, rejects duplicate non-09 CNKs, skips CNKs beginning with `09`, escapes text safely, and writes UTF-8 SQL chunks. Keep the output folder; the same files are used for both databases.

## Load locally first

1. In Adminer, select the local database and run `migrations/20261205_120000_prod_cnk_info_adminer_stage.sql`. This creates and clears the import staging table.
2. Click **Importeren** in the left-hand menu (in the current Adminer layout it is directly below **SQL opdracht**). This screen imports SQL, so do not choose the original CSV or the earlier CSV chunks here. Use **Choose files** to select each generated `.sql` file from `temp\prod_cnk_info_adminer_sql`, then click **Uitvoeren**. The SQL itself specifies `public.grompil_prod_cnk_info_stage` as its target, so Adminer does not need to infer a table. Run the files in numeric order and wait for each one to finish before starting the next.
3. Run `migrations/20261205_120100_prod_cnk_info_adminer_merge.sql` in Adminer's SQL command. Review the result row: `staged_rows` is the number uploaded, `skipped_09_rows` should be zero because the splitter already removed them, and `imported_rows` is the number of catalog CNKs merged. The merge is repeatable: an existing shared catalog row for a CNK is updated, not duplicated.
4. After confirming the merge, run `migrations/20261205_120200_prod_cnk_info_adminer_cleanup.sql` to remove the staging table.

## Repeat on the test database

Select the test database and repeat the same four steps with the same generated SQL chunks. This keeps local and test data aligned. Do not generate different chunks between the two runs unless the source CSV itself has changed.

If the merge reports an error, Adminer rolls back that merge transaction. Keep the staging table so the loaded rows can be inspected; correct the issue or reload the stage before retrying. Running the prepare script again intentionally drops and recreates the staging table, clearing its contents.
