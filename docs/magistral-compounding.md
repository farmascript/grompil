# Magistral compounding: principles and workflow

**Status:** first test-phase screens and operational tables are implemented; continue updating this document as workflows are tested.

This document records the design principles and implementation sequence for
magistral preparations in Grompil. Keep it current as decisions are made and
modules are implemented.

## Analysis-register interface

The registered-pot table stays visible on the analysis-register page. The
header includes a raw-material-name search using a parameterized,
case-insensitive `%term%` match before the result limit. Submitting an empty
search restores the list within the current material filter, if any. Search
requests preserve protocol return identifiers without reopening the add modal.
The **Pot toevoegen aan het analyseregister** button opens the registration form
in a Bootstrap modal. Opening the register from a weighing protocol opens this
modal automatically, preserves the material and return identifiers, and returns
to that protocol after registration. The table uses **ID** for its serial-number
column. Active pots show a pencil button, **Etiket** and **Pot is leeg** on one
line. The pencil opens the registration modal in edit mode with the existing raw material, order
line, supplier, lot, expiry, conversions, density, location and purchase price.
Activity conversion displays exactly three decimal places, including trailing
zeros, in both the register table and the edit modal. Saving it unchanged
preserves the original database precision.
**OK** updates that active pot within the current company, retains its serial
number and search context, and shows an identified confirmation. **Annuleren**
closes without submitting. Opening the add modal again resets the form to
registration mode. Inactive pots show their status as a clickable **Inactief**
label. Clicking it submits a
CSRF-protected POST to reactivate that pot within the current company, clears
the empty marker and its timestamp/user, and restores both actions. A dedicated
success message confirms the reactivation; existing search and material filters
are preserved. Conversion explanations are tooltips on the header
text. Registration, empty-marking and reactivation confirmations identify the
pot by its serial number and raw-material name, loaded within the current
company and HTML-escaped. Conversion tooltips are also available on keyboard
focus, without separate information icons.
Conversion-unit and category labels have source translations in all four
languages, so lookup keys remain readable before database translations are
published.

## Galenic-form catalogue

The shared `xt_compounding_galenic_forms` catalogue is managed by platform
operators from `compounding-galenic-forms.php`. Each row has an ASCII sort key,
a flag controlling whether it appears in the magistral-entry selector, and an
optional validity period in months (`date_peremption`). Existing active forms
start hidden after the settings migration; forms added later also default to
hidden. The selector orders enabled active forms using the database `C`
collation, and its save handler enforces the same visibility rule.

Names are editable separately in Dutch, French, English and German. The
magistral-entry selector shows only the current user's language and falls back
to Dutch when that translation is empty. Run
`migrations/20261217_184000_compounding_galenic_forms_translations.sql` on
existing databases to add the English and German name columns.

`date_peremption` is currently stored as reference configuration. It is not yet
copied to a preparation record or used to calculate an expiry date. Run
`migrations/20261217_180000_compounding_galenic_form_settings.sql` on existing
databases before using the administrator page or updated preparation form.

The analysis-register label can be sent directly to a locally assigned printer
through QZ Tray. See [local printing setup](local-printing-qz-tray.md) for
workstation installation, printer assignments, and signing configuration.

## Design principles

1. **Build a small usable core, then extend it.** Each phase should deliver a
   useful, reviewable module and leave the next phase possible without a
   redesign.
2. **Keep source data, shared reference data, company data and transactions
   separate.** Never turn an imported source snapshot into an editable
   operational record.
3. **Preserve provenance and versions.** A preparation must remain explainable
   after SAM or RIZIV publishes a newer version. Store the source/version used
   at the time and retain the actual preparation data.
4. **Make operational changes auditable.** Do not silently rewrite a completed
   preparation or dispense record. Corrections should be explicit, attributable
   and linked to the original.
5. **Make every module independently usable.** Modules communicate through
   stable identifiers and shared domain functions, not through page-specific
   HTML or duplicated SQL.
6. **Keep company-owned data tenant-scoped.** Company formulas, stock lots,
   preparation records and patient links must be isolated by `company_id` and
   protected by the application's existing access-control and RLS patterns.
