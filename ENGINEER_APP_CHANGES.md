# Engineer / Staff App (`final-crackteck`) — Required Flow & API Changes

- **Repository**: `https://github.com/Sshinde77/final-crackteck.git`
- **Local Code Path**: `D:\Crackteck\final-crackteck`
- **Modules Affected**: **Field Executive (Engineer)** and **Sales Person**
- **Backend Base URL**: `/api/v1` (`Authorization: Bearer <token>`, `jwt.verify` middleware)

---

## 1. Where the Engineer App Breaks vs Current Backend Flow

| Stage in Current Backend Flow | Current State in `final-crackteck` | Required Change |
| :--- | :--- | :--- |
| **1. Lead Statuses & Audit Assignment** | `salesperson_leads_screen.dart` maps `'nurtured'` and `'quoted'` (neither exists on backend), so backend `'proposal'` & `'nurture'` fall back to **`New`**. No option to change status or assign a Field Executive audit. | Fix status mapping to `new`, `contacted`, `qualified`, `proposal`, `won`, `lost`, `nurture`. Add **Update Status** (`PUT /lead/{id}`) and **Assign Audit** (`POST /audit-assignment`). |
| **2. Field Executive Site Audit** | **Completely missing.** `FieldExecutiveHomeTab` and `FieldExecutiveWorkCallScreen` only load `/service-requests`. | Add **Site Audits** module (`audit-assignments`, `audit-assignment/{id}`, `updateStatus`, CRUD `audit/{audit_id}/device`, `audit/{id}/submit`) with Manufacturer Warranty fields & photo upload. |
| **3. Quotation Creation** | `sales_new_quotation.dart` only creates a **single-product** draft (`products[0][...]`), sends no `unit_price`/`discount`/`tax`, calculates `total_amount` from `amc_plan['total_cost']` alone, and cannot load audit devices. | Add **Create from Completed Audit** (`POST /quotation/from-audit/{audit_id}` or prefill from `GET /audit-assignment/{id}`), multi-product rows, pricing/discount/tax, and warranty/issue/serial fields. |
| **4. Quotation List, Edit & Send** | `Edit` button in `sales_quatation_tabs_screen.dart` only shows a stub snackbar. `_statusFilters` checks capitalized `"Draft"`/`"Sent"` against lowercase backend strings. No **Send to Customer** button. | Fix case-insensitive status filter, wire `Edit` to `PUT /quotation/{id}`, add **Send to Customer** (`PUT /quotation/{id}/send`, which moves Lead to `proposal` + notifies Customer). |
| **5. Quotation PDF & Chat Messages** | No PDF view/download and no quotation chat messages in UI/API. | Add **View / Download PDF** (`GET /quotation/{id}/pdf` / `pdf_url`) and **Messages** (`GET/POST /quotation/{id}/messages|message`). |
| **6. Barcodes & Barcode Scanning** | No barcode list and no camera scanner package in `pubspec.yaml`. | Add **Quotation Barcodes** view (`GET /quotation/{id}/barcodes`) + **Scan Device Barcode** (`GET /device/scan/{barcode_value}`) using a camera scanner package (`mobile_scanner`). |

---

## 2. Backend APIs Created for Engineer / Sales App

### A. Lead Management & Staff Lookup APIs (`Api\LeadController`)

0. **`GET /api/v1/staff-members?role={field_executive|sales_person}`**
   - **Purpose**: List active staff members (`id`, `staff_code`, `full_name`, `staff_role`, `phone`, `email`) for assigning Field Executives to Audits and Sales Persons to Leads.
   - **`GET /api/v1/leads?user_id={staff_id}&status={...}&include_unassigned=1`** & **`GET /api/v1/lead/{id}?user_id={staff_id}`** — Now also return `customer_address`, `staff`, `latest_audit`, `audits[]`, `quotation`, `amc`, `estimated_value`, and `parsed_notes`.
   - **`PUT /api/v1/lead/{id}/assign`** (`user_id`, `staff_id`) — Assign/reassign Sales Person to a lead.
   - **`PUT /api/v1/lead/{id}/status`** (`user_id`, `status`: `new|contacted|qualified|proposal|won|lost|nurture`) — Change lead status directly.

### B. Site Audit & Audited Devices APIs (`AuditAssignmentController`, `AuditDeviceController`)

