<!--
/**
 * @date_cre: Wed 2026-12-02 18:32:15
 * @date_mut: Fri 2026-12-04 10:32:46
 *
 * @credit_software: Lieven Maus
 * @credit_code: ChatGPT, Codex
 *
 * @copyright: gromPil SaaS - copyright 1981-present - Lieven Maus
 * @info_email: info@grompil.com
 *
 * @description: Documents the company product, stock, location, and price management workflow.
 */
-->

# Company product management

`xt_prod` stores one row per `(cnk, volgcode)`: code `0` is the main name, while further codes retain alternate names and synonyms. Searches match all names but return one suggestion per CNK, showing the code-0 name when available.

## Scope of this first implementation

The shared catalog stays company-independent. The application searches `xt_prod`, `xt_sam_public_products`, and `xt_chem` when those source tables are installed. In dispensing, `xt_prod` is the primary product-name and CNK catalog; SAM adds registration and package details when later workflows need them. A company creates a product association only when it starts managing that CNK. A CNK not found in the available sources can still be entered manually with a company-side description. No full catalog is copied into every company.

The company administrator opens **Artikelbeheer** from the company dashboard or the navigation. The page can:

1. Search the available catalog by exact CNK or by type-ahead from three characters. The suggestion list can be navigated with the keyboard and shows the package display when the source provides it. Selecting a suggestion adds that CNK to the active company.
2. Add a catalog CNK to the active company, or enter a seven-digit CNK and description manually.
3. Assign multiple company-specific location codes to one CNK.
4. Configure minimum stock, reorder threshold, order quantity, and a preferred supplier. Stock counts and stock movements are whole-number units; decimal quantities are not accepted or stored.
5. Record an opening balance, receipt, return, or signed correction. Completed dispensing sessions automatically append negative movements; corrections append only the signed difference. The current stock is the sum of those movements; movements can optionally be assigned to a location.
6. Record price versions for base purchase price, public price, maximum public price, or another price. Each version captures its VAT category, source, supplier where relevant, validity start, and legal notes. Adding a replacement closes the active version with the same price type and supplier; previous versions remain visible.

In product search suggestions and on dispensing lines, the current effective public price (`PP`) is shown immediately before the stock column using the shared fixed price format (`12.25€`). Price values are right-aligned with tabular digits so amounts share a right edge. The `wett.` column shows the selected catalog row's `code_wett` value. The company public-price version takes precedence over company catalog data, which takes precedence over the shared catalog value. When no public price is available, the PP display stays blank. See [docs/gui-style-guide.md](gui-style-guide.md) for the application-wide AP/PP display agreement.

All company-owned rows carry `company_id`, use composite product references, and have row-level security. Dispensing users can open the read-only Bestelrol; product association, stock settings, location editing, and prices remain limited to company administrators.

## Data model

| Table | Use |
|---|---|
| `ct_company_products` | Sparse company-to-CNK association and local description fallback |
| `dt_company_product_stock_settings` | Minimum/reorder/order quantities, legacy supplier text, and optional preferred wholesaler relationship |
| `dt_company_product_locations` | Multiple active location codes per company CNK |
| `st_company_product_stock_movements` | Append-only operational stock ledger, optionally tied to a location and purchase-order line |
| `dt_company_product_prices` | Shared per-CNK source prices and metadata, company-specific source overrides, and versioned company price entries |
| `ct_company_wholesalers` | Company-specific relationship and ordering settings for a wholesaler in `bt_companies` |
| `ct_purchase_orders` | Company-scoped order header |
| `dt_purchase_order_lines` | Order lines with immutable product/package/price context |

Amounts are stored as numeric values, not formatted strings. CNKs are text so leading zeroes are retained. The source catalog is not changed by company-specific editing.

## Shared CNK price data

The existing `dt_company_product_prices` table also stores the shared rows imported from `prod_cnk_info.csv`; no second price table is used. A row with `price_type = 'catalog_info'` and `company_id IS NULL` is the shared source record for one CNK. A row of that type with a company ID overrides the shared source record for that CNK. The imported columns are retained as source fields: `pp`, `ap`, `btw_code`, `code_vvd`, `code_type`, `code_wett`, `pp_type`, `verkoops_vorm`, `bewaarcode`, `recept_nodig`, and `stup_nr`. `catalogue_source` records the input source name.

`pp` is the public price and `ap` the purchase price. Both use `NUMERIC(12,4)`; zero is a real zero-euro amount. Empty input values become SQL `NULL`. CNKs beginning with `09` are skipped by the importer. CNKs remain text, including leading zeroes. The shared `btw_code` is also copied to the generic `vat_category` field used by existing purchase-price records.

Company-specific versioned price rows (`base_purchase`, `public`, and other existing types) continue to take precedence over the imported values for their respective price type. If there is no company price version for `base_purchase` or `public`, the effective-price helper falls back to `ap` or `pp` from the company-specific catalog row, then the shared row. Only platform operators may insert or change shared rows; approved company users can access their own company rows. Ordinary modules should resolve prices through `grompil_company_product_effective_prices()` and source metadata through `grompil_company_product_catalog_info()`.