7. **Separate calculations from presentation.** Unit conversions, scaling,
   reimbursement lookups and status transitions belong in reusable domain
   functions with explicit inputs and outputs.
8. **Do not make clinical or legal decisions implicitly.** Show source data,
   calculations, conditions and warnings for review by an authorized
   pharmacist. Keep the source and effective date visible.
9. **Keep patient history durable and retrievable.** A history must not become
   inaccessible merely because it is old, a patient is inactive, or a session
   has been closed. Support the practical case of retrieving records that are
   at least 40 years old, while applying the legally confirmed retention rule
   for each record category.

## Naming and module boundaries

New user-facing PHP entry points for this feature should start with `mb_`, for
example `mb_formula_catalog.php` and `mb_preparation.php`. Their visible names,
navigation labels and help text remain translatable and non-technical.

Keep the normal Grompil structure:

- the root `mb_*.php` file is a thin authenticated entry point and URL-manager
  registration;
- page/controller logic belongs under a domain folder in `src/`;
- reusable HTML-independent database and domain functions belong in `includes/`;
- templates and assets stay separate from those PHP layers.

The `mb_` prefix is for the new public module entry points. Do not add it to
shared function names, SQL table families or existing module URLs. Existing
lookup pages such as `compound-products.php` remain compatible; new
magistral-preparation screens can link to them or replace them deliberately in
a later, separately reviewed change.

## Data boundaries

Keep the existing source and reference tables in their current roles:

- `xt_sam_compounding_catalog` is the versioned SAM CMP source mirror. It
  contains both formula and ingredient records, multilingual names and source
  payloads. Imports replace or add source snapshots; users do not edit these
  rows through operational screens.
- `xt_compounding_raw_materials`,
  `xt_compounding_raw_material_sources` and
  `xt_compounding_reimbursement_codes` represent shared canonical material
  identity, source identifiers and dated RIZIV rules.
- `ct_company_compounding_raw_material_synonyms` stores one or more pharmacy-
  specific search aliases per canonical raw material. An alias can map to only
  one material within that company; different companies may use the same alias
  for different materials. Run migration
  `migrations/20261212_163942_company_compounding_raw_material_synonyms.sql`
  on existing databases.
- `xt_chem` is an imported chemical source. Link its records to canonical
  materials while retaining its original identifier and data; do not make a
  second canonical master merely to copy the same chemicals.
- Company-specific supplier details, stock, locations, prices and received
  batches belong in company-scoped operational tables, not the shared source
  catalogues.

The current SAM CMP table does not expose a dedicated relational table for
formula components. Before implementing formula scaling, inspect the actual
SAM XML/payload and define a structured formula-to-component mapping with the
source product IDs, component order, quantity, unit and any required source
metadata. Do not infer component quantities from display names.

#### APB data and tariffing (17 December 2026)

APB has been contacted and the project will continue with the files APB makes
available. This is a shared product-data and tariffing workstream, covering
specialties as well as magistral preparations and other applicable product
categories. APB's technical documentation is expected; file formats,
identifiers, update cadence, usage conditions and tariffing rules must be
reviewed before import or pricing logic is designed. Map the APB data to
Grompil's existing SAM, chemical, company-product and RIZIV data without
collapsing their different roles. Once the source fields and rules are
understood, load representative real records and then implement the relevant
tariff calculations. Until then, do not derive prices or reimbursable amounts
from sample/display data. Preserve source identifiers, effective dates,
versions and provenance for every imported record.

The agreed implementation style for future tariff rules is documented in
[tariffing-architecture.md](tariffing-architecture.md). Tariffing may use
object-oriented domain components for complex rules and calculations,
integrated through the existing procedural pages and entrypoints.

Keep these concepts distinct:

1. **Source formula:** the SAM or other source definition, including version.
2. **Company formula:** a locally created or adapted formula, with explicit
   owner, version and change history.
3. **Preparation instance:** a concrete, patient-specific job created from a
   prescription and a selected formula or entered composition.
4. **Preparation component:** planned and actual quantity for each ingredient
   used in that job.