1. **`GET /api/v1/audit-assignments?user_id={staff_id}`**
   - **Purpose**: List audit assignments. Field Executives automatically see only audits where `field_executive_id == user_id`; Sales/Admin see all.
   - **Response**: `{ success: true, data: [ { id, lead_id, field_executive_id, assigned_by, scheduled_date, location, client_contact, status, submitted_at, notes, lead: { customer }, field_executive, assigned_by, devices: [...] } ] }`.

2. **`POST /api/v1/audit-assignment`**
   - **Purpose**: Sales assigns a Field Executive to audit a lead's site/devices.
   - **Body**: `user_id`, `lead_id`, `field_executive_id`, `scheduled_date`, `location?`, `client_contact?`, `notes?`.
   - **Result**: Creates audit in `pending` status.

3. **`GET /api/v1/audit-assignment/{id}?user_id={staff_id}`**
   - **Purpose**: Fetch single audit assignment with lead, customer, and all recorded `devices`.

4. **`PUT /api/v1/audit-assignment/{id}/status`**
   - **Purpose**: Move audit status (`pending` -> `in_progress` -> `completed`).
   - **Body**: `user_id`, `status` (`pending | in_progress | completed`).

5. **`POST /api/v1/audit/{id}/submit`**
   - **Purpose**: Field Executive submits completed audit report (`status = completed`, `submitted_at = now()`).
   - **Rules**: Requires `assignment.field_executive_id == user_id` and at least `1` device added in `audit_devices`.

6. **`GET /api/v1/audit/{audit_id}/devices?user_id={staff_id}`**
   - **Purpose**: List devices for an audit (`data[]`, `total`).

7. **`POST /api/v1/audit/{audit_id}/device`**
   - **Purpose**: Add an inspected device (supports multipart `photo` file up to 5 MB `jpeg/png/jpg`).
   - **Body Fields**:
     - Device: `user_id`, `device_type` (`PC | Laptop | Server | Printer | Other` — required), `brand?`, `model?`, `serial_number?`, `os_version?`, `purchase_date?`, `physical_condition?` (`good | average | poor`), `installed_software?`, `existing_issues?`, `amc_suggested_price?`, `photo?`.
     - Manufacturer Warranty: `warranty_status?` (`in_warranty | expired | unknown`), `warranty_type?` (`onsite | carry_in | mail_in | none`), `warranty_start_date?`, `warranty_expiry_date?`, `warranty_provider?`, `warranty_ref_number?`.

8. **`PUT /api/v1/audit/{audit_id}/device/{device_id}`** & **`DELETE /api/v1/audit/{audit_id}/device/{device_id}`**
   - **Purpose**: Edit or remove a recorded device (requires `user_id`).

9. **`POST /api/v1/audit/{audit_id}/devices/bulk`**, **`GET /api/v1/audit/devices/sample-excel`**, **`POST /api/v1/audit/{audit_id}/devices/import-excel`**
   - **Purpose**: Add multiple devices in one JSON batch, download the sample `.xlsx` template, or upload an Excel/CSV sheet (`excel_file`).

10. **`GET /api/v1/audit/{id}/pdf`** (or **`GET /api/v1/audit-assignment/{id}/pdf`**)
    - **Purpose**: Download the A4 Landscape Audit Report PDF (`Audit-Report-{id}.pdf`).

11. **`GET /api/v1/devices/warranty-expiring?days=30`** & **`GET /api/v1/devices/warranty-expired`**
    - **Purpose**: Fetch devices whose manufacturer warranty is expiring soon or already expired.

### C. Quotation, PDF, Messages, Barcodes & Scan APIs (`Api\QuotationController`)

12. **`POST /api/v1/quotation/from-audit/{audit_id}`**
    - **Purpose**: Create a `draft` quotation prefilled directly from a `completed` audit (`audit_devices` -> `quotation_products` using `amc_suggested_price` + full warranty fields), optionally attach AMC plan (`amc_plan_id`, `plan_duration`, `plan_start_date`, `priority_level`, `additional_notes`, `amc_total_amount`), and generate its SRB PDF (`SRV-YYYY-NNNN`).
    - **Body**: `user_id`, `quote_date`, `expiry_date`, `discount_amount?`, `tax_amount?`, `terms_conditions?`, `notes?`, `amc_plan_id?`, `plan_start_date?`.

