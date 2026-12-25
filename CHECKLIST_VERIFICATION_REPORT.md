# Web Panel Checklist Verification Report

**Date:** 22 Dec 2026
**Source:** `Functionalities Checklist - Linked.xlsx`, sheet **Web Panel**. Rows checked: 19, 20, 24, 52, 53, 79, 80, 81, 83, 85, 93, 108, 145–154 (except 155), 156, 157, 165, 166, 167, 181, 183, 188.
**Round 3 rows:** 2, 7, 13, 32, 33, 34, 38, 39, 51, 68, 69, 73, 74, 124, 131, 168, 170, 171, 176, 184, 185, 209, 212, 218, 230, 231. See the **Round 3** section at the end.
**Round 4 and 5 rows:** see the **Round 4** and **Round 5** sections at the end.
**Environment:** `php artisan serve` → http://127.0.0.1:8000, logged in as Super Admin. Tested in Chrome.

## Summary

| Result | Rows |
|---|---|
| ✅ Working when checked, no change needed | 19, 20, 24, 52, 145, 146, 147, 167, 181, 183 |
| 🔧 Was broken or incomplete, **fixed and tested** | 53, 79, 93, 108, 148, 149, 150, 151, 152, 153, 154, 156, 157, 165, 166, 188 |
| 🆕 Was missing, **built and tested** (round 2) | 80, 81, 85 |
| ⚠️ Exists, but checked by reading the code only (no test data) | 83 |

The sheet marks all 30 rows **Final Status = Made**. Nineteen of them were **not** working as described until these fixes. Round 2 built the missing in-house repair flow (rows 80, 81, 85) and tested it end to end in Chrome. It also re-checked the round 1 changes step by step.

---

## Row-by-row results

### User, Staff & Permissions

| Row | Feature | Result | What was checked |
|---|---|---|---|
| 19 | Create permissions | ✅ | Created permission `qa-test-permission` from *Create Permission*; it appears in the Permission list (303 permissions total). |
| 20 | Permissions for modules/actions | ✅ | *Edit Role* shows the module × action matrix (386 checkboxes). Checked enforcement: a staff user without a panel role is denied `AMCs List`, `Activity Logs List`, `Creditors Report List` and others; Super Admin is allowed. |
| 24 | Activity logs | ✅ | My test actions appeared with user, event, module, a field-by-field old/new diff, and IP. Filters work (search, user, event, module, date). |

### Service Request / Case Management

| Row | Feature | Result | Details |
|---|---|---|---|
| 52 | Customer service history linked | ✅ | Customer profile shows *Service History*, *AMC History*, *Order History* and *Call History*, each linking to its records. Verified on the test customer: 2 service cases and 2 AMCs, all linked. |
| 53 | Engineer history linked | 🔧 Fixed | **Before:** the staff profile only showed task *counts*; you could not see which cases an engineer worked on. **Now:** a new **Service History** tab on *Staff → View* lists every case the person worked on: onsite assignments (including transferred ones and group/supervisor roles), remote support jobs, pickups and returns. Each row has the date, a case link, customer, role, assignment status and case status. Tested: the engineer shows 3 cases. |

### Pickup & In-House Repair

| Row | Feature | Result | Details |
|---|---|---|---|
| 79 | In-house diagnosis | 🔧 Fixed | Tested end to end (round 2). **Bug:** whether the *Submit Diagnosis* form appeared was decided by querying **every product in the table** (`$product->where('status','picked')`) instead of the device itself, so one device's state could hide or show the form for another. Now it checks the device. The diagnosis no longer jumps straight to *Diagnosis Completed*: the device waits for the repair decision (row 80). |
| 80 | Repair quotation (estimate) | 🆕 Built | New **repair estimate** for each device in the workshop: part lines picked from stock (price filled in automatically, stock shown), labour lines, tax %, validity date and notes for the customer, with a live total. **Save draft** or **Save & send to customer**. Revised estimates are kept as history, and each has a printable version (*Print / PDF*). Number format `RE-YYYYMMDD-NNNN`. *(The sales quotation module at `/crm/quotation` is unchanged.)* |
| 81 | Customer quotation approval | 🆕 Built | The customer approves or rejects the estimate **in the app** through new API endpoints (below). A rejection needs a reason. For approvals by phone or in person, staff use **Record customer decision** on the case page, with a required note of who confirmed. Approval starts the repair. After a rejection, staff can send a revised estimate or release the device without repair. Staff are notified of the decision and the customer is notified when an estimate is sent. |
| 83 | Spare parts used | ⚠️ Code exists | The case page has **Record used** (quantity used per requested part). This needed migration `add_used_quantity_to_service_request_product_request_parts_table`, which was **pending** in the local database. I ran it. Not tested end to end (no part requests in the database). |
| 85 | Repair completed | 🆕 Built | **Mark repair completed** on an approved estimate records the work performed. It **checks and deducts the estimate's parts from stock**: it is blocked, with a message, if any part is short, and nothing is deducted until all parts are available. It fills the case invoice (parts, labour, tax; a paid invoice is never changed) and moves the device to the existing **Assign Return** step. **Release without repair** covers "no fault found" and "customer declined". |

#### New in-house repair flow (rows 79–85)

```
Pickup received ─► Diagnosis ─► Estimate (draft) ─► Sent to customer ─┬─► Approved (app or staff) ─► Repairing ─► Repair completed ─┐
                                    ▲                                  └─► Rejected ─► revised estimate                          ├─► Assign Return (existing)
                                    └──────────────────────────────────────────────── or Release without repair ────────────────┘
```

Device status: `picked` → diagnosis → **`on_hold`** (awaiting estimate/approval) → approved → **`in_progress`** → repair completed / released → `diagnosis_completed` → `completed` once every device of the case is done (existing rule), which opens *Assign Return*.

**Customer app API** (inside the existing `jwt.verify` group, same parameters as the other customer APIs: `role_id=4`, `user_id`):

| Method | Endpoint | Notes |
|---|---|---|
| GET | `/api/v1/repair-estimates` | The customer's estimates (drafts are never shown), with `awaiting_approval` count. Optional `status`, `service_request_id`. |
| GET | `/api/v1/repair-estimates/{id}` | One estimate: device, lines, totals, validity, `can_respond`. |
| POST | `/api/v1/repair-estimates/{id}/approve` | Optional `message`. Refused if the estimate isn't awaiting approval or has expired. |
| POST | `/api/v1/repair-estimates/{id}/reject` | `reason` required. |

**Tested step by step (round 2)**, admin steps in Chrome, customer steps through the real API with the customer's token:

| # | Step | Result |
|---|---|---|
| 1 | Case `SR-QA-REPAIR-01` (laptop). Onsite engineer flagged it for pickup. Admin **Assign Pickup** → pickup request raised | ✅ |
| 2 | Admin approves the pickup → customer approves via `customer-approve-reject-pickup` API → admin assigns Engineer Tech | ✅ |
| 3 | Engineer app: accept → send OTP → verify OTP → *picked*; admin **Confirm Received** | ✅ |
| 4 | Admin **Submit Diagnosis** → device *On Hold*, panel shows "Diagnosed – estimate needed" | ✅ |
| 5 | Estimate: 2 × part @ ₹950 (price auto-filled) + labour ₹500, 18 % → **₹2,832**, *Save & send* → `RE-20261222-0001` | ✅ |
| 6 | API list/show OK. Token of customer 4 with `user_id=3` → *Unauthorized*. No token → refused. Reject without reason → 422 | ✅ |
| 7 | Customer **rejects** in app ("Labour too high") → shown on the case; approving it afterwards is refused | ✅ |
| 8 | Revised estimate (labour ₹300 → **₹2,596**) saved as **draft**, then **Send** | ✅ |
| 9 | Staff **Record customer decision → Approved** ("approved on phone call") → device *In Progress* | ✅ |
| 10 | **Complete repair** → part stock 10 → **8**, invoice `SRQ/2026/12/000006` = ₹1,900 + ₹300 + ₹396 tax = **₹2,596** (unpaid), device *Completed* | ✅ |
| 11 | **Assign Return** to Engineer Tech | ✅ |
| 12 | Case `SR-QA-REPAIR-02` with 2 devices: printer → **Release without repair** ("no fault found") | ✅ |
| 13 | Router estimate with 7 × part (6 in stock) → customer **approves in app** → **Complete repair blocked**: "Not enough stock … 6 available, 7 needed"; nothing deducted | ✅ |
| 14 | After restocking: complete → stock 10 → 3, invoice ₹215,232 = (₹182,000 + ₹400) × 1.18; both devices show *Assign Return* | ✅ |
| 15 | Print view renders; a logged-out request is redirected to login. New actions need *Service Requests* Create / Edit / Approve permissions | ✅ |

### Spare Parts / Inventory

| Row | Feature | Result | Details |
|---|---|---|---|
| 93 | Stock availability check | 🔧 Fixed | **Before:** spare-part requests could be approved with no stock check, and the request page did not show available stock. **Now:** the request page (CRM and Warehouse) shows **Stock Available**, with a red warning when stock is short. Admin and warehouse approval are **blocked** when stock < requested quantity; parts the engineer already holds (`stock_in_hand`) are not checked. Tested: request for 20 routers with 6 in stock → blocked with message "Not enough stock … 6 available, 20 requested". 2 units → approved. |
| 108 | Serial number tracking | 🔧 Fixed | Serial search worked. **Bug:** the box says "SKU or Serial Number", but SKU search was commented out, so SKUs returned nothing. **Now** both work. Tested: `DEL-INSP15` (SKU) and `PRO-DEL-INSP15-JHTV` (serial) both find the product; an unknown value shows "No product found". |

### AMC Management

The page linked for rows 151–154 (`/crm/amc-services`) **crashed with a 500 error**. Its controller dated from the original project setup and used models that no longer exist (`AmcService`, `AmcBranch`, `AmcServiceVisit` …). The AMC detail page also had no contract dates, no onsite visit assignment and no maintenance report.