5. **Stock batch:** a company's received raw-material lot, with supplier,
   source batch/lot number, received quantity, expiry and location.
6. **Dispense/history record:** the completed supply to the patient, linked to
   the preparation instance and its prescription number.

### Additional company preparation and product types

The company needs entry and lookup paths for three related but distinct
records. They must not be collapsed into one stock model:

1. **Stock preparations:** batches prepared in advance for later dispensing.
   They have a company-scoped slug/name and sequential `V1`, `V2`, ... code,
   a produced quantity and unit, and the preparation audit data (creator,
   protocol, valorization, production date and expiry date). They are not tied
   to a patient or prescriber. In dispensing, looking up the V-code asks for a
   quantity and deducts it from that batch; the batch remains available until
   its quantity reaches zero. Keep active and depleted batch histories
   separately accessible.
2. **Semi-finished preparations:** reusable company-specific protocol
   components. They are searchable in the protocol ingredient picker and can
   be added to a magistral or stock-preparation protocol. They have no stock
   balance or consumption tracking and cannot be selected as separately
   dispensed products. A semi-finished component is protocol-only and must not
   be inserted into the exact copy of the prescription. Preserve the existing
   distinction between prescribed and protocol-only lines (`is_prescribed`).
3. **House specialties:** company-made products that are not components of
   magistral preparations. They are searchable alongside ordinary specialties
   in the dispensing product lookup, carry a seven-digit CNK beginning with
   `09`, and use the owning pharmacy as supplier. They use the normal company
   product stock ledger and stock-management workflow.

These additions must leave the existing individual, patient-linked
preparation flow unchanged. Existing company product stock movements should
be reused for house specialties; stock-preparation batch balances remain
separate because dispensing them is quantity-based and tied to a specific
preparation batch. Confirm a concurrency-safe deduction for both stock paths
before deployment.

#### Screen implementation status (13 December 2026)

Separate entry/history routes are present for stock preparations
(`company-compounding-stock.php`), semi-finished preparations
(`company-compounding-semi-finished.php`), and house specialties
(`company-house-specialties.php`). The first two reuse the existing preparation
protocol and audit workflow while fixing the preparation type and omitting
patient/prescriber fields. House specialties reuse company product management;
that route only accepts and lists CNKs beginning with `09`, uses the pharmacy
as supplier, and exposes the existing stock movement ledger.

Validated formulas for stock preparations, semi-finished preparations and
house specialties can be corrected or extended from their protocol view.
Opening formula edit mode does not modify the stored preparation; cancelling
preserves its validated state. Saving a confirmed change records a revision,
returns the preparation to draft, clears current validation metadata and
requires new weighings and validation. The individual patient-preparation
flow is not included in this edit mode.

Weighings from the previous validated revision are marked inactive when the
change is saved. They are excluded from new validation and PDF generation, but
remain in the weighing table until the new revision validates successfully.
The older protocol PDF remains available from the preparation view and keeps
the historical weighings for its revision. New protocol PDFs use a distinct
filename and do not overwrite previous revisions. Existing databases must run
`migrations/20261213_160500_compounding_formula_weighing_revisions.sql` before
using this workflow.

This screen slice does not yet implement the remaining stock-preparation batch
balance, expiry/production date fields, separate available/depleted history,
quantity deduction from dispensing, or semi-finished selection as a protocol
component. Those require schema and dispensing-flow work before the full
requirements above are met. House specialties also still need to be added to
the dispensing product search so dispensing decrements their existing stock
ledger automatically.

### Caregiver identity, contacts and addresses

The caregiver registry is a prerequisite for prescription and preparation
workflows. Use a Grompil-owned basic entity (`bt_caregivers`), not an `xt_`
source mirror. Give each caregiver an immutable generated `caregiver_code`;
external identifiers such as RIZIV numbers are attributes, never the primary
key. Store external identifiers separately because a caregiver can have more
than one identifier or competence code and these can change over time. Keep
the identifier type/issuer, source, validity and verification information.

