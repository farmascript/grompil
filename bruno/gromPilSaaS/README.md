# gromPil SaaS Bruno collection

This collection contains a read-only example for Grompil's address lookup API.

## Run the example

1. Open this collection in the Bruno VS Code extension.
2. Run **address → Search postal code** using the arrow at the right end of the URL bar.

The request calls `https://test.grompil.com/address_api.php?type=postal&q=1000`.
Its response is a normalized list of Belgian postal-area
suggestions. The request makes no changes to Grompil data and contains no
credentials or patient information. Grompil's endpoint queries the official
BeSt address service.