Apply `migrations/20261205_100000_prod_cnk_info_prices.sql` once to each existing database. The shared catalog import can then be run with Adminer; this also works when the host does not allow a direct PostgreSQL connection from the shell. The complete procedure is in [prod-cnk-info-adminer-import.md](prod-cnk-info-adminer-import.md). It uses the checked-in staging, merge, and cleanup SQL files under `migrations/20261205_120000...` and `scripts/make_prod_cnk_info_adminer_sql.py`. Generate the SQL chunks once, then import those same chunks first into the local database and afterward into the test database. The converter validates the header, row shape, seven-digit CNKs, numeric prices, and duplicate non-09 CNKs; it skips the 09 series and writes safely escaped UTF-8 SQL. The merge validates again, applies the shared-row RLS context, and upserts the staged rows. `0.0000` remains a zero price; blank price fields become SQL `NULL`. The source CSV and generated chunks can remain outside Git.

Shared read/write entry points for later modules are in `includes/company_products.php`: `grompil_company_product_catalog_search()` searches the common catalog and returns CNK, description, and available package display; other helpers find a company CNK, calculate stock for the whole item or a location, resolve price versions for a date, and append a stock movement. New modules should call these helpers instead of maintaining separate catalog, stock, or price logic.

## Boundaries and next integrations

This module stores and displays company-specific data and receives stock deductions from completed dispensing. It does not yet calculate a retail price, create or send purchase orders, receive deliveries, check prescription or reimbursement rules, or validate legal price limits. A `public_maximum` price is a recorded ceiling, not an automatic rule applied to the company's public price. Those behaviors must be added through reusable product/price/stock services so every module reads the same company-scoped data.

APB has been identified as the next source for a shared product-data and
tariffing workstream, including specialties and magistral preparations. APB's
technical documentation is pending. When available, map its identifiers,
prices/tariffs, validity dates and versioning against the shared catalogs and
the existing versioned company-price model before adding an importer or
automatic calculations. Keep imported source values and provenance distinct
from company overrides and effective prices.

The purchase-data foundation, wholesaler relationship management, draft-order creation from the Bestelrol, and a read-only order-history screen are now in place. Transmitting orders and receiving or checking deliveries remain future work; the matching delivery menu entries are shown as inactive placeholders. See [company-purchasing.md](company-purchasing.md) for its workflow, dispensing integration and extension rules. Existing `preferred_supplier` text is retained for compatibility while modules migrate to `preferred_wholesaler_company_id`. The stock ledger remains the source of truth; no module may directly update a stock total. The **Bestelrol** view includes items at or below their reorder threshold, including negative stock.

## Candidate product-name import

Run the schema upgrade `migrations/20261204_163034_xt_prod_sequence_code.sql` as a database administrator before deploying the updated catalog lookup or importing additional names. Existing rows receive `volgcode = 0`; the new primary key is `(cnk, volgcode)`.

Convert the candidate data with `bash scripts/convert_xt_prod_candidate.sh input.csv output.csv`. The script reads ordinary CSV quoting (quoted and unquoted fields), accepts an optional header, separates Dutch and French text when both are packed into one field using `@@@`, strips terminal `@@@`, collapses repeated whitespace, and skips CNKs beginning with `09`. Each output row has `source_code = temp` and keeps the original numeric volgcode. It quotes all output fields, including empty descriptions, so PostgreSQL imports those as empty strings rather than `NULL`. It aborts on malformed rows or duplicate `(cnk, volgcode)` keys instead of producing a partial output file.

After reviewing the generated UTF-8 CSV, load it into the shared table, for example with `\copy public.xt_prod (cnk, volgcode, description_nl, description_fr, source_code) FROM 'output.csv' WITH (FORMAT csv, HEADER true, ENCODING 'UTF8', FORCE_NOT_NULL (description_nl, description_fr))`. The catalog search displays volgcode 0 as the preferred name, but searches all stored names and returns one selectable item per CNK.

## Database and translation workflow

For an existing database, back it up and apply `migrations/20261202_183215_company_product_management.sql`, `migrations/20261204_103246_company_purchasing_foundation.sql`, `migrations/20261204_110033_dispensing_stock_movements.sql`, `migrations/20261204_111512_whole_stock_quantities.sql`, and `migrations/20261205_100000_prod_cnk_info_prices.sql` in that order as a database administrator before deploying these data changes. The whole-stock migration stops if it finds fractional stock/order counts, so those rows can be reviewed instead of silently rounded. The migrations enable tenant row-level security and grant the detected application role access. New databases receive the same structure from `schema.sql`.

After deploying the language files, open **Vertalingen beheren**, import missing texts, and publish the language files. Then sign in as a company administrator and use **Artikelbeheer** from the dashboard. Dispensing users can open the read-only **Voorraad / Bestelrol** from the dispensing screen; company product setup remains available to administrators. No catalog source is required to exercise manual CNK entry; catalog search results depend on which source catalogs are installed and populated.