RIZIV numbers are canonically 11 digits. When a number is scanned or entered
in a caregiver lookup, accept 11 to 13 consecutive digits and use only the
first 11. Some scanner configurations append one or two numeric artefacts;
those trailing digits have no meaning and must not be used for lookup,
validation, or storage. Validate the check digits against the canonical
11-digit number.

Caregiver identity is shared, while contact and address details can be either
shared or company-specific. Use caregiver-owned detail tables following the
existing customer/user contact and address patterns:

- A row with `company_id IS NULL` is a shared/general contact or address,
  suitable for verified external sources such as an electronic prescription
  or an authorized external register.
- A row with a non-null `company_id` is private to that company. For example,
  one pharmacy may have received a caregiver's private mobile number that
  must not be exposed to other companies.
- Keep general and company-specific rows in the same caregiver contact table
  and the same caregiver address table, but enforce tenant access and
  uniqueness separately for the global (`company_id IS NULL`) and company
  scopes. Do not copy a company-private value into the shared row.
- Include provenance for imported/shared data (source and verification time)
  so manual edits and future source refreshes do not silently overwrite one
  another. Retain active/inactive state and the existing primary/sort-order
  behavior where applicable.
- In a company context, show applicable shared details together with that
  company's private details, clearly identifying their scope. Prefer the
  company's private value for that company when both scopes contain the same
  contact type; never use it as a fallback for another company.
- Model caregiver addresses analogously to customer addresses, including
  address type, label, street, house number, box, postal code, city, country
  and optional coordinates. A company may have a local address/label for a
  caregiver without changing the shared address.

The exact table and constraint design must be checked against the installed
PostgreSQL version and current RLS conventions before writing the migration.
The schema should not depend on nullable-column uniqueness behaving as if NULL
were an ordinary company ID: use explicit global and company-scoped unique
indexes/constraints where needed.

Proposed table names are not final until the relationships, uniqueness rules,
RLS policies and retention needs are reviewed. In particular, verify the SAM
formula-component mapping before creating its production schema.

## Historiek, bewaring en raadpleegbaarheid

Patient-linked prescriptions, preparations and completed dispensing records
must remain findable and readable over the long term. The application should
support the practical requirement that a pharmacist can retrieve and inspect
records at least 40 years old, as can be necessary for historical prescription
and dispensing data. Treat this as an archive and application-design
requirement; do not assume that every source, audit or operational record has
the same statutory retention period.

Design implications:

- Never delete a completed preparation or dispensing history as a side effect
  of closing a session, deactivating a patient, merging patient records or
  importing a newer source version. Corrections must preserve the original
  record and its traceability.
- Keep stable patient, prescription, preparation and dispense identifiers,
  together with the date, company, actor and relevant source/version snapshot.
  A patient merge must retain links from old identifiers to the surviving
  patient record.
- Make old records searchable and paginated through the normal authorized
  history screens. If cold/archive storage is introduced, retrieval should be
  transparent to the user and the record must be restored before it is shown
  as available.
- Include long-range history in backup, restore and migration planning. Verify
  that restored records retain their links, readable values and access audit
  information.
- Define retention and eventual disposal separately for each category (for
  example patient file, reimbursement evidence, source snapshots, security
  audit trail and temporary import data). Use the legally applicable trigger
  date for that category; where the patient-file rule applies, this may be the
  last patient contact rather than the row creation date.
- Keep access restricted to authorized users with the relevant patient-care
  relationship and record access in the audit trail. Long retention does not
  mean unrestricted access or keeping unrelated data indefinitely.

Before production retention or purge jobs are introduced, confirm the current
Belgian requirements with the pharmacy's responsible professional and map
each Grompil record type to the applicable rule. Article 35 of the Belgian
Quality of Healthcare Practice Act sets a 30-to-50-year period for the patient
file, counted from the last patient contact, for healthcare practitioners to
whom that provision applies. Its scope must be checked for each pharmacy data
category; reimbursement evidence and technical import data may follow
different rules. No automatic purge should be implemented from a single
platform-wide age threshold.

## User workflow

### 1. Formula and ingredient lookup

Provide a fast search by name, synonym, source code and CNK where applicable.
Show multilingual short and full names, formula/ingredient type, source,
version, validity and the source identifier. A result should open details
without modifying source data.

