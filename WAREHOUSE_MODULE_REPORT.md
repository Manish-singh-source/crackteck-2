# Warehouse Module Report

**Date:** 28 Dec 2026
**Compared with:** Warehouse Module.pdf, all 44 pages (section by section in WAREHOUSE_PDF_CHECK.md)
**Tested on:** local site, and the Staff App code against a local server. Not tested on the live site or on a phone.

## Result

The office panel and server side are built, and the new Engineer and Delivery screens are now in the Staff App (`D:\Crackteck\final-crackteck`). The Customer App needed no change.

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

## Test results (28 Dec 2026)

| Test | Result |
|---|---|
| Warehouse workflow tests, on a copy of the local database | 25 of 25 pass |
| Staff App against a local server: handover OTP, delivery with cash on delivery, installation | Passes |
| Staff App code analysis | No errors (one old unused-import warning) |
| Staff App Android build (debug) | Builds |
| Panel screens compared with Warehouse_Module.md | Two gaps fixed: vendor Activate / Deactivate button, "Physical Stock" column |
| Staff App existing tests | 9 fail, the same 9 as without the new code |

**Not tested:** the new screens on a phone, the camera scanner, real SMS and push messages, label printers and the live site.

## Needs your attention

**1. More serial numbers than stock.** In the local database, product 1 has 20 active serials but 15 units in stock. Count the real units. For each serial that is not there, open it under Serial Numbers and use "Not in the warehouse". This does not change the stock quantity. Check the live database the same way.

**2. Roles.** Only the Admin role received the new permissions. On the Roles page, tick what the other roles need, above all under Deliveries, Installations, Returns, Engineer Stock and Spare Parts Request ("Approve").

**3. Old records.** Old GRNs have no warehouse, and 5 old vendor bills have no product lines. They were left as they are.

## What is new in the Staff App

| Who | Where | What it does |
|---|---|---|
| Engineer | Home → My stock & OTP | Stock held with serial numbers; confirm a handover with the OTP |
| Engineer | Home → Unit installation | Scan the unit, add photos, confirm the installation |
| Delivery | Home → Invoice deliveries | Scan and dispatch, scan again, customer OTP, cash on delivery, photos |
| Delivery and Engineer | OTP screen of a website order | Scan every picked unit before the OTP is accepted |

Serial numbers can be scanned with the camera or typed. The scanner needs one new package, `mobile_scanner`.

The app talks to the live server by default, so the server must be updated **before** the new app is released. To try it against a local server:

`flutter run --dart-define=API_BASE_URL=http://<PC-IP>:8000/api/v1`

Still not in the app:

- A part requested during diagnosis does not ask for a reason, required date or photos.
- A failed invoice delivery is recorded by the office in the panel.

## Before using it live

1. Back up the live database, then update the code.
2. Run `php artisan migrate --force`.
3. Run `php artisan db:seed --class=PermissionSeeder --force`.
4. Run `php artisan optimize:clear`.
5. Tick the new permissions for each role.
6. Send one real delivery OTP and one engineer OTP to check the SMS.
7. Release the new Staff App.

This computer's local database was updated on 28 Dec 2026. The backup from just before is `C:\xampp\crackteck-backups\crackteck-db-before-warehouse-2026-12-26.sql`.

## Running the tests again

The tests need a copy of the updated database, for example `crackteck_wh_test`, with at least two active warehouses that belong to a branch. They undo their own changes. In Git Bash:

`WAREHOUSE_TEST_DB=crackteck_wh_test php artisan test tests/Feature/WarehouseModuleTest.php tests/Feature/WarehouseSalesFlowTest.php`

Without `WAREHOUSE_TEST_DB` they are skipped.

**Careful with `LeadManagementApiFlowTest`:** this older test rewrites the PDF of the real quotation QT-2026-0001 with test data. After running it, download that quotation again from the panel; this creates the correct PDF.
