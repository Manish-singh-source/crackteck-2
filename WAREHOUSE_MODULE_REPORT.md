# Warehouse Module Report

**Date:** 26 Dec 2026
**Compared with:** Warehouse_Module.md (Warehouse Module PDF), pages 1 to 8
**Tested on:** local site only (http://127.0.0.1:8000). Not tested on the live site or in the real mobile apps.

## Result

All 12 warehouse sections described on pages 1 to 8 are built, and the main workflows pass their tests.

**The md file has only 8 of the PDF's 44 pages.** It stops in the middle of section 11 (Vendors). Pages 9 to 44 have not been compared with the system. Please send them if they contain more requirements.

## What was checked

| Section | Before | Now |
|---|---|---|
| 1. Dashboard | A different analytics page | Stock boxes, recent activities, pending actions and quick actions. The old page is still there as the Warehouse Intelligence Dashboard |
| 2. Product Catalogue | Existed; stock could be typed in by hand | Filters, Excel export, automatic SKU, serialized or non-serialized type. Stock can no longer be typed on the product form |
| 3. Purchases | Only vendor bills | Purchase Orders (new) and Direct Purchases, with history and print |
| 4. Goods Receipt (GRN) | Basic receipt | Partial receipt, damaged quantity, serial numbers, rack, challan upload, draft and print |
| 5. Stock Management | Stock figures only | Physical, reserved and available stock, full history, export, and adjustments that need approval |
| 6. Warehouses & Branches | Existed | Stock totals per warehouse; a warehouse with stock or stock history cannot be deleted |
| 7. Stock Transfers | Between warehouses only | Also to and from engineers; partial, damaged and missing units; print |
| 8. Engineer Stock | Missing | Request, issue, use, return and check of the return |
| 9. Serial & Warranty | Existed in part | Serial list with status, location and warranty; status follows the stock movements |
| 10. Damaged & Scrap | Scrap list only | Damaged stock, repair, return to vendor, and scrap with approval |
| 11. Vendors | Existed | Purchase history added; a vendor with purchases cannot be deleted |
| 12. Reports | Stock report only | Stock, purchase, ageing and valuation reports with export |

## How the work flows now

1. **Buying:** Purchase Order or Direct Purchase → GRN → stock goes up. Creating the order or bill does not change stock. A Direct Purchase bill also goes to Accounts for approval and payment.
2. **Damaged on arrival:** only accepted units go into stock. Damaged units go to Damaged Stock.
3. **Adjustment:** request → approval → stock changes.
4. **Transfer:** request → approve → dispatch → receive. Damaged or missing units are recorded on receipt.
5. **Engineer:** request → issue → used or returned → warehouse checks the return → good units go back into stock.
6. **Scrap:** damaged → scrap request → approval → scrapped.

The person who makes a request cannot approve it. Only the Super Admin can do both.

## Problems found and fixed

| Problem | Now |
|---|---|
| Stock could be changed on the product form with no record | Stock changes only through a GRN, transfer, issue, adjustment or another recorded step |
| Serial status could be changed by hand, so it did not match the stock | Status changes only through stock movements |
| Scrapping an item needed no approval | It needs approval by a second person |
| Restoring a scrapped item did not use its real quantity and warehouse | It does |
| Deleting a vendor or warehouse checked only for linked products, not for other stock and purchase records | Those records block the delete too, with a clear message |
| A Direct Purchase was refused for staff without an Accounts branch | It uses the default branch |
| A double click could submit a form twice | Only the first click is sent |

## Test results

| Test | Result |
|---|---|
| Warehouse workflow tests | 12 of 12 pass |
| Warehouse pages opened in Chrome | All open, no server errors |
| Accounts pages opened in Chrome | All 12 checked pages open |
| Purchase Order and draft GRN, filled in and saved in Chrome | Pass |
| Transfer form in Chrome | Shows the correct available quantity (form not sent) |
| Project's other tests that were run | 32 pass, 22 fail |

The 22 failing tests are the cart, checkout and coupon tests. They failed in the same way before this work.

The workflow tests ran on a copy of the database. The Purchase Order and draft GRN made in Chrome were removed afterwards; only four Activity Log lines about them remain. No stock was changed.

## Needs your attention

**1. More serial numbers than stock.** Four products already had this before the work:

| Product ID | Active serials | Stock |
|---|---|---|
| 1 | 19 | 14 |
| 3 | 8 | 6 |
| 4 | 6 | 3 |
| 9 | 8 | 7 |

Count the real units. For each serial that is not there, open it under Serial Numbers and use "Not in the warehouse". This marks the unit as sold and does not change the stock quantity. If the stock figure is wrong, use a Stock Adjustment.

**2. Roles.** Only the Admin role received the new permissions. For other roles, open the Roles page and tick what they need under Warehouse Purchases, GRN, Stock, Engineer Stock, Damaged Stock and Reports. The old Vendor Invoices permission does not open the new Purchases or GRN pages.

**3. Old records.** Old GRNs have no warehouse, and 5 old vendor bills have no product lines. They were left as they are.

## Not done

| Point | Detail |
|---|---|
| Pages 9 to 44 of the PDF | Not in the md file |
| Engineer app | Parts used from the engineer's own stock are deducted only when recorded on a part request, or by the warehouse on the Engineer Stock page |
| Website orders | The shop sells against total stock. It does not subtract units reserved in the warehouse |
| Live site and mobile apps | Not tested |

## Changes to know about

- The old vendor invoice pages now open the new Purchases pages.
- The local database is already updated. The backup from just before the update is `D:\xampp\crackteck-backups\crackteck-db-before-warehouse-2026-12-26.sql`.
- Nothing has been committed to git.

## Before using it live

1. Back up the live database, then update the code.
2. Run `php artisan migrate --force`.
3. Run `php artisan db:seed --class=PermissionSeeder --force`.
4. Run `php artisan optimize:clear`.
5. Tick the new permissions for each role.

## Running the tests again

The tests need a copy of the updated database, for example `crackteck_wh_test`. They undo their own changes. In Git Bash:

`WAREHOUSE_TEST_DB=crackteck_wh_test php artisan test tests/Feature/WarehouseModuleTest.php`

Without `WAREHOUSE_TEST_DB` they are skipped.