### 2. Prescription and preparation draft

Start from the active patient and prescription context. Select the prescriber
from the company's caregiver list by name or scanned identifier. Capture the
caregiver identity and relevant identifier as they were at prescription time,
the prescription/recept number, formula or free composition, dosage form,
prescribed amount and directions. Allow a draft to be saved before weighing;
show incomplete or missing required information without losing the draft.

### 3. Calculation and material selection

Scale the source formula to the requested amount and show each planned
ingredient quantity with its unit and calculation basis. Let the pharmacist
choose the company's actual stock batch. Display batch identity and expiry
before recording use. Keep the planned amount separate from the actual amount
weighed and require a reason when they differ beyond a configured tolerance.

### 4. Preparation and review

Use a clear, persisted status flow, initially proposed as:

`draft → prescription checked → ready to prepare → preparing → prepared →
checked → ready to dispense → dispensed`

Provide explicit cancellation and correction paths. Record who performed or
checked each step, when it happened, the procedure/reference used, actual
quantities and final amount. Do not calculate beyond-use dates or assign
preparation rules unless an approved, versioned source and company policy are
defined for that calculation.

### 5. Dispense and history

The completed preparation should appear as a line in the existing dispensing
session, linked to its preparation record. Confirming the receipt should move
the relevant information into the existing history workflow without deleting
the traceability chain. Make it possible to navigate from patient history to
preparation, component lots, formula version and source data.

## Screen layout

Prefer a preparation workbench divided into clear stages or panels rather than
one very long form:

1. Patient, prescriber and prescription.
2. Formula/composition and requested quantity.
3. Calculated ingredients and stock-batch selection.
4. Actual weighing, preparation notes and checks.
5. Dispense/receipt hand-off and historical record.

Keep the active patient and preparation identifier visible while moving through
the stages. Save draft progress server-side so multiple tabs/devices cannot
silently overwrite one another; use explicit version checks when editing the
same preparation concurrently.

## Implementation sequence

0. **Caregiver registry foundation (implemented):** shared caregiver identity,
   company-specific caregivers, professional identifiers, contacts and
   addresses are stored separately. `mb_caregivers.php` supports search and
   maintenance of local records and company-private details. Shared identity
   and general details are read-only for company managers; platform managers
   can maintain shared master records without selecting a company. Its lookup
   endpoint can be reused by the later prescription/dispensing workflow. No
   public bulk RIZIV import is assumed; imported shared records need a verified
   source and provenance.

1. **Shared APB source analysis (technical documentation pending):** inspect
   APB files and documentation for specialties, magistral data and tariffing.
   Map identifiers and fields against `xt_prod`, `xt_sam_public_products`,
   `xt_chem`, SAM CMP data, company product prices and RIZIV reimbursement
   rows; document source precedence, versions, effective dates and provenance
   before loading real records.
2. **Read-only formula explorer:** search and inspect current formula and
   ingredient source records. Add structured formula components only after the
   underlying SAM data relationship is verified.
3. **Company material stock:** manage suppliers, received lots, expiry,
   locations, quantities and company-specific prices; record movements rather
   than directly editing a stock total.
4. **Preparation draft:** create and persist patient/prescription-bound
   preparation jobs with formula version and planned composition.
5. **Execution and checks:** actual weighing, batch consumption, procedure,
   staff attribution and review/correction history.
6. **Dispense integration:** link a finished preparation to the existing
   dispensing session, receipt and patient history.
7. **Tariffing and reimbursement (blocked on source review):** after the APB
   data and technical rules have been reviewed, implement the applicable
   calculations for specialties and magistral preparations from dated,
   imported rules. Show source dates and eligibility conditions; keep product
   pricing, clinical preparation and reimbursement calculations separately
   reviewable.

Each phase should define its data contract, permission matrix, status model,
translations, template/UI behavior, migration and rollback approach before
implementation. Do not begin the next phase until the current data flow has
been exercised with representative source and company records.

### Current test-phase behavior

