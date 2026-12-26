# Warehouse Module Report

**Date:** 26 Dec 2026
**Compared with:** Warehouse Module.pdf, all 44 pages (section by section in WAREHOUSE_PDF_CHECK.md)
**Tested on:** local site only. Not tested on the live site or in the real mobile apps.

## Result

The office panel and the server side of the whole PDF are built. The Delivery App and Engineer App still need new screens.

## How the work flows now

1. **Buying:** Purchase Order → vendor invoice (goes to Accounts) → GRN. Stock goes up only with the GRN. Every accepted unit gets an SRB number and a barcode label.
2. **Selling:** the Accounts invoice asks for the exact serial numbers and reserves them → Assign Delivery → scan every unit and dispatch (**stock goes down here**) → scan at the customer → customer OTP → delivered, warranty starts.
3. **Installation:** assign an engineer → scan the unit → it must be the unit on the invoice → installed.
4. **Customer return:** return form → quarantine → inspection → back to stock, damaged or scrap.
5. **Engineer:** request → approve → prepare the units → engineer gives the OTP → used or returned → warehouse checks the return.
6. **Transfer:** request (units are blocked) → approve → dispatch → scan on receipt.
7. **Scrap:** request → approval by a second person → scrapped for good.
8. **Adjustment:** request → approval → stock changes.

The person who makes a request cannot approve it. Only the Super Admin can do both.

## Problems found and fixed

| Problem | Now |
|---|---|
| Invoices marked serials as sold at once, and serials were optional | Serials are required, reserved first, and leave stock at dispatch |
| The website could sell a unit that was reserved for an invoice, and accepted orders for more than was in stock | The order is refused with a clear message |
| Scrapped units could be put back into stock | Not possible any more |
| A warranty repair gave the unit a new serial number | The number stays the same |
| Customer returns had no inspection | They stay in quarantine until inspected |
| Stock and serial status could be changed by hand | They change only through recorded steps |

## Test results

| Test | Result |
|---|---|
| Warehouse workflow tests | 25 of 25 pass |
| Warehouse and invoice pages opened in Chrome | 73 addresses checked. One failed when opened without an invoice; it now opens the delivery list |
| Serial selection on the invoice form in Chrome | Works (form not sent) |
| Project's other tests | 32 pass, 22 fail (cart, checkout and coupon) |

The 22 failing tests fail before they reach any shop code: an older database migration does not run on the test database. They failed in the same way before this work.

The workflow tests ran on copies of the database, so no real stock was changed.

**Not tested:** real SMS and push messages, barcode scanners, label printers, the mobile apps and the live site.

## Needs your attention

**1. More serial numbers than stock.** Four products already had this before the work:

| Product ID | Active serials | Stock |
|---|---|---|
| 1 | 19 | 14 |
| 3 | 8 | 6 |
| 4 | 6 | 3 |
| 9 | 8 | 7 |

Count the real units. For each serial that is not there, open it under Serial Numbers and use "Not in the warehouse". This does not change the stock quantity. If the stock figure is wrong, use a Stock Adjustment.

**2. Roles.** Only the Admin role received the new permissions. On the Roles page, tick what the other roles need, above all under Deliveries, Installations, Returns, Engineer Stock and Spare Parts Request ("Approve").

**3. Old records.** Old GRNs have no warehouse, and 5 old vendor bills have no product lines. They were left as they are.

## For the app developer

All addresses start with `/api/v1` and use the same login as the existing staff API. A refused request answers with status 422 and a `message` to show.

| App | Request | Send |
|---|---|---|
| Engineer | GET `/my-stock` | |
| Engineer | GET `/stock-handovers` | |
| Engineer | POST `/stock-handovers/{id}/confirm` | `otp` |
| Engineer | GET `/installations`, `/installations/{id}` | |
| Engineer | POST `/installations/{id}/scan` | `serial_number` |
| Engineer | POST `/installations/{id}/complete` | `remarks`, `photos[]` |
| Delivery | GET `/stock-deliveries`, `/stock-deliveries/{id}` | `status` (optional filter) |
| Delivery | POST `/stock-deliveries/{id}/scan` | `serial_number` (at dispatch, and again at the customer) |
| Delivery | POST `/stock-deliveries/{id}/dispatch` | |
| Delivery | POST `/stock-deliveries/{id}/send-otp` | |
| Delivery | POST `/stock-deliveries/{id}/complete` | `otp`, `payment_mode`, `payment_reference`, `received_by_name`, `photos[]` |

Two existing requests accept one more optional field: the spare part request takes `required_date`, and the OTP check of a website order takes `serials[]`.

Until the app screens exist, the office can do the scans, the OTP and the installation in the panel.

## Before using it live

1. Back up the live database, then update the code.
2. Run `php artisan migrate --force`.
3. Run `php artisan db:seed --class=PermissionSeeder --force`.
4. Run `php artisan optimize:clear`.
5. Tick the new permissions for each role.
6. Send one real delivery OTP and one engineer OTP to check the SMS.

The local database is already updated. The backup from just before is `D:\xampp\crackteck-backups\crackteck-db-just-before-warehouse-part2-migration-2026-12-26.sql`.

## Running the tests again

The tests need a copy of the updated database, for example `crackteck_wh_test`. They undo their own changes. In Git Bash:

`WAREHOUSE_TEST_DB=crackteck_wh_test php artisan test tests/Feature/WarehouseModuleTest.php tests/Feature/WarehouseSalesFlowTest.php`

Without `WAREHOUSE_TEST_DB` they are skipped.

**Careful with `LeadManagementApiFlowTest`:** this older test rewrites the PDF of the real quotation QT-2026-0001 with test data. After running it, download that quotation again from the panel; this creates the correct PDF.
