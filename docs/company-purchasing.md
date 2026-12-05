<!--
/**
 * @date_cre: Fri 2026-12-04 10:32:46
 * @date_mut: Fri 2026-12-04 10:32:46
 *
 * @credit_software: Lieven Maus
 * @credit_code: ChatGPT, Codex
 *
 * @copyright: gromPil SaaS - copyright 1981-present - Lieven Maus
 * @info_email: info@grompil.com
 *
 * @description: Documents the initial company purchasing data model and its workflow boundaries.
 */
-->

# Company purchasing: initial data foundation

## Purpose and current scope

This is a small data foundation and first workflow slice for company-specific purchasing. It supports managing a company's wholesaler relationships, preparing draft orders from the reorder list, order history, and linking accepted deliveries to the existing stock ledger. It does not yet transmit orders, receive deliveries, or process supplier invoices.

The model is deliberately sparse: shared products remain in `xt_prod` and related catalog tables. A company has a `ct_company_products` row only for a CNK it manages. A wholesaler is an ordinary `bt_companies` record classified as `wholesaler`; the wholesaler's addresses and contacts use the existing `dt_company_locations` and `dt_company_contacts` tables. No second company, address, or contact registry is introduced.

## Tables and responsibilities

| Table | Responsibility |
|---|---|
| `ct_company_wholesalers` | A buyer company's relationship with one wholesaler, including its supplier account reference, preferred order method, and extensible non-secret technical settings. |
| `ct_company_products` | Existing sparse association between a company and a CNK it manages. |
| `dt_company_product_stock_settings` | Existing thresholds and quantities, plus an optional preferred wholesaler relationship. The previous free-text `preferred_supplier` remains during migration of existing UI/data. |
| `ct_purchase_orders` | Order header, buyer, wholesaler, order number, method, status, timestamps, currency, and notes. |
| `dt_purchase_order_lines` | Whole-unit ordered quantity and a snapshot of CNK, description, packaging, supplier item reference, purchase price and VAT information. |
| `st_company_product_stock_movements` | Existing append-only ledger of signed whole-unit stock counts. Receipts can link to purchase lines; sales and their corrections link to dispensing history. |

All purchasing records carry `company_id`, composite foreign keys, tenant row-level security, and application-role grants. A pharmacy can only manage its own supplier relationships and orders. A wholesaler does not receive access to the buyer's order records through this relationship.

## Intended workflow

1. A platform administrator registers the wholesaler as a company and sets its classification to **Groothandel**. A wholesaler record does not need a Grompil administrator account; the KBO lookup is optional and its failure does not prevent manual entry. Shared company details, locations and contacts remain in the existing company modules.
2. A company administrator creates an active wholesaler relationship in **Groothandels beheren**. The supplier account reference and order method belong to that buyer/wholesaler relationship, not to the global wholesaler company. The wholesaler's company slug is shown as its code from `bt_companies`.
3. Product-level reorder settings can point to that relationship. A company still manages only the products it has associated with its own catalog.
4. From **Bestelrol**, a dispensing user selects a linked wholesaler and prepares a draft order. Product lines use their configured order quantity; if none is set, the quantity fills the gap from current stock to the reorder threshold, with at least one unit. Products with a preferred wholesaler are included only in that supplier's order. Each line stores an immutable product/package/price snapshot.
5. The order is currently saved as a draft. The interface states that it has not been sent. Manual and electronic transmission remain future integrations using the relationship's order method and supplier settings.
6. On delivery, a future receiving workflow compares the delivery with the order. Only accepted quantities become positive stock movements of type `receipt`, linked to the order line. Partial deliveries create additional movements for that line. A linked `correction` movement can document a receipt correction without editing or deleting ledger history.
7. Received quantity is derived from the signed sum of linked receipt/correction movements. The future receiving service updates the order to `partially_received` or `completed` in the same database transaction as its stock movements. It must reject over-receipt or invalid status transitions according to an explicit business rule.
8. The purchase amount can be derived from ordered quantity and the stored unit price snapshot. Matching an invoice, recording invoice numbers, credits, and price differences is a later workflow; those documents must not overwrite order or stock history.

Every stock change must go through the shared stock movement service and ledger. Do not add a writable stock-total field or update a balance directly. The order history can be read by joining `ct_purchase_orders`, `dt_purchase_order_lines`, and linked stock movements.

## Dispensing and the order list