Reusable posologies share `dt_posology_templates` with speciality dispensing,
but `context_key` keeps those lists separate (`specialty` and `compounding`).
When creating a preparation, a user can save the entered posology to the
magistral list. Chemical lookup suggestions start after three text characters;
a complete seven-digit CNK starting with `05` is looked up exactly and shown
with the suggestion. Existing databases need
`migrations/20261211_151906_posology_contexts.sql` before deploying this version.
Ingredient entry uses one field for the selected/entered substance name and its
prescription snapshot. Units come from the expandable `compounding_units` list
in **dd_varia** (`gr`, `mg`, `cc`, `ml`, `kg`, `IE`, `kIE`); apply
`migrations/20261211_153453_compounding_units.sql` to existing databases.
In the preparation form, ingredient rows share one expanding card. Choosing a
unit adds the next empty row automatically. Galenic form, packaging, and
posology follow the ingredient card; the packaging control uses a narrower
column.
Chemical lookup uses a prefix search by default. If the query starts with a
space, each remaining word is matched in sequence anywhere in the chemical
description; repeated spaces are treated as one separator. Exact CNK lookup is
unchanged.
When a preparation is opened from dispensing, patient and prescriber are shown
as a fixed summary at the top of the form; the patient code remains hidden and
the values are submitted as snapshots. In that context, preparation type is
fixed to individual prescription; source, source reference and prescription
number controls are omitted, while their existing defaults are retained for
storage. Ingredient lookup turns spaces between terms into `%` wildcards and
retains the leading-space behavior for searching inside descriptions. Long
result lists use previous/next pagination. The page size defaults to 20 and is
configurable per company by an administrator (5–100); existing databases need
`migrations/20261212_132020_compounding_chemical_results_per_page.sql`.
Patient, prescriber and ingredient suggestions support Up/Down, Enter and
Escape keys. Selecting an ingredient moves focus to its quantity field; the
instruction field is labeled “AAA”. Ingredient suggestions show the company's
analysis-register location codes after each CNK. An optional “Plaatscode”
checkbox filters to chemicals with at least one nonblank location code; it is
off by default.
Displayed magistral quantities and measurements use at most three decimal
places across the protocol screen, read-only details, protocol PDF, and analysis
register. Stored values retain their calculation precision. Pot IDs are checked
against the ingredient when scanned, and the scan field comes before the
actual-weight field. Selecting “Pot is leeg” adds another pot and weight pair
for that ingredient.

Each ingredient row also has an administrative icon aligned beside its
description. It opens the company analysis register filtered to that chemical;
the chemical search is prefilled. If no pot exists yet, the registration form
is ready to add its first analysis entry, including a location code. Saving a
pot opened from a protocol returns to that protocol and preloads and validates
the new serial in the corresponding Pot-ID field. All return links and queries
are checked against the current company and editable preparation.
On return, a small confirmation modal shows the ingredient description and
analysis number. The excipient search also has the optional location-code
filter; it is off by default.

Analysis-register labels print at the DYMO LabelWriter 450's 99012 Large
Address label size (89 × 36 mm). The browser print stylesheet sets that page
size, removes page margins, and keeps the printed content within an 88.5 ×
35.5 mm area to avoid browser/driver rounding from advancing a second blank
label. The layout includes the pot serial, a compact Code 128 barcode for that
serial, chemical name, lot, expiry date and location. The barcode is larger and
positioned to the right of the detail lines. When activity conversion is
recorded for a pot, the label also shows its value and unit. The chemical name
uses nearly the full width of the top line, and the PDF does not force a wrap at
a fixed character count. Label content begins closer to the top edge and
synonyms are positioned higher to avoid clipping. Field labels are abbreviated
to lot, vvd, loc., act. and syn. The browser and direct QZ print paths use the
same information. The operator selects
the printer and 99012 media in the print dialog, uses 100% scaling and disables
headers and footers. DYMO lists 99012 as compatible with the LabelWriter 450.
Standard browser printing still requires the print dialog. Sending jobs
silently requires a managed kiosk-printing setup or a locally installed print
bridge/driver; the application does not currently include such a local agent.

