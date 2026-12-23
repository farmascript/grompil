# Dispensing templates

The dispensing workflow keeps its PHP logic in `src/pharmacy/dispensing.php`.
Its HTML is rendered from `tmpl/modules/dispensing/<variant>/`. The current
variants are `standard` and `wide`.

## Choose a company layout

Each company stores its selected layout in `ct_company_preferences`. A company
administrator with the `company.settings.manage` permission can change it on
the company settings page. Companies without a saved preference use `standard`.

The available choices are the active child entries in the `dispensing_templates`
list in `ft_dd_varia`. The stable key must match a folder under
`tmpl/modules/dispensing/`; entries without a matching folder are not offered.
The display label comes from the entry's translation token in `dd_varia`.

## Keep GUI changes in sync

For every GUI change to the dispensing workflow, inspect **every active template
variant** and apply the change to each variant where it belongs. This includes
`standard/` and `wide/`, and any variants added later. Check both the main page
and any component rendered by the page. Do not assume a change to `standard/` is
inherited by `wide/`: a variant's `dispensing.html` is a complete page template
and may override the standard page. Reusable components inherit from `standard/`
only when the variant does not provide its own copy. If a component is shared by
fallback, verify that each active variant resolves to that component; if a
variant has its own copy, update that copy too. Before finishing, compare the
affected files across the active variants and record which variants were checked.

The current variants are `standard` and `wide`; treat this as a changing list.
When a new variant is added, include it in the same review for future GUI work.
Before finishing a GUI change, compare the affected page and component files in
all variants, preserve the JavaScript interaction contract, and note any
intentional difference that means a change should appear in only some variants.

Product-line CNK codes are rendered by the shared `assets/dispensing.js` as
links to a Google search for the quoted text `"cnk <code>"`, opening in a new
tab. Hover and focus retain the ATC tooltip when classification information is
available. Both `standard` and `wide` use this shared renderer and styling.

## Add a design variant

Create a folder such as `tmpl/modules/dispensing/<new-name>/`. Add a
`dispensing.html` file for the main screen. A variant can override any of the
smaller `dispensing_*.html` components; components it does not provide inherit
the matching file from `standard/`. Add a stylesheet under `assets/` and link it
from the variant's main HTML file.

Then add an active child to the `dispensing_templates` list in the platform
lists manager. Use the folder name as its stable key and a translation token as
its content. Templates receive translated text and data through `@token@`
placeholders. Values beginning with `_` are HTML fragments supplied by the
application. Preserve IDs, form fields, `data-*` attributes, and ARIA
relationships used by `assets/dispensing.js`; these form the interaction
contract between the design and the application logic.

Apply `migrations/20261113-090000_company_dispensing_template.sql` to databases
that already exist, then run the matching `schema_grant_*.sql` file so the
application role can access the new table. Fresh databases receive the table
and seed entries through `schema.sql`.
