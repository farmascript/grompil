# gromPil SaaS Bruno collection

This collection contains a read-only example for Grompil's address lookup API.

## Run the example

1. Open this collection in the Bruno VS Code extension.
2. Select the **Test** environment.
3. Run **address → Search postal code**.

The request calls `address_api.php?type=postal&q=1000` on the Grompil test
environment. Its response is a normalized list of Belgian postal-area
suggestions. The request makes no changes to Grompil data and contains no
credentials or patient information. Grompil's endpoint queries the official
BeSt address service.