Printer-specific analysis-label geometry is stored as data profiles under
`tmpl/labels/analysis/`. `default.json` selects the default profile, currently
`dymo_450_99012.json`; the label page also offers the available profiles and
remembers the selected profile in that browser. The Brother QL-720NW profile
uses a 62 mm DK-22205 continuous roll with a 50 mm cut length. Printer and
profile are selected separately; confirm that the selected profile matches the
printer chosen in QZ Tray. Dimensions, safe margins, text positions and barcode
size are configured in each profile rather than embedded in the company page.

In the protocol table, quantity inputs are about half their former width and
unit selectors stay compact but wide enough to show short codes such as `mg`,
`gr`, `ml` and `IE`. Actual-weight inputs have extra room for decimal digits.
Pot-ID inputs are also about half their former width, with the “Pot is leeg”
action shown as an icon button beside the field. Ingredient order remains editable in a compact number field
beside its description. An excipient is searched in the same chemical catalog
as a prescribed ingredient; when saved, it is linked to its catalog material
when available and inserted at the top of the protocol table. The adjacent `+`
button adds the selected excipient. The protocol table shows each line's `AAA`
instruction before the prescribed quantity. The exact prescription copy places
the instruction after its ingredient and before its quantity, separates
ingredients with semicolons and ends with a period.

Prescribed ingredients and excipients are displayed in separate groups.
Excipients appear below a thin “Excipients” divider and use their own sequence
starting at 1. If no excipients have been added, the group displays `0. none`.
Searching by a company synonym still saves the canonical raw-material
description and raw-material ID, never the synonym text. Pressing Enter selects
the only search result; in the excipient picker this also adds it to the
protocol. An excipient can be removed with the trash icon in its actual-weight
cell; its linked weighing records are removed with it and the deletion is
recorded in the preparation event log. Migration
`migrations/20261212_171754_compounding_excipient_delete.sql` grants the app
role the required delete access.

When a new preparation is started from the dispensing screen with F9, closing
its modal returns to `dispense.php`, preserving the active dispensing status
and selected patient when available.

The galenic form is recorded with a separate required batch quantity and unit
(for example, `300 gr` or `20 stuks`). These values are stored separately from
the form description for later quantity calculations. The unit list comes from
`dd_varia`; `stuks` is seeded by migration
`migrations/20261212_134623_compounding_galenic_quantity.sql`.

The recent preparations list shows the creation date and creator's acronym.
Its creator column is labelled “Invoer”. For validated preparations, an
accessible PDF icon sits beside the M-code instead of displaying the P-code;
the icon opens the stored protocol PDF. The protocol card uses the same icon.
Company administrators can permanently delete a preparation after a browser
confirmation; its weighings, events, ingredient lines, and stored protocol PDF
are deleted with it. Clicking an M-code opens its read-only detail modal.
The validated protocol PDF separates the packaging from the prescribed copy
and the prescribed copy from the protocol with blank spacer lines. Each
ingredient shows the signed percentage deviation of the summed actual weight
from its planned protocol quantity, after its recorded pot number. The PDF also
identifies who entered the preparation, created the protocol, performed the
weighings, and validated it; when more than one person weighed ingredients,
all distinct weighing users are listed as executors.

## Official references to verify during implementation

- [RIZIV: reimbursement of magistral preparations](https://www.riziv.fgov.be/nl/thema-s/verzorging-kosten-en-terugbetaling/wat-het-ziekenfonds-terugbetaalt/geneesmiddelen/geneesmiddel-terugbetalen/magistrale-bereidingen)
- [FAGG: Royal Decree of 21 January 2009 concerning pharmacists](https://www.fagg-afmps.be/sites/default/files/downloads/AR-KB-2009-01-21-pharmaciens.pdf)
- [Belgian Quality of Healthcare Practice Act of 22 April 2019, Article 35](https://etaamb.openjustice.be/nl/wet-van-22-april-2019_n2019041141.html)
- [Ordomedic: patient-file retention and GDPR context](https://ordomedic.be/nl/faq/bewaring-van-pati%C3%ABntendossiers)

These references help identify data and workflow requirements; review the
current applicable rules before implementing automated decisions or claims.
