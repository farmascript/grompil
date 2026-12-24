# GUI style guide

Use these shared colors when adding application forms, dialogs, and suggestion
lists. The aim is to give controls a consistent background and keep white input
fields easy to distinguish.

## Neutral surfaces and controls

| Use | Color | Current example |
| --- | --- | --- |
| Main application page | `#f6f8f2` | Shared page background (`--paper` in `assets/app.css`) |
| White surface | `#ffffff` | Cards, modal headers, and form controls |
| Muted form/content surface | `#f1f5f3` | Address suggestions and the patient add/edit modal body |
| Muted surface border | `#cbd8d2` | Border around the address suggestion list |
| Muted surface hover/active | `#dfeae5` | Hovered or keyboard-selected address suggestion |
| Text on active muted surface | `#183b32` | Address suggestion hover/active text |
| Deceased record surface | `#f4eeee` | Patient/customer suggestions when marked deceased |
| Deceased record border | `#dfcaca` | Border around a deceased suggestion |
| Deceased record text | `#533b3b` | Text on a deceased suggestion |

For data-entry dialogs, keep the general modal background white. Use
`#f1f5f3` on the cards that group related fields, and leave the inputs white
with their normal control border. This contrast helps users see each data-entry
group without tinting the surrounding dialog.

Search and filter forms may use the same `#f1f5f3` surface on a separate card
when they need to stand apart from result cards. Keep their input controls white.

For suggestions, use `#f1f5f3` for the list and its rows, `#cbd8d2` for the
outer border, and `#dfeae5` with `#183b32` text for hover and keyboard selection.
Do not use the hover color as the resting background.

The current shared implementation is in `assets/app.css` (`.address-suggestions`)
and the dispensing modal rules are in `assets/dispensing.css` (`#patientModal .modal-body`
and `#contact-manager-modal .contact-manager-row`).
Keep future screens aligned with these colors and roles.

## Price display

Display AP, PP, and other euro amounts in one fixed format: two digits after a
dot, followed immediately by `€`, including trailing zeroes. Examples are
`2.25€`, `220.15€`, `3288.10€`, and `0.00€`. Do not add a thousands separator
or display `EUR` for euro amounts. Keep the stored numeric precision unchanged;
this is a display rule, not a database rounding rule.

Price values in lists and tables must align by their right edge. Use
`.price-amount` for the value, which reserves a common width, right-aligns the
text, and uses tabular digits. A missing price remains blank or a dash according
to the surrounding workflow; never display a missing value as `0.00€`.

Mark deceased patient/customer suggestions with the muted rose surface and text
colors above. This is a resting state distinct from the green-gray active and
hover surfaces; keep the deceased marker and date readable in both states.

## Progressive forms

For optional, repeatable records such as an extra address, contact, or
identification number, do not show an empty input card by default. Show a clear
button such as **Add identification** and reveal the blank form only after the
user activates it. Keep existing records visible. After revealing the form,
move focus to its first useful input; expose the expanded/collapsed state with
`aria-expanded`. Use this pattern consistently for additional records instead
of adding another permanently empty card.

## Herbruikbare modalen en acties vanuit context

Wanneer dezelfde actie op verschillende schermen nodig is, bied ze waar
praktisch rechtstreeks vanuit de huidige werkcontext aan met dezelfde
herbruikbare modaal en gedeelde afhandelroutine. Zo hoeft de gebruiker voor
een korte taak niet telkens eerst naar een aparte keuzepagina te navigeren.

Een gedeelde modaal hoort dezelfde validatie, rechtencontrole, opslaglogica,
foutmeldingen en succesfeedback te gebruiken, ongeacht waar ze geopend wordt.
Geef de modaal de relevante context mee, zoals het geselecteerde product of de
actieve company, en controleer die context ook server-side. Sluiten of
annuleren mag geen wijzigingen bewaren die nog niet bevestigd zijn.

Gebruik een modaal voor een afgebakende taak die in de huidige workflow past.
Een uitgebreide workflow met veel stappen, eigen navigatie of een groot
overzicht mag een volwaardig scherm behouden. Dat scherm en de modaal kunnen
wel dezelfde gedeelde componenten en bedrijfslogica gebruiken. Vermijd aparte
kopieën van dezelfde modalemarkup of dezelfde actie-algoritmes per scherm.

## Keyboard order in forms

Keep the browser's natural Tab order aligned with the form's visual and data-entry
order. Tab should move through enabled inputs, selects, text areas, and intentional
actions in that order. Field labels, section titles, card headings, and explanatory
text must not become extra Tab stops, even when they carry a translation-key
tooltip for administrators. Keep those tooltips available on hover and use
`tabindex="-1"` for their non-interactive text wrappers. Do not use positive
`tabindex` values to reorder a form; arrange the controls in the correct DOM order.

## Form control identifiers

Give every form control a unique, stable `id` and a meaningful `name`. Use the
`name` that the server expects for submitted values; controls handled by
JavaScript still need an `id` and should have a meaningful `name` when they
represent a setting. Connect visible labels to controls with `<label for="…">`;
when there is no visible label, provide an accessible name with `aria-label`.
Do not rely on `aria-label` alone to satisfy browser form and autofill guidance:
the browser inspector may flag controls that have neither `id` nor `name`.

## Search suggestions

For name and code lookup fields, use type-ahead suggestions after at least three
characters by default. Debounce requests (about 200 ms), cancel an older request
when the query changes, and clear old results immediately so they cannot be
mistaken for matches to the new text. Do not show the whole catalogue when the
field is empty. Render suggestions in a positioned list below the input, keep
the list usable with Arrow Up/Down, Enter, and Escape, and announce status or
empty-result messages accessibly. Build suggestion labels with text nodes (for
example `textContent`) rather than injecting server text as HTML. Keep an
explicit submit/search fallback where the screen already has one. A module may
use a different minimum only when its lookup requires it; document that local
exception beside the module behavior.