13. **`POST /api/v1/quotation`** & **`PUT /api/v1/quotation/{id}`** & **`POST /api/v1/quotation/{id}/product`**
    - **Purpose**: Create/edit multi-product quotations (`products[]` supports `unit_price`, `discount_per_unit`, `tax_rate`, `line_total`, `serial_number`, `device_type`, `os_version`, `warranty_status`, `warranty_type`, `warranty_start_date`, `warranty_expiry_date`, `warranty_provider`, `warranty_ref_number`, `existing_issues`, `amc_category`, `audit_device_id`, `name`, `type`, `model_no`, `hsn`, `sku`, `brand`, `purchase_date`, `quantity`, `description`, `images`).
    - `POST /api/v1/quotation/{id}/product` supports `include_in_audit=true` to dual-save the added product into both the quotation and its linked audit.

14. **`PUT /api/v1/quotation/{id}/send`**
    - **Purpose**: Send quotation to customer (`status -> sent`), automatically update linked Lead `status -> proposal`, generate/refresh PDF, and push FCM notification to Customer App.
    - **Body**: `user_id`.

15. **`GET /api/v1/quotation/{id}/messages`** & **`POST /api/v1/quotation/{id}/message`**
    - **Purpose**: View customer messages and send staff replies visible on Web CRM, Customer My Account, and Customer App.
    - **POST Body**: `message`, `sender_type: 'staff'`, `user_id`.

16. **`GET /api/v1/quotation/{id}/pdf`**
    - **Purpose**: Stream/download generated SRB Computers Quotation PDF (`application/pdf`). (`show` and `store` also return `pdf_url`).

17. **`GET /api/v1/quotation/{id}/barcodes`**, **`GET /api/v1/quotation/{id}/barcodes/pdf`**, **`GET /api/v1/quotation/{id}/barcodes/word`**, **`GET /api/v1/quotation/barcodes/{product_id}/download`**
    - **Purpose**: Return barcode list (and single PNG / A4 PDF / A4 Word `.doc` downloads) for all products on a quotation (auto-generates `Code 128` barcodes if quotation is `accepted` or `converted`).
    - **Response Item Fields**: `product_id`, `audit_device_id`, `name`, `brand`, `model`, `serial_number`, `barcode_value`, `barcode_image_url`, `barcode_download_url`, `barcode_type`.

18. **`GET /api/v1/device/scan/{barcode_value}`**
    - **Purpose**: Lookup device by `barcode_value` (or fallback by `serial_number`).
    - **Response `data` Fields**: `barcode_value`, `barcode_image_url`, `product_name`, `brand`, `model`, `device_type`, `serial_number`, `os_version`, `physical_condition`, `installed_software`, `purchase_date`, `existing_issues`, `amc_suggested_price`, `photo_url`, `warranty_status`, `warranty_type`, `warranty_start_date`, `warranty_expiry_date`, `warranty_provider`, `warranty_ref_number`, `audit_id`, `audit_status`, `audit_location`, `field_executive`, `quotation_number`, `quotation_status`, `amc_category`, `amc_status`, `amc_plan_name`, `amc_start_date`, `amc_valid_till`, `lead_number`, `customer_name`, `customer_contact`, `customer_email`, `customer_address`.

---

## 3. Exact Code Changes Needed in `D:\Crackteck\final-crackteck`

### 3.1 `pubspec.yaml`
- Add `mobile_scanner` (camera barcode scanning for `Code 128`).
- Add `path_provider` and `open_filex` if opening authenticated `/quotation/{id}/pdf` downloads natively.

### 3.2 `lib/constants/api_constants.dart`
Add constants:
- `auditAssignments`, `auditAssignmentDetail`, `auditAssignmentCreate`, `auditAssignmentStatus`, `auditSubmit`
- `auditDevices`, `auditDeviceStore`, `auditDeviceItem`
- `devicesWarrantyExpiring`, `devicesWarrantyExpired`
- `quotationFromAudit`, `quotationSend`, `quotationMessages`, `quotationSendMessage`, `quotationPdf`, `quotationBarcodes`
- `deviceScanBarcode`