| Row | Feature | Result | Details |
|---|---|---|---|
| 145 | Create AMC plan | ✅ | Form loads; 5 plans exist (onsite and remote). |
| 146 | Create AMC contract | ✅ | Created 2 test AMCs from *AMCs → Create AMC*. |
| 147 | AMC customer linking | ✅ | The AMC is linked to the customer and appears in the customer's AMC History. |
| 148 | Devices linked to AMC | 🔧 Fixed | Devices were linked, but **Brand showed the ID ("1")** instead of the name. New AMCs now store the brand name; older records are shown by name too. |
| 149 | AMC contract dates | 🔧 Fixed | **Before:** no start or end date anywhere. **Now:** an *AMC Contract Details* card shows plan, type, duration, **Contract Start**, **Contract End**, visits completed (x of y) and payment. The AMC list has a *Plan / Contract Period* column. |
| 150 | AMC renewal date | 🔧 Fixed | **Now:** **Renewal Date** plus a badge (*N days to renewal* / *Renewal due* within 30 days / *Expired*) on the AMC page and list. The list has filters **Renewal due (30 days)** and **Expired**. |
| 151 | Quarterly service schedule | 🔧 Fixed | `/crm/amc-services` is rebuilt as the **AMC Visit Schedule** board (new sidebar item **AMC Visits**). It shows every visit of every AMC with date, plan, visit x of y, engineer, status and report. There are summary tiles (This Quarter / Scheduled / In Progress / Completed / Overdue) and filters (search, status, engineer, date range). **Schedule bug fixed:** visits started one interval *after* the start date, so the last visit of a 12-month/4-visit plan fell **after** the contract ended. The first visit is now on the start date (tested: 28 Dec, 28 Mar, 28 Jun, 28 Sep, all inside the contract). |
| 152 | Quarterly visit assignment | 🔧 Fixed | **Before:** the AMC page's onsite assignment form was missing (only its JavaScript was left), and the back-end never linked the engineer's case to the visit, so the engineer never showed on the visit. **Now:** each visit has **Assign Engineer / Re-assign**. It creates the visit's service case with all covered devices, links it to the visit, and assigns the engineer, so the visit appears in the engineer app's job list. Tested: visit 1 → Engineer Tech, linked correctly in the database. |
| 153 | Quarterly visit completion | 🔧 Fixed | **Now:** **Complete** on each visit records completion date, maintenance report and remarks, and closes the visit's case (so it leaves the engineer's open list). The engineer-app path also works now, because the visit is linked to its case. Tested. |
| 154 | Maintenance report | 🔧 Fixed | The report is captured when a visit is completed. It is shown on the AMC page and on the Visit Schedule board, with a link to the engineer's full case report. |
| 156 | AMC breakdown request | 🔧 Fixed | **Before:** only the customer could raise a ticket (website or app); staff could only change its status, and only if tickets already existed. **Now:** **Raise Breakdown Request** on the AMC page (covered device, subject, description, priority); the section always shows. Tested: `AMC-TICKET-00001` created, shown in *Support Tickets*, status changed to In Progress. |
| 157 | AMC service history | 🔧 Fixed | The visit history was **hidden** whenever the AMC was not *active*, so expired AMCs lost their history. It is now always shown, with engineer, onsite/remote, rescheduled-from date, completion date and report. **Re-Schedule** previously only worked after an engineer was assigned; now it works for any open visit, and it also updates the visit's case date. |

### Remote Support

| Row | Feature | Result | Details |
|---|---|---|---|
| 165 | Create remote support case | 🔧 Fixed | Assigning a remote engineer creates the remote support job. **Bug for AMCs:** only the **last** covered device was copied to the case (a loop overwrote itself), and it crashed when no visit was left. **Now** all devices are copied, the next visit without a case is used, and the work runs in a database transaction. Tested: an AMC with 2 devices → case with both devices plus a remote job linked to visit 1. |
| 166 | Assign remote support engineer | 🔧 Fixed | Added validation: an engineer is required, with clear messages for "request not pending" and "every visit already assigned". |
| 167 | Troubleshooting record | ✅ | *Assigned Jobs → View → product* shows the full record: connection method and tool, diagnosis types and notes, fix description, before/after screenshots, logs, time spent, result and client feedback. |

### Customer Care / Finance

| Row | Feature | Result | Details |
|---|---|---|---|
| 181 | Feedback / rating | ✅ | Recorded a 4★ rating linked to service request `6ad311189600a`; average, sentiment and rating breakdown updated; review workflow present. |
| 183 | Purchase entry | ✅ | Created vendor bill `QA-INV-001` (₹1,500, paid ₹500) under *Accounts → Payments to Vendors*; pending (₹1,000) worked out automatically. |
| 188 | Creditors | 🔧 Fixed | **Before:** the page was **static HTML with made-up vendors** ("GreenTech Ltd.", "Nova Media") and `#` buttons; the controller loaded no data. **Now** it is built from real vendor bills (unpaid, not rejected or cancelled): totals for Payable, Overdue, Unpaid Bills and Creditors; **aging buckets** (not due / 1–30 / 31–60 / 61–90 / 90+ days); a **vendor-wise outstanding** table; and the bill list with View and Edit (record payment). Filters: vendor, age, bill date. Tested: ₹1,900 payable = ₹300 + ₹600 + ₹1,000; ₹900 overdue. |

---

## Round 2: re-check of the round 1 changes

Re-checked in Chrome: **all still working.**

| Flow | Checked |
|---|---|
| AMC Visit Schedule | Board, tiles, reschedule note "was 23 Jun 2027", maintenance report, **Status = Completed** filter |
| AMC list | Contract period, renewal date with days left, **Renewal** and **Expired** filters (Expired correctly empty) |
| Creditors | ₹1,900 payable / ₹900 overdue, aging buckets, vendor-wise table |
| Staff → Service History | Engineer Tech now lists 9 cases, including the new pickup, return and onsite jobs |
| Track Product | SKU search (`NET-AX12`) with serial list and the corrected stock badge |
| Smoke test | Every changed page (case pages 1, 4, 5, 6, 7; estimate print; AMC, creditors, staff, track pages) returns 200 as Super Admin |

## Other bugs found and fixed along the way

1. **`amc_schedule_meetings.rescheduled_at` default was frozen.** The original migration used `->default(now())`, which stores the date the migration ran, so every new visit looked "rescheduled on 16 Oct 2026". New migration `2026_12_22_120000_make_rescheduled_at_nullable_on_amc_schedule_meetings` makes the column nullable and clears the frozen values.
2. **AMC visit reschedule** saved the visit twice and never updated the linked case's date. Fixed.
3. **Staff profile crashed (500)** for staff without work-skill details (e.g. *Manish Singh*). Fixed with null-safe reads.
4. **"Service Type" on AMC visits** showed *Remote* for every unassigned onsite visit. It now follows the actual assignment, or the AMC type.
5. *(round 2)* **Case page listed every accepted return in the system** (`ServiceRequestProductReturn::where('status','accepted')` had no case filter). It is now limited to the case.
6. *(round 2)* **Track Product showed "Out of Stock" for low-stock items** (anything not `in_stock`). It now shows *In Stock (n)* / *Low Stock (n)* / *Out of Stock* / *Scrap*, based on the quantity.
7. *(round 2)* PHP 8.5 deprecation in `CaseHistory` (null used as an array key) when a history entry has no staff member.
8. **Three migrations from the last merge were pending** locally (`used_quantity`, `work_performed`, `call_logs`). The merged code needs them. I ran them on the local database, and they must be run on every other environment: `php artisan migrate`.

## Known gaps not fixed in this round

- **Customer app screens** for repair estimates must be added in the mobile app (list, view, approve, reject). The API is ready and documented above. Until then, staff record the decision with *Record customer decision*.
- **Serial numbers are not marked used** when a repair deducts a serial-tracked part. Quantity goes down, but the serials stay *Active*.
- **Stock is not deducted** when a spare part is dispatched to an engineer for an onsite job; only sales, scrap and (now) in-house repairs reduce `stock_quantity`.
- With several devices in one case, a released or repaired device waits for the others before *Assign Return* opens (existing "all devices completed" rule).
- **Delivery staff #2** has status *pending*, so it does not appear in pickup/return lists (data, not a bug). I used Engineer Tech for pickup and return.
- **Security, pre-existing:** the engineer API `pickup-request/{id}/send-otp` returns the customer's OTP in its response, so the OTP doesn't prove the customer handed over the device. It should be sent only by SMS to the customer.
- The app's global notification middleware also sends generic "X updated Repair Estimate Controller …" notifications next to the specific ones. This is existing behaviour for every action.
- The Submit Diagnosis / Assign Return blocks in `view-amc-service-request` and `active-amcs/view` never render: their controllers don't pass `$pickups`. AMC visit cases open in the quick-service case page, where the full flow works.
- **Product type on AMC devices:** the create form posts *product category* IDs (1 = Laptop), but the AMC page reads them as *device diagnosis* IDs (1 = "computers"). Labels can mismatch; the two lists need to be unified.
- **Ticket status buttons** on the AMC page use a browser `confirm()` popup. They work, but they are inconsistent with the other modals.
- Legacy views `crm/engineers/view` and `crm/sales-person/view` still link to `amc-services.view` with old field names. That route now redirects to the AMC page, so they no longer error, but the pages themselves are legacy.
- No automated tests were added; everything above was tested manually in the browser and checked in the database.

## Files changed