When a dispensing is definitively completed, each sold CNK creates a negative whole-unit `dispense` movement linked to the completed dispensing history. A first sale also creates the sparse `ct_company_products` association if the company did not manage that CNK yet. The quantity is deducted from the company-wide balance; no storage location is guessed automatically. Stock balances, reorder thresholds, order quantities and ordered product units do not use decimal places.

An open dispensing session does not affect stock. Discarding it therefore requires no stock reversal. When an existing dispensing history is corrected, the application compares its currently recorded net stock effect with the corrected lines and appends only the signed difference as a `correction` movement. This covers deleted lines and changed quantities without editing the stock ledger. Corrections to older history that predates stock tracking establish the current lines as the first recorded stock effect.

The **Bestelrol** is a stock view, not a purchase-order record: it lists managed products whose balance is at or below the reorder threshold. A negative balance is included automatically, even when no explicit threshold has been configured (the default is zero). It shows the effective AP and VAT code per product. The expected order quantity is used to calculate subtotals by VAT code and a bold overall total beside the return-to-dispensing button. If a purchase price is missing, the affected VAT subtotal and overall total are shown as unavailable. AP and other prices follow the shared two-decimal, dot-separator, trailing-euro-sign format in [docs/gui-style-guide.md](gui-style-guide.md). Forwarding the list creates `ct_purchase_orders` and `dt_purchase_order_lines` with an immutable price and product snapshot.

The **Bestellingen** page initially loads order headers and their aggregated purchase totals from saved line snapshots. It shows the order creation date/time, total, wholesaler, sent date/time, order number, status and details action in aligned columns. In the detail modal, created and sent timestamps are labeled separately because they can differ; current manual forwarding sets them at the same time. Unit AP and VAT-group totals in the detail modal are rounded to two decimal places. A VAT subtotal is unavailable when one of its lines has no AP. The bold order subtotal sums lines with a known AP; an asterisk and tooltip indicate when one or more line prices are missing. EUR is displayed with the euro symbol. Selecting an order’s details button fetches that one order’s saved product lines into a modal; the modal search filters those loaded lines by CNK, description, packaging, quantity, price, or VAT. This keeps large order histories and orders with many lines from being downloaded all at once.

## Extension rules

- Treat this schema as a starting point, not a closed contract. Add behavior through small migrations and reusable services, keeping company scoping and historical traceability intact.
- Keep wholesaler connection configuration in `ordering_settings` only when it is non-secret, structured JSON with documented keys and validation. Passwords, private keys, tokens and other credentials belong in a protected secret store, never in this JSON or ordinary company fields.
- Add separate receipt/delivery records only when the workflow needs a durable delivery-note header, rejected quantities, a staged inspection, or multiple deliveries with their own supplier documents. Until then, linked ledger movements are sufficient and avoid an extra table.
- Add lot numbers and expiry dates as receipt-level/product-batch data when those rules are implemented; do not make current stock rows pretend to represent batches.
- Add FAGG controlled-substance vouchers and related audit records as a dedicated regulated workflow when requirements and interfaces are known. Do not overload order notes or generic JSON for legally significant records.
- Add invoice and credit-note records separately when reconciliation is implemented. Preserve original order-line snapshots and stock movements when a supplier invoice differs from the order.
- Keep order interfaces, manual entry, electronic ordering, receiving, stock, dispensing and future billing on shared catalog, price and stock services rather than duplicating business rules in each screen.

## Deployment and current implementation boundary

For an existing database, apply `migrations/20261204_103246_company_purchasing_foundation.sql` after the company product-management migration, then apply `migrations/20261204_110033_dispensing_stock_movements.sql` after the dispensing-history tables exist, followed by `migrations/20261204_111512_whole_stock_quantities.sql`. The final migration converts quantities to whole units and stops if fractional values need review. A fresh database receives the same structures from `schema.sql`. The first migration registers the `wholesaler` company classification and grants tenant-scoped access to the new purchasing tables; the second links stock movements to dispensing history.

The current interface adds a Bestelrol view, wholesaler relationship management, draft-order creation from the Bestelrol, a read-only list of recorded orders, and dispensing navigation for stock, orders and deliveries. It does not yet send orders, receive deliveries, or inspect deliveries; those menu entries remain inactive. These workflows can be developed incrementally against this foundation and revised by later migrations as the real pharmacy workflow is tested.