### 3.3 `lib/services/api_service.dart`
- Add authenticated Audit & AuditDevice CRUD methods (including `http.MultipartRequest` for `POST /audit/{audit_id}/device` when `photo` is attached).
- Update `createQuotation(...)` to accept multi-item `products` lists (`products[$i][...]`) with `unit_price`, `tax_amount`, `discount_amount`, and audit/warranty fields.
- Add `createQuotationFromAudit`, `updateQuotation`, `sendQuotation`, `fetchQuotationMessages`, `sendQuotationMessage`, `fetchQuotationBarcodes`, `scanDeviceBarcode`, `updateLead`, and `assignAudit`.

### 3.4 Field Executive Screens (`lib/screens/Field_executive/...`)
- **`field_executive_home_tab.dart` & `field_executive_work_call.dart`**:
  - Add **Site Audits** card / tab to list `GET /audit-assignments?user_id=<id>`.
  - Add **Scan Barcode** quick action button opening camera scanner + manual serial/barcode input fallback calling `GET /device/scan/{barcode_value}`.
- **New Screens to Add under `lib/screens/Field_executive/`**:
  - `field_executive_audits_screen.dart` — Assigned audits list (`pending`, `in_progress`, `completed`).
  - `field_executive_audit_detail_screen.dart` — Lead/customer info, **Start Audit** button (`PUT /audit-assignment/{id}/status`), added devices list, and **Submit Audit** button (`POST /audit/{id}/submit`).
  - `field_executive_add_audit_device_screen.dart` — Form for Device info + Issues + Suggested AMC Price + Photo + Manufacturer Warranty fields.
  - `field_executive_barcode_scan_screen.dart` — Scanner + full Scanned Device Detail view (device specs, issues, warranty, audit, AMC validity, customer address).

### 3.5 Sales Person Screens & Models (`lib/screens/sales_person/...`, `lib/model/sales_person/...`)
- **`salesperson_leads_screen.dart`**:
  - **Fix Lines 141–152**: Change `'nurtured'` -> `'nurture'` and `'quoted'` -> `'proposal'` so sent-quotation leads don't display as `"New"`. Support filtering all 7 statuses (`new`, `contacted`, `qualified`, `proposal`, `won`, `lost`, `nurture`).
  - Add **Change Status** (`PUT /lead/{id}`) and **Assign Audit** (`POST /audit-assignment`) actions in lead detail modal.
- **`quotation_model.dart`**:
  - Parse `subtotal`, `discount_amount`, `tax_amount`, `total_amount`, `notes`, `terms_conditions`, `audit_assignment_id`, `pdf_url`, `sent_at`, `accepted_at`, `messages`, plus product `serial_number`, `os_version`, `warranty_status`, `existing_issues`, `amc_category`, `barcode_value`, `barcode_image_url`.
- **`sales_new_quotation.dart`**:
  - Add **Load from Completed Audit** picker (`GET /audit-assignments` filtered to `status == 'completed'`) + option to submit via `POST /quotation/from-audit/{audit_id}` or edit prefilled items before saving.
  - Replace single `products[0]` form controllers with a dynamic **Multi-Product List** (supporting `unit_price`, `quantity`, `tax`, `discount`, `serial_number`, `warranty_status`, `existing_issues`, `amc_category`).
  - Fix `totalAmount` calculation (`line 351–353`) so item totals + AMC amount are calculated properly instead of overwriting everything with `amc_plan['total_cost']`.
- **`sales_quatation_tabs_screen.dart`**:
  - **Fix Line 222**: Compare status filter case-insensitively (`x.status.toLowerCase()` vs `_statusFilters.map((s) => s.toLowerCase())`).
  - **Fix Line 1007**: Wire the stubbed `Edit` button to an Edit Quotation screen (`PUT /quotation/{id}`).
  - In `_openViewPopup` (or a dedicated `SalesQuotationDetailScreen`):
    - Add **Send to Customer** button when `status == 'draft'` (`PUT /quotation/{id}/send`).
    - Add **View / Download PDF** button (`GET /quotation/{id}/pdf` / `pdf_url`).
    - Add **Messages Thread + Reply Box** (`GET /quotation/{id}/messages` + `POST /quotation/{id}/message`).
    - Add **Barcodes** section when `status == 'accepted'` or `'converted'` (`GET /quotation/{id}/barcodes`).

### 3.6 Notifications (`lib/services/notification_service.dart`, `lib/screens/notification_center_screen.dart`)
- Handle FCM `type` values `quotation_accepted`, `quotation_rejected`, `quotation_message`, and audit assignment alerts to route directly to the matching Quotation or Audit screen.