- Controllers: `AmcServicesController` (rewritten), `AmcController`, `CreditorsReportController` (rewritten), `ServiceRequestController`, `SparePartController`, `StaffController`, `TrackProductController`
- Models: `Amc` (contract start/end, renewal state, tickets relation), `AmcScheduleMeeting` (`amc` relation)
- Views: `crm/amc-services/index` (rewritten), `crm/active-amcs/index`, `crm/active-amcs/view`, `crm/accounts/creditors-report/index` (rewritten), `crm/access-control/staff/view`, `crm/spare-parts-requests/view`, `warehouse/spare-parts-requests/view`, `crm/layouts/sidebar` (new **AMC Visits** link), new `crm/partials/flash`
- Removed dead views: `crm/amc-services/view`, `crm/amc-services/edit` (they used models that don't exist)
- Routes: dead `amc-services.*` routes replaced with `amc-services.assign-visit-engineer`, `amc-services.complete-visit` and `amcs-request.store-breakdown`
- Migration: `2026_12_22_120000_make_rescheduled_at_nullable_on_amc_schedule_meetings`
- **Round 2 (in-house repair):**
  - new migration `2026_12_22_130000_create_repair_estimates_table`
  - new model `RepairEstimate`
  - new `App\Services\RepairEstimateService` (all workflow rules)
  - new `RepairEstimateController` (web) and `Api\RepairEstimateApiController` (customer app)
  - new views `crm/service-request/partials/repair-estimate`, `crm/service-request/repair-estimate-print`
  - routes `service-request.repair-estimate-store|send|approval|cancel|complete|print`, `service-request.repair-release`, plus 4 API routes
  - `ServiceRequestController` (`submitDiagnosis`, `viewQuickServiceRequest`)
  - `view-quick-service-request` (panel, diagnosis fix, wording)
  - `ServiceRequest` / `ServiceRequestProduct` (`repairEstimates` relation)
  - `warehouse/track-product/index`, `Services/CaseHistory`

## Test data created during verification (local database)

| What | Value |
|---|---|
| Test customer | QA AmcCustomer, `amc.qa1@example.test`, portal password `QaTest@2026` |
| AMC #1 (onsite, Standard) | `SR-6b2a211cbe153`: visit 1 assigned to Engineer Tech and completed with a report; visit 2 rescheduled to 01 Jul 2027; ticket `AMC-TICKET-00001` |
| AMC #2 (remote, Standard) | `SR-6b2a255dcdabf`: 2 devices; remote engineer assigned to visit 1 |
| Permission | `qa-test-permission` |
| Vendor bill | `QA-INV-001` / PO `QA-PO-001` (₹1,500, paid ₹500) |
| Feedback | 4★ for service request `6ad311189600a` |
| Repair case 1 | `SR-QA-REPAIR-01` (laptop): estimates `RE-20261222-0001` (rejected), `-0002` (approved, repaired), return assigned, invoice ₹2,596 |
| Repair case 2 | `SR-QA-REPAIR-02` (router repaired with `RE-20261222-0003`, printer released without repair); invoice ₹215,232 |
| Stock changes | Hikvision dome camera 10 → 8, Netgear AX12 6 → 10 (manual restock for the test) → 3 |

A temporary spare-part request used for the stock test was deleted afterwards. Delete the records above if you don't want them in the local database.

---

## Round 3: rows 2, 7, 13, 32–34, 38, 39, 51, 68, 69, 73, 74, 124, 131, 168, 170, 171, 176, 184, 185, 209, 212, 218, 230, 231

Every row was run in Chrome as Super Admin. Customer App and Engineer App steps were run against the real API with a customer token and an engineer token. Each result was then checked in the database.

### Summary

| Result | Rows |
|---|---|
| ✅ Working when checked, no change needed | 33, 38, 51 (now also shows repair estimates), 68, 124, 131, 171, 176, 230, 231 |
| 🔧 Was broken or incomplete, **fixed and tested** | 2, 13, 7, 32, 34, 39, 69, 73, 74, 168, 170, 184, 185, 209, 212, 218 |

### Row-by-row

| Row | Item | Result | What was tested / fixed |
|---|---|---|---|
| 2, 13 | Dashboard data matches records | 🔧 Fixed | All counts match the DB (customers, staff, AMCs, cases, pickups, case status). The period label showed **"30.999999999988425 days"** because Carbon 3 returns float day counts. Fixed on the CRM, Warehouse and E-commerce dashboards, and in the warranty-expiry alert command. |
| 7, 124 | Stock / low-stock alerts | 🔧 Fixed | The list and tile both show 6, matching the DB. But nobody was told when stock **dropped** below the minimum. New: when a product's stock crosses the low-stock threshold (10) or hits 0, every active staff member gets a bell + push alert that links to the low-stock list. Restocking stays silent. |
| 32 | Customer order history | 🔧 Fixed | The customer had no orders. Creating one from the admin panel showed several bugs: customer search by full name failed; the order saved the **e-commerce listing id**, so it showed the wrong product (Dell laptop instead of the Samsung SSD); stock was **never deducted** (the relation was broken and the inventory log table was missing); order numbers came from `count()+1`; the bulk delete button was missing and validated against the wrong table. All fixed. The order now shows correctly under the customer's Order History (1), and SSD stock went 40 → 38 with a log row. The Customer App order API got the same stock check, deduction and log. |
| 33 | Customer service history | ✅ | Service History (4) lists the customer's cases. |
| 34 | Customer AMC history | 🔧 Fixed | The AMC period on the customer page differed from the AMC page. It now uses the same contract start/end. |
| 38 | Create service request manually | ✅ | `/crm/create-request` → SRV-2026-0001 created for the existing customer. A stray `readonly` key in the gender options (it rendered an option "1") was removed. |
| 39 | Service request from Customer App | 🔧 Fixed | The app request reaches the CRM Quick Services list. The staff notification read "QA AmcCustomer updated All Services Controller Submit Quick Service Request." Staff now get **"New service request (Customer App): QA AmcCustomer raised Quick Service request #… for …"**, linked to the case, plus a push. The duplicate generic notice is suppressed. Generic bell texts now read naturally too, e.g. "recorded Part Usage on Service Request" and "started Diagnose on Assigned Jobs". |
| 51 | Complete case history | ✅ (+) | Case SR-QA-REPAIR-01 shows the full timeline (16 events). Repair estimate events (created / sent / approved / rejected / parts taken / repair completed) are now included as well. |
| 68 | Work performed recorded | ✅ | Recorded work shows on the case and in the history. |
| 69 | Parts used recorded | 🔧 Tested | No part request existed, so a delivered request (2 × SSD) was seeded. "Record used" worked twice (1 + 1): the status became **used** (2/2), the form disappeared, and "Part used" appears in the history. |
| 73 | Customer pickup approval | 🔧 Tested end to end | SR 9: remote engineer → escalated → field engineer assigned → engineer diagnosis "picking" (API) → **admin approved** on Pickup Requests → **customer approved** (app API) → pickup person assigned. |
| 74 | Pickup OTP verification | 🔧 Tested end to end | Engineer accepted → send OTP → a **wrong OTP was rejected** → the correct OTP moved the pickup to *picked* and cleared the OTP → **Mark received** in the CRM. The OTP is returned in the API response only in the `local` environment (the SMS sender is not configured here). |
| 131 | Stock reports | ✅ | Products 10, units 165 and value ₹43,85,646.80 all match the DB. The Low filter returns exactly the 6 low-stock items. The export downloads a real .xlsx. |
| 168 | Remote support notes | 🔧 Fixed | Follow-up note added and shown as "Latest Note" in Assigned Jobs. Fixed alongside it: the remote **Diagnosis Type** list was always **empty** for cases created from the CRM form, because it read free-text types such as "Desktop" as checklist ids. It now matches text to the right device checklist (with a general fallback). The page marked it required but the server didn't enforce it; it does now. |
| 170 | Resolution status | 🔧 Fixed | The remote job could **never reach "Complete Job"** unless a *before screenshot* was uploaded, even though screenshots are optional. The step now completes on the required fix description. Tested: Start → Diagnosis → Action → Complete (Resolved). Job, product and case all updated, and each step now shows its own message. |
| 171 | Pending issue tracking | ✅ | Pending Issues went 2 → 1 and Resolved 1 → 2 after the job above. The Escalated flow was also run (SR 9). |
| 176 | Customer call logs | ✅ | Logged an outgoing follow-up call linked to a case. The case dropdown filters to the chosen customer, and "Follow-ups due today or overdue" went to 1. |
| 184 | Revenue tracking | 🔧 Tested | Transactions and Revenue both reflect recorded payments: Orders ₹21,216.40 + Quotation Invoices ₹1,00,000 = **₹1,21,216.40**, broken down by mode and month. |
| 185 | Customer payment entry | 🔧 Fixed | The checklist link `/crm/create-client-receipts` opened a **static mock-up** (sample rows such as "Sarah Wilson", and a form that saved nothing). The old URLs now open the real **Record Customer Payment** page. Recorded the full UPI payment for the order: the order became paid and the stale "Pending" COD row is retired. **Sales invoices** can now be paid here too; before this, quotation invoices could never be marked paid. |
| 209 | Lead status tracking | 🔧 Improved | Created LEAD001 for an existing customer, then New → Contacted → Qualified from the list. The tabs filter correctly. The lead page now shows a **Status History** (who changed it and when). The list's Company Name always showed N/A (wrong relation); fixed. |
| 212 | Quotation management | 🔧 Fixed | Created QT-2026-0001 (5 × laptop, totals correct), sent it, accepted it, and generated and sent the invoice. Fixed: (1) quotations were numbered **SRV-YYYY-NNNN, the same format as service requests**, and now use **QT-YYYY-NNNN**; (2) staff couldn't record a customer's offline acceptance, so an **"Accepted by Customer"** status was added (lead → Won); (3) accepting a **product** quotation **created a bogus active AMC** worth the quote total, which now happens only for AMC deals; (4) the invoice for a product quotation computed **₹0 subtotal (grand total = tax only)** and now uses the quotation's subtotal and discount; (5) hidden mock tabs with sample rows were removed from the list page. |
| 218, 230 | Sales report | 🔧 Fixed via 185/212 | Leads 1, won 1, quotes 1, conversion 100%, invoice value ₹2,95,000. **Revenue received ₹1,00,000** after the part payment; it could only ever be ₹0 before. |
| 231 | Lead conversion report | ✅ | Funnel, conversion rate and salesperson conversion match the data (1 lead, won, 100%). |

### Bugs found and fixed in round 3

1. Dashboards and the warranty alert command: float day counts from Carbon 3 shown as "30.999… days".
2. No alert when stock fell below the minimum. Added `StockAlertService` and a Product `updated` hook.
3. Admin order creation: full-name customer search; wrong product id saved; no stock check or deduction; missing inventory log table and model; unreliable order numbers; missing bulk-delete button and wrong validation table. Same stock fixes in the Customer App order API and website checkout.
4. Hard-coded `/demo/…` URLs in 8 views' JavaScript (broke under `localhost/crackteck-2/public`).
5. AMC period mismatch between the customer page and the AMC page.
6. Generic and confusing notification texts. Added a specific Customer App service-request notification and suppression of the duplicate generic one.
7. Remote support: empty diagnosis checklist for CRM-created cases; job stuck before "Complete Job" without a screenshot; misleading step messages; required fields not enforced.
8. Payment entry: mock page on the checklist URL; stale pending COD row after full payment; sales invoices couldn't be paid.
9. Leads: no status history; wrong company relation.
10. Quotations: number collided with the service-request format; no offline "accepted" status; bogus AMC on product deals; ₹0-subtotal invoices; hidden mock rows.

### Noted, not changed (round 3)

- Admin create-order form: "Coupon Code" is a number field that is subtracted as an amount; tax is the sum of per-unit tax (not × qty); product search shows no "no results" message.
- The Customer App order API marks payment *Completed* immediately.
- `AssignedJobController` still has unused legacy methods (`edit`, `update`, `delete`, `startJob`, …) that reference models that don't exist. Nothing links to them; the live workflow uses `startDiagnose` only. They should be removed in a clean-up.
- For a quotation **with** an AMC plan, the AMC detail total already includes the products; the invoice keeps the old behaviour (AMC total as subtotal). It was not tested in this round.
- The SMS (Fast2SMS) sender is not configured locally, so OTPs are only visible in local API responses.
- Product "Apple MacBook Air M2" has brand **Epson** in the data (data entry, not code).

### Files changed in round 3

- **Dashboards / alerts:** `CrmDashboardController`, `WarehouseDashboardController`, `EcDashboardController`, `Console/Commands/WarrantyExpiryAlertCommand`, `Models/Product`, new `Services/StockAlertService`
- **Orders / stock:** `OrderController`, `CheckoutController`, `Api/OrderController`, `Models/OrderItem`, new `Models/InventoryUpdateLog`, new migration `2026_12_22_140000_create_inventory_update_logs_table`, `e-commerce/order/index.blade.php`
- **URL fixes:** `crm/follow-up/create`, `crm/meets/create`, `e-commerce/categories/view`, `e-commerce/order/{edit,index,view}`, `e-commerce/order-feedback/{edit,index}`
- **Customers / requests:** `Models/Amc`, `crm/service-request/create-quick.blade.php`, `Api/AllServicesController`, `Middleware/RecordCrmNotification`, `Services/CrmNotificationService`, `Api/RepairEstimateApiController`, `Services/CaseHistory`
- **Remote support:** `AssignedJobController`, `Models/ServiceRequestProduct`, `crm/assigned-jobs/diagnose.blade.php`
- **Payments:** `ClientReceiptController`, `Services/CustomerPaymentService`, `CustomerPaymentController`, `crm/accounts/payment-entry.blade.php`
- **Leads / quotations:** `LeadController`, `Models/Lead`, `crm/leads/view.blade.php`, `QuotationController`, `Api/QuotationController`, `Services/QuotationWorkflowService`, `crm/quotation/{index,view,generate_invoice}.blade.php`

### Test data created in round 3 (local database)

| Record | Details |
|---|---|
| Order | ORD-20261222-0001 (customer 4, 2 × Samsung SSD, ₹21,216.40, paid by UPI, ref UPI-QA-778812). SSD stock now 38. The earlier broken order #3 was deleted with bulk delete. |
| Service requests | SR 8 SRV-2026-0001 (manual); SR 9 6b2a31400c931 (app: escalated, pickup received); SR 10 6b2a3196af772 (app: resolved remotely) |
| Part request | #2 on SR-QA-REPAIR-02: 2 × SSD, used 2/2 |
| Pickup | #14 for SR 9 (received at service centre) |
| Call log | Outgoing follow-up call for QA AmcCustomer / SR 9 |
| Lead / quotation / invoice | LEAD001 (Won); QT-2026-0001 (accepted, ₹2,95,000); invoice INV-1797928299 (sent, ₹1,00,000 paid by bank transfer, ref UTR-QA-50021) |

After all changes: every changed PHP file passes `php -l`, `php artisan view:cache` compiles, and 38 touched pages load with HTTP 200 and no error output.

---

## Round 4: partly-made rows 3, 5, 6, 12, 22, 36, 37, 48, 50, 67, 77, 84, 86, 87, 92, 94, 96–100, 102, 103, 113, 117, 125, 126, 129, 132–134, 138–140, 144, 158–160, 162, 164, 169, 174, 175, 177–180, 182, 186, 187, 189, 192, 194, 195, 200, 201, 204, 205, 214, 216, 219–225, 236, 237, 240

Each row was checked in Chrome as superadmin. App-side steps were checked through the engineer and customer APIs. Where a function was missing or only half there, it was built and then tested end to end.

### Summary

- **Already worked (checked, no change):** 3, 6, 12, 22, 36, 48, 94, 129, 174, 175, 179, 180, 214, 216
- **Fixed:** 5, 37, 50, 67, 126, 169, 195
- **Built (missing or partial before):** 77, 84, 86, 87, 92, 96–100, 102, 103, 113, 117, 125, 132–134, 138–140, 144, 158–160, 162, 164, 177, 178, 182, 186, 187, 189, 192, 194, 200, 201, 204, 205, 219–225, 236, 237, 240

### Row-by-row

| Row(s) | Function | Result | What was done / tested |
|---|---|---|---|
| 3, 6, 12 | Staff / role pages | PASS | The role filter on the Staff list lists the real roles. The old Engineers, Sales Person and Delivery Man menus open the Staff list filtered to that role. |
| 5 | Overdue service alert | FIXED | The alert link now opens the case itself. |
| 22 | Attendance | PASS | Single and bulk marking, monthly report (P/HD), and the app attendance API (it does not overwrite web entries; another user_id is refused). |
| 36, 174, 175, 179, 180 | Complaints | PASS | CMP-202612-0001 was registered, assigned, worked and resolved. |
| 178 | Complaint escalation | BUILT | Manual escalation (L1–L3) and automatic escalation when the resolution time for the priority passes (`complaints:escalate`, every 30 min). Escalation raises the priority one step, notifies the escalation target, and appears in the timeline and the "Escalated only" filter. |
| 37, 169 | Feedback | FIXED | AMC feedback from the app is accepted for active or completed AMCs and recorded as source *app*. Low ratings on the web offer "raise complaint". |
| 177, 182 | Customer 360 / interaction history | BUILT | A single timeline on the customer page (CRM and e-commerce) covers calls, complaints, feedback, services, leads, follow-ups, quotations and notifications. It has type filters and "Log a call" / "Register complaint" buttons. |
| 48 | Pickup board | PASS | |
| 50 | Case closure | PASS | Self-approval is blocked, a second person approves, and the case can be reopened. |
| 67 | Job sheet | FIXED | Device type and brand show names instead of IDs. |
| 77, 84, 86, 87 | In-house repair | BUILT | A 5-step tracker covers diagnosis → estimate → repair → QC → return. Added: a repair engineer can be assigned; a QC checklist with pass or fail (fail sends the job back to repair and notifies the engineer); parts are deducted only once; the invoice is created when QC passes. Previous repairs of the same device (MAC, serial or model) show on the case and the job sheet. |
| 92, 96–100, 102 | Spare-part request flow | BUILT | Quote to customer (price + GST), then customer decision (recorded by staff), then payment confirmation (cannot be less than the quote), then warehouse issue with serial check (same product, in stock; marked *sold*; stock deducted), then pick and assign, then OTP hand-over and usage. "Picked" is blocked until the part is issued. |
| 94 | Low-stock alert | PASS | Built in round 3. |
| 113, 117 | Goods receipt / rack | BUILT | A "Receive stock" (GRN) form on the vendor bill adds stock, creates serials, puts the stock in a rack (capacity checked) and logs it. The rack shows on the product and in the rack list. |
| 126 | Scrap | FIXED | Scrapping failed: the foreign key pointed to `users` instead of `staff`. It now works and records the serial and product name. |
| 125, 237, 103, 236, 222–225, 240 | Operations reports | BUILT | New *Operations Reports* page with tabs: completed, pending, delayed (SLA), engineer and employee performance, spare-part usage, stock ageing, damaged stock. It has a date range and CSV export. |
| 129 | Stock deduction | PASS | Repairs and part issues deduct stock once. |
| 132, 133, 134, 144 | Delivery assignment, staff, tracking, status update | BUILT | See below. |
| 138, 139, 140, 194 | COD collection, tracking, settlement | BUILT | See below. |
| 158, 159, 160 | AMC add device, upgrade, renewal | BUILT | See below. |
| 162, 164, 186, 187, 189, 192, 200, 201, 204, 205 | Finance | BUILT | New *Financial Reports* page: P&L, debtors with ageing, AMC billing, stock value (daily `stock:snapshot`) and company expenses (add/delete). CSV export on every tab. |
| 195 | Engineer payouts | FIXED | The flow already existed (request → approve/reject → paid with UTR). Fixed `processed_by`, which was always empty because it read the wrong login guard. Added totals (awaiting approval, approved but unpaid, paid this month, paid to date), a per-staff summary with history, "by whom / when", and a notification to the staff member at each step. |
| 214 | Quotation tracking | PASS | Status, sent/accepted times, invoice and payment status, customer messages. |
| 216 | Sales closure | PASS | Lead *won*, then quotation accepted, then invoice. |
| 219 | Salesperson performance | BUILT (extended) | The sales report table now also shows win rate, closed value (before tax) and commission, with a link to the commission page. |
| 220, 221 | Commission calculation and payout tracking | BUILT | See below. |

### Delivery Board (rows 132–134, 144, 138–140, 194)

The *Delivery Board* in the CRM sidebar replaces the three static "delivery-order" pages, which showed dummy content. The old URLs now open the board.

- **Tabs:**
  - In progress, Late (past the expected date), New, To assign, Assigned, Accepted, Out for delivery, Delivered, Cancelled, COD & cash.
  - Search by order, customer or phone, and filter by delivery person.
- **Status update:** available from the board and from a new *Delivery Status* card on the order page.
  - It offers only the moves that fit the flow: approve, cancel, "accepted" on behalf of the delivery person, unassign, and "delivered".
  - A note is required to cancel, to unassign, or to mark delivered without the customer's OTP.
  - The expected delivery date can be set. The customer gets a notification for each change.
  - Assignment and warehouse pickup keep their existing forms on the order page.
- **Tracking:**
  - Every status change is logged in a new `order_status_logs` table, whether it comes from the web panel, the delivery app or the system.
  - The order page shows the log as a timeline with source, person and note.
- **COD:**
  - Each COD order shows *To collect*, *With staff* or *Settled*.
  - "Cash collected" records the cash when it was not entered from the app. The amount must equal the COD due, and only delivered orders qualify.
  - A *Cash with staff* table shows each person's unsettled cash, the number of collections and the oldest date, with a one-click **Settle** (accounts received the cash).
  - Settling marks the COD payment completed. The existing *Accounts → Cash Received* page still works per entry.

Tested on order ORD-20261222-F05A09:
- New → approved with an expected date (web).
- Assigned to Engineer Tech (web).
- Accepted (engineer app API; logged as "App · Engineer Tech").
- Warehouse pickup with a serial.
- "Delivered" without a note was refused; it was then delivered with a note.
- A wrong cash amount was refused; ₹21,216.40 was then recorded and settled.
- Order items are *delivered*, the payment is completed, and the cash entry is *received*.

### AMC changes (rows 158–160)

A *Contract* card on the AMC page shows the plan, the term, the billed amount and the renewal state. It offers three actions:

- **Add device:**
  - Adds the device to the contract, with an optional extra charge added to the bill.
  - Tested: QA Printer added, bill ₹590 → ₹840.
- **Upgrade plan:**
  - Only to plans with at least the same price and visits.
  - Bills the price difference and schedules the extra visits in the remaining term.
  - Tested: Standard → Standard Plus (QA), +₹400, 2 extra visits, bill ₹1,240.
- **Renew:**
  - Creates a new AMC that starts the day after the current term ends, on the chosen plan.
  - Devices are copied, visits are scheduled, the payment is *pending*, and both AMCs link to each other.
  - Tested: SR-6b2a255dcdabf renewed as SR-6b2a629d1c005 for 22 Dec 2027 → 21 Dec 2028, ₹990, 3 devices, 6 visits.

Every change is listed under "Contract changes" with amount, date and person. Changes are refused on expired or inactive AMCs, and a second renewal is refused.

### Sales commission (rows 220, 221)

New *Sales Commissions* page in the sidebar under Reports & Analytics.

- **Calculation:**
  - A closed sale is an accepted or converted quotation.
  - Commission = salesperson rate × deal value before tax (subtotal − discount). The default rate is 2% (`config/sales_commission.php` or `SALES_COMMISSION_PERCENT`), and each salesperson can have their own rate.
  - A rate change applies to new deals only.
- **Earning:** commission is earned in proportion to how much of the quotation invoice the customer has paid. If the sale falls through, unpaid commission is cancelled.
- **Payout:**
  - Pays all or part of the earned commission, oldest deals first, with mode and UTR (required except for cash and salary).
  - Overpaying is refused.
  - There is a payout history, and the salesperson is notified.

Tested:
- QT-2026-0001 (₹2,50,000 before tax, 2%) gives ₹5,000 commission. The invoice is 33.9% paid, so ₹1,695 is earned.
- Paying ₹2,000 was refused.
- ₹1,000 was paid as COM-202612-0001 (UTR-QA-COM-1), leaving ₹695 due.
- Sales Tach's rate was changed to 3%; the existing deal stayed at 2%.

### Bugs found and fixed in round 4

- E-commerce "scrap items" menu gave a 500 error (missing method).
- Scrapping a serial failed (wrong foreign key).
- The overdue-alert link did not open the case.
- AMC feedback from the app was refused.
- The job sheet showed type and brand IDs.
- Payout `processed_by` was always empty.
- The order page had a status-update script, but no button and the wrong field name, so admins could not change delivery status from the web. The new Delivery Status card replaces it.
- Smaller crashes found during the build were fixed: spare-part date format, and an AMC upgrade variable.

### Noted, not changed (round 4)

- Success messages appear as toast pop-ups (PHP-Flasher), not inline alerts.
- In test data, a MacBook was used as a repair part, which reduced MacBook stock by 1.

### Files changed in round 4 (new files marked *new*)

- **Delivery / COD:**
  - Controller: *new* `DeliveryBoardController`
  - Service: *new* `Services/OrderDeliveryService`
  - Models: *new* `Models/OrderStatusLog`, `Models/Order` (status log hooks, `assignedPerson`, `cashReceived`)
  - Migration: *new* `2026_12_22_230000_create_order_status_logs`
  - Views: *new* `crm/delivery-man/board.blade.php`, *new* `e-commerce/order/partials/delivery-status.blade.php`, `e-commerce/order/view.blade.php`
  - `routes/web.php`
- **AMC:**
  - Controller: *new* `AmcLifecycleController`
  - Service: *new* `Services/AmcLifecycleService`
  - Models: *new* `Models/AmcChangeLog`, `Models/Amc`
  - Migration: *new* `2026_12_22_220000_add_amc_lifecycle`
  - Views: *new* `crm/active-amcs/partials/lifecycle.blade.php`, `crm/active-amcs/view.blade.php`
  - `AmcController`
- **Commission / sales:**
  - Controllers: *new* `SalesCommissionController`, `SaleReportController`
  - Service: *new* `Services/SalesCommissionService`
  - Models: *new* `Models/SalesCommission`, *new* `Models/SalesCommissionPayout`, `Models/Staff`, `Models/Quotation`
  - Migration: *new* `2026_12_22_240000_create_sales_commissions`
  - Config: *new* `config/sales_commission.php`
  - Views: *new* `crm/sales-reports/commissions.blade.php`, `crm/sales-reports/index.blade.php`
- **Payouts:** `WithdrawController`, `Models/WithdrawalRequest`, `crm/accounts/withdraw.blade.php`
- **Complaints:**
  - Service: *new* `Services/ComplaintEscalationService`
  - Command: *new* `Console/Commands/ComplaintEscalationCommand`
  - Migration: *new* `2026_12_22_160000`
  - `CustomerComplaintController`, `Models/CustomerComplaint`, `config/service_sla.php`, complaint views
- **Customer timeline:** *new* `Services/CustomerTimelineService`, *new* `crm/customer/partials/timeline.blade.php`, `CustomerController`
- **In-house repair:**
  - Migration: *new* `2026_12_22_170000`
  - `RepairEstimateService`, `RepairEstimateController`, `Models/RepairEstimate`, `Models/ServiceRequestProduct`
  - Views: `partials/repair-estimate.blade.php`, *new* `partials/device-history.blade.php`, job sheet
- **Spare parts:**
  - Service: *new* `Services/SparePartWorkflowService`
  - Migration: *new* `2026_12_22_180000`
  - `SparePartController`, `ServiceRequestController`, `Models/ServiceRequestProductRequestPart`, `Services/CaseHistory`
  - View: *new* `spare-parts-requests/partials/workflow.blade.php`
- **Inventory:**
  - Controller: *new* `StockReceiptController`
  - Models: *new* `Models/StockReceipt`, *new* `Models/StockReceiptItem`, `Models/Product`, `Models/WarehouseRack`
  - Migrations: *new* `2026_12_22_190000`, *new* `2026_12_22_200000`
  - `VendorPurchaseBillController`, `WarehouseRackController`, `Warehouse/ScrapItemController`, `routes/warehouse.php`
- **Reports / finance:**
  - Controllers: *new* `OperationsReportController`, *new* `FinanceReportController`
  - Models: *new* `Models/CompanyExpense`
  - Command: *new* `Console/Commands/StockSnapshotCommand`
  - Migration: *new* `2026_12_22_210000`
  - Views: *new* `crm/reports/operations.blade.php`, *new* `crm/reports/financial.blade.php`
  - `Services/CustomerPaymentService`
- **Permissions and menu:**
  - `config/panel_permissions.php` adds the Operations Reports, Financial Reports and Sales Commissions modules, plus route permissions for the new actions.
  - `crm/layouts/sidebar.blade.php`.
  - `routes/console.php` schedules `complaints:escalate` and `stock:snapshot`.
  - After deploying, run `php artisan migrate` and `php artisan db:seed --class=PermissionSeeder`.

### Test data created in round 4 (local database)

| Record | Details |
|---|---|
| Complaint | CMP-202612-0001 (customer 4): escalated L1 by hand, L2 automatically, then resolved |
| Repair | SR 9 product 9: estimate RE-20261222-0004, failed QC once, passed, invoice SRQ/2026/12/000009 (₹1,534); return assigned to Engineer Tech. Repeat case SR 11 (SR-QA-REPEAT-01) |
| Part request | #3 on SR 11: SSD quote ₹12,517.68, paid by UPI (UPI-QA-778812), serial PRO-SAM-970EVO1TB-UBDZ issued and used |
| Stock | Rack A (Spares Zone A1); GRN-202612-0001 on vendor bill 3 (5 × SSD); PRO-SAM-970EVO1TB-1MDO scrapped |
| Expense | Rent ₹25,000 (QA Landlord, NEFT-QA-1) |
| AMC | AMC 2: device "QA Printer" added, upgraded to the new plan **Standard Plus (QA)** (plan id 7, ₹990, 6 visits), renewed as AMC 4 (SR-6b2a629d1c005) |
| Order | ORD-20261222-F05A09 (order 5): COD copy of order 4, delivered, cash ₹21,216.40 collected by Engineer Tech and settled; serial PRO-SAM-970EVO1TB-KM7Y used |
| Payout | WDR-20261222-7FLTLV: ₹1,500 to Engineer Tech by UPI, paid (UTR-QA-55120) |
| Commission | Sales Tach: rate 3% for new deals; payout COM-202612-0001 ₹1,000 (UTR-QA-COM-1) |

After all changes: every changed PHP file passes `php -l`, `php artisan view:cache` compiles, `route:list` loads, and all touched pages return HTTP 200 with no new errors in the log. Nothing was committed.

### Round 4 follow-up: open items closed

| Item | Done |
|---|---|
| Delivery man path | Delivery Tech (staff 2) set to **active**. Tested on order ORD-20261223-CF76EF (order 6, COD, qty 2): approve → Delivery Tech appears in the assign list and is assigned → accepted → pickup → delivered → cash ₹21,216.40 recorded → settled. |
| One serial per unit at pickup | The pickup modal now has one serial box per unit, with a count per line ("1 / 2 assigned") and a block on picking the same serial twice. The server refuses a wrong count, duplicates, serials of another product and serials not in stock (all three refusals tested), and locks the serials while marking them *sold*. All serials are stored on the order line (`order_items.product_serial_ids`, new migration `2026_12_23_100000`, old lines backfilled), shown on the order page and returned to the delivery app (`product_serial_codes`). Warranties now get **each unit's own serial**: order 6 has two warranties, PRO-SAM-970EVO1TB-CAQO and PRO-SAM-970EVO1TB-XL4F. Before, only the first unit had one. |
| P&L | Expenses now include **Engineer / staff payouts (paid)** and **Sales commission (paid)**, counted when paid, the same cash basis as income. Staff expense claims are reimbursed through the staff wallet, separately from payout requests, so nothing is counted twice. |
| `APP_URL` | `.env` set to `http://127.0.0.1:8000` for this machine (config cleared). On each server, set it to that server's real address. `.env` is not part of the commit. |
| Order page crash | Found while testing: the order page gave a 500 error when an order had no assigned person type, or an unexpected COD / installation / item status / source value (`match` without a default). Defaults were added. |
| Deploy | Run `php artisan migrate` and `php artisan db:seed --class=PermissionSeeder` on each server. Both were run on this machine. |

Files: `OrderController` (`productPickup`), `Models/OrderItem` (`serialIds`, `pickedSerials`), `Services/WarrantyService`, `Api/DeliveryOrderController`, `e-commerce/order/view.blade.php`, `FinanceReportController`, `crm/reports/financial.blade.php`, migration `2026_12_23_100000_add_product_serial_ids_to_order_items`.

---

## Round 5: rows 4, 8–11, 21, 35, 56, 61, 75, 76, 78, 82, 90, 91, 95, 101, 110, 112, 115, 118–120, 127, 130, 135–137, 141–143, 155, 161, 163, 172, 193, 196–199, 202, 203, 217, 226–229, 232–234, 238, 239

**Date:** 24 Dec 2026. The sheet marks every row in this round **Not Made**. Each row was checked first. Some were already partly there and were completed; the rest were built. Everything was tested in Chrome as Super Admin. App-side steps were tested through the engineer (staff 4) and delivery (staff 2) APIs.

### Summary

- **Partly there, completed:** 21, 35, 90, 101, 112, 127, 130, 135, 232, 233
- **Missing, built:** 4, 8, 9, 10, 11, 56, 61, 75, 76, 78, 82, 91, 95, 110, 115, 118, 119, 120, 136, 137, 141, 142, 143, 155, 161, 163, 172, 193, 196, 197, 198, 199, 202, 203, 217, 226, 227, 228, 229, 234, 238, 239
- **Bugs found and fixed on the way:** 6 (see *Bugs fixed in round 5*)

### Row-by-row

| Row(s) | Function | Result | What was done / tested |
|---|---|---|---|
| 4 | Live field staff location tracking | BUILT | **App:** `POST /api/v1/staff-location` (lat/lng, accuracy, battery). **Web:** *Staff Tracking* page with a map, latest point per staff, "live" if the last point is under 15 min old, and a route trail per day. Test points were posted and showed on the map. |
| 8, 9, 10, 11, 161 | Stock ageing, warranty, creditor and AMC renewal alerts | BUILT | **Alerts** page and an alert strip on the CRM dashboard. Thresholds: stock ageing 90 days (warning) and 180 days (critical); warranty expiry within 30 days; creditor bills due within 7 days; AMC end within 30 days. `alerts:daily` runs every day at 09:05 and notifies staff once per item (`alert_logs` prevents repeats). "Run now" was tested. Row 161 is the same AMC renewal alert. |
| 21 | Restricted access by role | COMPLETED | Route permissions already existed. Added: every refused request is logged in `access_denials` (staff, route, URL, IP), and the **Access Restrictions** page shows the role × module matrix plus recent denials. Tested with a staff user who has no panel role. |
| 35 | Customer payment / outstanding history | COMPLETED | New *Account* block on the CRM and e-commerce customer pages: billed, paid, outstanding, bills with age and due date (using the customer's credit days), and the full payment history. The totals match the *Outstanding & Debtors* report. |
| 196, 197 | Credit period approval and tracking | BUILT | **Credit Control** page. Staff request credit days and a limit; a second person approves or rejects (rejecting needs a reason). Approved terms are saved on the customer. Tracking shows the limit used, overdue bills and blocked accounts. Tested: customer 4, 30 days / ₹5,00,000; rejecting without a reason was refused; approved; 45% used. |
| 56 | OTR report generation | BUILT | Read as the **Onsite Technical Report**: a printable report per service case covering customer, device, engineer visits, diagnosis, parts, photos and customer sign-off. *OTR* button next to *Job Sheet*. |
| 61 | Diagnosis videos | BUILT | **App:** the submit-diagnosis API accepts `diagnosis_videos[]` (mp4/webm/mov, up to 3 × 35 MB; new clips are added to earlier ones). **Web:** the diagnosis card shows a player and an upload. Tested: a WebM clip uploaded and played; a fake mp4 was refused (422). |
| 75 | Pickup photo | BUILT | **App:** pickup OTP verification accepts `pickup_photos[]`, condition notes and accessories. **Web:** an intake card on the case adds or replaces photos. |
| 76 | Pickup slip | BUILT | Printable slip with number PS-YYYYMM-0001, device, condition, accessories, photos and signature lines. |
| 78 | Direct in-house repair case | BUILT | **Walk-in repair** (button on the Service Request list): creates the customer if new, the case, the device, the intake with photos and the slip, and assigns a workshop engineer in one step. The case then follows the in-house repair flow from round 4. Tested: case SRV-2026-0002, slip PS-202612-0001. |
| 82 | Repair job sheet | BUILT | The existing job sheet gained a **Workshop repair** block: intake, slip, condition, accessories, workshop engineer, estimate and decision, repair, QC result and the estimate lines. |
| 90, 91 | Part request justification and photos | COMPLETED | The engineer `request-part` API was a stub that only returned "Request part API is working." It now: requires a justification (at least 10 characters), takes up to 5 photos, checks that the engineer is assigned to the case and that the case is open, and refuses a second open request for the same part (409). Part requests made from the diagnosis also store the justification and photos. Both show on the web request. Tested: 422 with no justification, 201 with a photo, 409 on the duplicate. |
| 95 | Purchase escalation when unavailable | BUILT | When stock is short, the spare-part request shows the shortfall and an *Escalate to purchase* form. It creates a purchase request (PR-YYYYMM-0001, normal or urgent) and alerts the warehouse. The warehouse **Purchase Requests** page moves it through open → ordered (vendor required) → received, and the requester is notified at each step. Tested: 20 units asked with 7 in stock, so the form showed "short by 13"; PR-202612-0001 created; a second escalation was refused; "ordered" with no vendor was refused; then ordered and received, with 3 notifications. "Received" only updates the purchase request; the stock itself is booked through the GRN (row 112). |
| 101, 130 | Stock deduction, from the correct branch | COMPLETED | Deduction already worked (round 4). Issuing a part now asks for the warehouse, takes the stock out of that warehouse, and refuses a serial that sits in another warehouse. Tested with part request #4: Warehouse 2 was refused ("Serial … is in Warehouse 1"); Warehouse 1 worked, stock went from 8 to 7, the serial was marked sold, and the movement was logged for warehouse 1. |
| 110, 238 | Barcode scanning and barcode report | BUILT | **Scan** page (camera or USB scanner) looks up any code: product, serial, AMC device. **Barcode report** lists coverage (with or without a barcode) and generates missing barcodes. **Labels** prints Code 128 labels. |
| 112 | GRN | COMPLETED | The GRN from round 4 now books the stock into a chosen warehouse (branch stock). |
| 115, 239 | Branch-wise stock and branch reports | BUILT | **Branches** (create and edit, linked to warehouses), **Branch Stock** (quantity per product per warehouse, held in `warehouse_stocks` and kept in step with the product total), and a **Branch Report** (stock value, movements, sales and service per branch). |
| 118, 119, 120 | Stock transfer between branches / warehouses, with approval | BUILT | Request → approve or reject (by a second person; reject needs a note) → dispatch (serials chosen) → receive. Stock and serials move only at dispatch and receive. Tested: STR-202612-0001 from Warehouse 1 to Warehouse 2, received. |
| 127 | Warranty claim tracking | COMPLETED | Claims already existed per warranty. Added one **Warranty Claims** list across all warranties: status filters (open, overdue, repaired, replaced, rejected), turnaround and remaining days, average turnaround, search and CSV export. |
| 135, 136, 137 | Delivery OTP, signature, photo | COMPLETED | See *Delivery proof and failed deliveries* below. |
| 141, 142, 143 | Failed delivery report, reschedule, undelivered package approval | BUILT | See below. |
| 155 | AMC device barcode | BUILT | *Generate device barcodes* on the AMC page gives each covered device a code (AMC####D#####XXX); *Labels* prints them. The warehouse scan page finds the AMC device by its code. Tested: 3 codes on AMC 2. |
| 163, 193 | AMC invoice, AMC renewal invoice | BUILT | **AMC Invoices**: one invoice per AMC, GST-inclusive at the plan's tax rate. Numbers are AMI-YYYYMM-0001 for a new AMC and AMR-YYYYMM-0001 for a renewal. The due date uses the customer's credit days (default 7). Paid status comes from the AMC payment. Renewing an AMC raises its renewal invoice automatically. Tested: AMI-202612-0001 ₹1,240 (taxable ₹1,050.85 + GST ₹189.15); a second invoice for the same AMC was refused; AMR-202612-0001 ₹990. |
| 228, 229 | AMC report, AMC renewal report | BUILT | **AMC Reports** page: *AMC* tab (active, expiring, expired, value, visits used) and *Renewals* tab (due, renewed, lapsed, renewal rate = renewed ÷ (renewed + lapsed)). CSV export. |
| 172 | Product quotation from remote support | BUILT | *Quote products* on a remote support job creates a draft quotation (QT-YYYY-####) linked to the job and the customer's lead (created if missing). Products come from the catalogue; the unit price is pre-filled before tax. A note is added to the job and sales is alerted. Tested: QT-2026-0002 (₹23,904.01). |
| 198, 199, 234 | Tax receivable, tax payable, tax report | BUILT | **Tax Report**. Output GST (payable) comes from orders, service quotations, quotation invoices and AMC invoices. Input GST (receivable) comes from vendor bills, which now have taxable amount, GST amount and vendor GSTIN fields (GSTIN format checked, stored in capitals). Tabs: summary (net payable), output, input, and bills missing GST details. CSV export. Tested: bill 3 GST ₹228.81 shows as input credit; for Oct–Dec, output ₹45,970.17, net payable ₹45,741.36. |
| 202, 203 | Asset management, depreciation | BUILT | **Assets** register (AST-YY-####): category, cost, purchase date, location, holder, method (straight line or written-down value), rate or life, salvage value, disposal. Depreciation is worked out per Indian financial year (April–March), pro rata by days, and stops at disposal, with gain or loss on sale. Delete is allowed only within a day of creation. Tested: laptop ₹72,000, straight line over 3 years: FY 25-26 ₹11,634.70, book value ₹43,232.88; bike at 15% WDV sold on 20 Dec 2026 for ₹50,000 shows a loss of ₹1,529.10. |
| 217 | Sales-to-Ops handover | BUILT | When a customer accepts a quotation, a handover (HO-YYYYMM-####) is created for operations, with a checklist that depends on the type (AMC / service / product). It can also be created by hand. Ops acknowledge → start → complete; completion needs every checklist item ticked, and cancelling needs a note. Tested: HO-202612-0001 created automatically for QT-2026-0002 and completed; completing HO-202612-0002 with an open checklist item was refused. |
| 226 | Customer rating report | BUILT | **Rating Report**: average rating, distribution, ratings per engineer (remote jobs counted for their remote engineer), low ratings, CSV export. Tested: average 3.67 from 3 ratings. |
| 227 | Penalty report | BUILT | **Penalties**: record a penalty against staff (reason, amount, linked case); you cannot penalise yourself. Waiving needs a second person (Super Admin excepted). The report shows totals per staff and per reason. |
| 232 | Revenue report | COMPLETED | The Revenue page left out money customers paid for spare parts on service cases. It is now a source of its own (*Spare Parts (service cases)*, ₹13,419.68 in the test data). The P&L used to add these payments separately, so it was changed to avoid counting them twice; P&L income and Revenue now agree (₹1,77,068.88). |
| 233 | Outstanding report | COMPLETED | The *Outstanding & Debtors* tab (round 4) was checked against the new customer account (row 35): same bills and totals (₹2,25,178.40 from 2 customers). |

### Delivery proof and failed deliveries (rows 135–137, 141–143)

- **Proof (delivery app):**
  - New `POST /api/v1/order/{id}/delivery-proof` saves delivery photos, the signature (image file or a base64 data image, checked to be a real image) and the receiver's name.
  - OTP: generated with a secure random number. If the SMS fails, the API returns an error instead of pretending it was sent. The OTP is shown in the API reply only in the local/testing environment.
  - Verification: up to 5 tries, then locked. If the order requires a signature, it cannot be completed without one. Saves the time of OTP verification and how delivery was confirmed.
  - Only the assigned delivery person can act; the token user must match.
- **Failed attempt (app or web):**
  - Reasons: customer not available, address not found, refused, and others; *Other* needs a note.
  - *Reschedule* sets a new expected date.
  - *Return* asks for approval of the undelivered package.
- **Approval (web):**
  - Approve: the serials go back into stock, the order returns to *approved, unassigned*.
  - Reject: needs a note.
  - You cannot approve your own request (Super Admin excepted).
- **Web:**
  - A *Delivery proof* card on the order page, with a printable proof.
  - A **Failed Deliveries** report with filters, counts by reason and CSV export.
- **Tested on order 4:**
  - Wrong delivery person → 403. Reschedule to 26 Dec 2026.
  - Return requested; a duplicate was refused. Rejecting without a note was refused; rejected with a note. A new return was approved (serials back in stock).
  - Delivery again with *signature required*: wrong OTP refused; no signature refused; an invalid signature refused. Photo, signature and name saved, then delivered.

### Bugs fixed in round 5

| Bug | Effect | Fix |
|---|---|---|
| Delivery app *update order profile* called `$order->profile`, which does not exist | The delivery photo upload crashed every time | Rewritten; photos go to `delivery_photos` |
| `ServiceRequestProductRequestPart` lacked `justification`, `request_photos`, `warehouse_id` in `$fillable` | The warehouse a part was issued from was silently not saved | Added, plus the `request_photos` array cast |
| `StockMovement` lacked fields in `$fillable` | Warehouse on stock movements was dropped | Added |
| Engineer `request-part` API was a stub | Engineers could not raise a part request from the app | Implemented (rows 90, 91) |
| Revenue left out paid spare parts; the P&L would have counted them twice once added | Revenue understated by ₹13,419.68 | Added as a source; P&L uses the same list |
| Service case bills rebuilt by observers (see *Round 5 follow-up*) | Repair invoices overwritten; spare parts paid on their own quote charged again on the case bill | One shared `ServiceBillService`; existing bills recalculated |
| Public storage link missing on this machine | Every uploaded file returned 403 | `php artisan storage:link` (needed on each server) |

### Seen but not changed (needs a decision)

- `APP_NAME=Laravel` shows on the printed slips, reports and invoices. Set the company name in `.env`.
- The Fast2SMS key is invalid on this machine, so delivery and pickup OTP SMS fail here. Set a valid key on the server.
- Product 3 has 10 active serials but a stock of 8 (from before this round).
- The older `warranty:alert` command covers audit devices only. The new `alerts:daily` covers customer warranties.

### Files (round 5)

- **Migration:** *new* `2026_12_24_100000_round5_checklist_features` (staff_locations, alert_logs, access_denials, branches, warehouse_stocks, stock_transfers, stock_transfer_items, purchase_requests, order_delivery_attempts, customer_credit_requests, company_assets, sales_handovers, staff_penalties, plus new columns)
- **Services:** *new* `AlertCenterService`, `AmcInvoiceService`, `BranchStockService`, `CustomerAccountService`, `DeliveryAttemptService`, `DepreciationService`, `SalesHandoverService`, `StaffAlert`, `StockTransferService`. Changed: `AmcLifecycleService`, `QuotationWorkflowService`, `RevenueService`, `SparePartWorkflowService`
- **Controllers:** *new* `AccessRestrictionController`, `AlertCenterController`, `AmcBillingController`, `Api/StaffLocationController`, `AssetController`, `CustomerCreditController`, `DeliveryAttemptController`, `OpsReportController`, `RemoteQuotationController`, `ServiceCaseDocsController`, `StaffTrackingController`, `TaxReportController`, `Warehouse/BarcodeController`, `Warehouse/BranchStockController`, `Warehouse/PurchaseRequestController`, `Warehouse/StockTransferController`. Changed: `AmcLifecycleController`, `Api/DeliveryOrderController`, `FieldEngineerController`, `FinanceReportController`, `JobSheetController`, `PickupRequestController`, `SparePartController`, `StockReceiptController`, `VendorPurchaseBillController`, `Warehouse/WarrantyController`, `Middleware/CheckPanelPermission`
- **Models:** *new* `Branch`, `CustomerCreditRequest`, `PurchaseRequest`, `StaffLocation`, `StockTransfer`, `StockTransferItem`, `WarehouseStock`. Changed: `AmcProduct`, `Customer`, `Order`, `Product`, `ProductSerial`, `Quotation`, `ServiceRequestProductPickup`, `ServiceRequestProductRequestPart`, `StockMovement`, `VendorPurchaseOrder`, `Warehouse`
- **Command:** *new* `DailyAlertsCommand` (`alerts:daily`, scheduled 09:05 in `routes/console.php`)
- **Views:** *new* `crm/access-control`, `crm/alerts`, `crm/amc-billing/*`, `crm/assets/*`, `crm/assigned-jobs/quotation`, `crm/customer-credit`, `crm/customer/partials/account`, `crm/delivery-man/failed-report`, `crm/handovers`, `crm/partials/alerts-strip`, `crm/penalties`, `crm/reports/ratings`, `crm/reports/tax`, `crm/service-request/{walk-in, pickup-slip, otr-report, partials/intake, partials/diagnosis-media}`, `crm/spare-parts-requests/partials/{justification, escalation}`, `crm/staff-tracking`, `e-commerce/order/delivery-proof`, `e-commerce/order/partials/delivery-proof`, `warehouse/barcode/*`, `warehouse/branches/*`, `warehouse/purchase-requests`, `warehouse/stock-transfers/*`, `warehouse/warranty-master/claims`; and changes to the existing pages they plug into (customer, AMC, service request, job sheet, order, spare parts, vendor bill, both sidebars)
- **Routes and permissions:** `routes/web.php`, `routes/warehouse.php`, `routes/api.php`, `config/panel_permissions.php` (every new route maps to a permission)

### Test data created in round 5 (local database)

| Record | Details |
|---|---|
| Branches / stock | Branch 2 with Warehouse 2; transfer STR-202612-0001 (received) |
| Tracking / access / alerts | 3 location points; 2 access denials; 2 alert log rows |
| Credit | Request 1 for customer 4: 30 days / ₹5,00,000, approved |
| Workshop | Walk-in case 12 (SRV-2026-0002), slip PS-202612-0001, diagnosis video |
| Part requests | #4 on case 12: issued from Warehouse 1 (cash ₹902). #5 on case 6: 20 units, pending, escalated as PR-202612-0001 (received, vendor 1) |
| Delivery | Order 4: rescheduled, return rejected, return approved, then delivered with OTP, signature and photo |
| AMC | 3 device barcodes on AMC 2; invoices AMI-202612-0001 (AMC 2) and AMR-202612-0001 (AMC 4) |
| Sales | Quotation QT-2026-0002 from remote job SR 5; handovers HO-202612-0001 (completed) and HO-202612-0002 |
| Finance | Vendor bill 3: GST ₹228.81; assets AST-26-0001 and AST-26-0002 (disposed) |
| Penalties | Penalties 1 (waived), 2 and 3 |

### Deploy steps

1. `php artisan migrate`
2. `php artisan db:seed --class=PermissionSeeder` (adds the new modules; then give roles access in *Edit Role*)
3. `php artisan storage:link`
4. Make sure the scheduler cron runs (`alerts:daily` at 09:05)
5. In `.env`, set `APP_NAME` (the company name, for the prints) and a valid Fast2SMS key

After all changes: all 123 changed or new PHP files pass `php -l`, `php artisan view:cache` compiles, `route:list` loads (1,087 routes), the permission seeder reports nothing missing, 51 new or touched pages and CSV exports return HTTP 200, and the log has no new errors. Nothing was committed.

### Round 5 follow-up: service case bills fixed

This was first listed as *seen but not changed*; it was then fixed on request.

**Problem.** Three model observers (case, device, part request) and the engineer's "job completed" step each had their own copy of the bill calculation. On every change they rebuilt the case bill (`service_request_quotations`) as service charges + catalogue price of each part, with tax set to 0. As a result:

- **In-house repair invoices were overwritten.** Case 7's invoice (₹2,15,232 from the approved estimate) became ₹11,008.20 with a stale tax figure. Raising a part request on repair case 6 turned its ₹2,596 invoice into ₹300.
- **Spare parts were charged twice.** A part quoted, approved and paid on its own quote (round 4 flow) was also added to the case bill: case 11 billed ₹10,608.20 for an SSD already paid (₹12,517.68); case 12 billed ₹902 again.
- **Quantity was ignored**, and the invoice page and PDF listed only `used` parts (the PDF at selling price), so the lines did not add up to the total.

**Fix.** New `App\Services\ServiceBillService::sync()` is now the only calculation; the three observers and the engineer completion step call it. Rules:

1. A bill with money received on it (paid or part-paid) is never rewritten.
2. A case with an approved repair estimate is billed from its estimates (`RepairEstimateService::syncInvoice`, now public).
3. Otherwise: service charges + parts in a billable status (*used, delivered, customer approved*) that are **not** billed on their own quote, at catalogue final price (GST included) × quantity. Discount, delivery charge and round-off already on the bill are kept; tax is reset to 0 instead of being left stale.
4. The invoice page and PDF list the same parts as the total. A part billed on its own quote shows *Billed separately (spare part quote #n, ₹amount)* at ₹0.

**Existing bills recalculated:**

| Case | Before | After |
|---|---|---|
| 6 | ₹300 | ₹2,596 (repair estimate, GST ₹396) |
| 7 | ₹11,008.20 | ₹2,15,232 (repair estimate, GST ₹32,832) |
| 11 | ₹10,608.20 | ₹0 (SSD paid on its own quote) |
| 12 | ₹1,602 | ₹700 (part ₹902 paid on its own quote) |

All other cases are unchanged.

**Tested:**

- 7 rule checks in a rolled-back transaction, all passed: a part status change keeps the repair invoice; a service-charge change recalculates; a part without its own quote is charged 2 × ₹902; once quoted it drops off; a discount is kept; a part-paid bill is untouched; separately paid parts stay off.
- In Chrome: the invoices for cases 7, 11 and 12 show the right totals and the *billed separately* note.
- Outstanding is now ₹4,17,892.00 (was ₹2,25,178.40): +₹2,04,223.80 for case 7, −₹10,608.20 for case 11 and −₹902 for case 12.
- Tax report, Oct–Dec: output GST ₹78,802.17 and net payable ₹78,573.36 (case 7's GST now counted). This replaces the earlier figures (₹45,970.17 / ₹45,741.36), which came from the wrong bill.

**Files:** *new* `Services/ServiceBillService`; `Observers/ServiceRequestObserver`, `Observers/ServiceRequestProductObserver`, `Observers/ServiceRequestProductRequestPartObserver`, `Services/RepairEstimateService`, `FieldEngineerController` (job completion), `InvoiceController`, `Models/ServiceRequestProductRequestPart` (`isBilledSeparately()`), `crm/invoice/service-request-invoice.blade.php`, `crm/invoice/service-request-invoice-pdf.blade.php`.

## Round 6: end-to-end check of every "Not Made" row (built in round 5)

All 52 rows were run through their real workflow: the web pages in Chrome, the app APIs with real engineer and delivery tokens, and the figures checked against the database. All rows work. Five problems turned up along the way and were fixed.

### Bugs fixed

| Where | Problem | Fix |
|---|---|---|
| Tax report (row 234) | GST on spare parts quoted and paid on their own during a service case was not counted anywhere. These parts are kept off the service invoice so they are not charged twice, but the tax report only read invoices. The note on the page wrongly said they were on the service invoice. | New source *Spare parts (service cases)*, using the same rows and date as Revenue. Note corrected. Test data: ₹12,872.61 taxable, ₹2,317.07 GST. |
| AMC renewal (rows 163, 229) | A renewal could be given a start date inside the running term, so the customer was billed twice for the same days. | Refused, with the first allowed date in the message. Mid-term plan changes still go through *Upgrade*. |
| COD orders: revenue and customer statement (rows 35, 232) | A COD payment was dated when the order was **placed**, not when the cash was collected. An order collected in a later month was booked in the wrong month. | Settling cash on the Delivery Board now dates the payment at the collection time. |
| App API (rows 61, 75, 90, 136) | Validation errors on photo fields came back with a fake `…_url` field holding the error message as a URL. | The `errors` block of a reply is left as it is. |
| App API: diagnosis list (row 61) | Videos uploaded with a diagnosis were saved and shown on the web, but the app's diagnosis list never returned them. | `diagnosis_videos` and `diagnosis_videos_url` are now returned. Video fields get full URLs like photos. |

### Workflows tested in this round
- **Live location (4):** points saved, another staff ID refused, latitude out of range refused. The engineer shows *Live* on the Field Staff Tracking map.
- **Part request from the app (90, 91):** no justification gives 422, valid request with a photo gives 201, a second request gives 409, a non-assigned engineer gives 403. Photo and justification show on the request page.
- **Part issue (101, 130):** quotation ₹1,770 → customer approval → short payment refused → paid. Serial of another product refused, serial from another warehouse refused, then issued from Warehouse 1. Stock 7→6, Warehouse 1 7→6, serial sold, stock movement logged.
- **Delivery OTP / proof (135–137):** OTP before pickup refused. Assign → accept → pickup → OTP. Wrong OTP refused. Empty proof and bad signature refused. Photo, signature and receiver saved. Correct OTP gives *Delivered*. Proof shows on the order page. COD cash recorded and settled.
- **Diagnosis videos (61):** a non-video file refused. Video uploaded from the app and from the web, both play.
- **Pickup photos (75):** web intake saved. App pickup OTP verified with a photo, on a temporary state that was then restored.
- **Reports checked against the database:** barcode scan and report (110, 238), branch-wise (239), warranty claims (127), ratings (226), AMC and renewal (228, 229), revenue (232), outstanding (233; ₹4,18,682 = ₹4,17,892 + ₹590 AMC renewal + ₹200 walk-in bill), tax (234), customer account (35).
- **Access restrictions (21):** a staff member with no panel role gets 403 and the attempt is logged. Super Admin gets 200.

**Test data added:** part request #7 on SRV-2026-0003 (paid ₹1,770, issued). Diagnosis 6 on case 13, so case 13 is now *completed* with bill SRQ-20261224-0013 (₹200, unpaid). Order ORD-20261224-0001 delivered and COD of ₹61,348.20 settled. Staff location points for staff 4.

**Files:** `TaxReportController`, `crm/reports/tax.blade.php`, `Services/AmcLifecycleService`, `Services/OrderDeliveryService`, `Middleware/ExposeApiMediaUrls`, `FieldEngineerController` (diagnosis list).

## Round 7: whole-panel recheck (25 Dec 2026)

Every admin page was opened by script (479 pages, no server errors) and the main workflows were run with real form submissions. Where a step normally happens in the app or on the customer's side (customer approves pickup, engineer collects device, first diagnosis, new part request), the test record was set directly in the database.

### Bugs fixed

| Where | Problem | Fix |
|---|---|---|
| App API | `PUT /staff-expenses/{id}/status` needed no login, so anyone could approve or pay a staff expense. | Route removed. The panel uses its own logged-in routes. |
| Staff access (rows 15, 16) | Inactive, blocked, suspended, resigned or terminated staff could still sign in to the panel and the app. | Refused at every sign-in, and sessions already open end on the next click or app request. |
| Case transfer | No way to reject. A rejected transfer was later marked approved when an engineer was assigned. | Reject added, reason required, a decided request cannot be decided again. |
| Order invoice PDF | The download hung and froze the local site. | New PDF renderer. About 1 second. |
| Quotation invoice | Re-saving wiped payments already received. The grand total was taken from the browser. PDFs were saved where they could not be opened. A blank address printed as raw data. ₹ printed as "?" (also in the service and shop invoice PDFs). | All fixed. |
| Coupons | A coupon stopped working at the start of its last day. Delete ended on an error page. | Valid through the whole last day. Delete returns to the list. |
| Scrap | The same unit could be scrapped twice, taking stock off twice. Restoring did not update the stock status. | Second scrap refused. Status follows the quantity. |
| Spare part requests | Admin and warehouse decisions could be changed after the part was issued or used. | Refused once the request has moved on. |
| Products | View page crashed, and edit was refused, for products without a vendor. | Vendor is optional on both, as on the create page. |
| Expenses, reimbursements | Pay Now and the reimbursement view page failed. Receipts were saved where they could not be opened. | Fixed. |
| Categories | Child category edit did not work. | Fixed. |
| Remote jobs | A case could be escalated without a reason. | Reason and notes required. |
| Warranty expiry alerts | Push notifications were never sent (missing class). | Uses the working notification job. |
| Dead pages | Old pages for jobs, non-AMC requests, delivery men, product deal view, attribute edit and child category edit crashed. | They open the current screens. Routes with no code behind them removed. |

### Workflows passed
- **Service case, in-house:** create → remote engineer → escalate → on-site engineer → case transfer (reject, approve) → pickup → diagnosis → estimate → approval → repair → QC failed → rework → QC passed. Steps out of order were refused.
- **Spare part:** request → admin approval → quotation → customer approval → unpaid issue refused → payment → issue by serial → picked.
- **Purchase and stock:** purchase bill with PDF → stock received → scrap → restore. Product stock and active serials both 7 at the end.
- **Sales:** lead → assign → status → follow-up → meeting → quotation → invoice → part payment → re-save keeps the payment.
- **Also:** staff, roles, customers, warehouse, products, categories, coupons, expense payment, penalty.

### Not re-submitted in this round
Reschedule and pending-spare statuses (rows 42–49), job sheet, engineer stock and stock reconciliation: their pages open without errors, but the forms were not submitted again.

### Automated tests
32 pass, 22 cannot run. `CartTest`, `CheckoutTest` and `CouponTest` stop while building the SQLite test database because old migrations use MySQL-only SQL; this was already so before this round. Seven outdated tests were dealt with: five corrected, and two that checked coupon attributes that no longer exist replaced by a last-day expiry test.

### Known gaps, not changed
- Customer website: the checkout invoice uses a missing page, product links in search and shop lack `/website`, and the non-AMC and remote AMC forms call wrong addresses.
- App API: quick service, driving licence and delivery-order endpoints and the product request in `Api/OrderController` point to missing code.
- Fast2SMS rejects the configured key (401), so SMS is not sent.
- The GSTIN and phone number on the order invoice look like placeholders.

**Test data added (local database):** records named "QA25": staff 7, customers 7–8, lead 2, service request 14, product 11, warehouse 3, quotation 4 and its invoice, a purchase bill, a role, categories, expense 1, one penalty.

## Round 8: the 52 "Not Made" rows of the Web Panel sheet, tested again (25 Dec 2026)

Each row was run with valid and invalid input against the local data; every database change was undone afterwards. All 52 work. Problems found and fixed:

| Row | Problem | Fix |
|---|---|---|
| 78 Walk-in repair | A new customer without an email crashed the form. | Clear message asking for the email (the customer table requires one). |
| 78 Walk-in repair | A case could be given to someone who is not an active engineer. | Refused. |
| 95 Purchase escalation | A received or cancelled purchase request could be reopened. | Refused. |
| 135 Delivery (app) | A delivered order could be set back to "accepted" from the delivery app. | Refused once the order is out, delivered, cancelled or returned. |
| 143 Undelivered package approval | If the package was delivered while its return was waiting for approval, the return stayed open for ever. | Closed automatically with a note. |
| 217 Sales-to-Ops handover | A draft quotation could be handed over, and a finished handover could still be edited. | Both refused. |

No design, database structure or existing feature was changed. Known and left alone: typing an invalid date into a report's web address by hand shows an error page; the date pickers cannot send one.
