# Crackteck Mobile Apps Flow Alignment & API Guide

This document compares the **current Laravel CRM / Customer Web flow** (`c:\xampp\htdocs\crackteck-2`) with both Flutter repositories:
- **Engineer / Staff App** (`https://github.com/Sshinde77/final-crackteck.git`, local path: `D:\Crackteck\final-crackteck`) — contains **Field Executive (Engineer)**, **Sales Person**, and **Delivery Person** modules.
- **Customer App** (`https://github.com/Sshinde77/customer-crackteck.git`, local path: `D:\Crackteck\customer-crackteck`).

---

## 1. Current End-to-End Business Flow (Backend + CRM)

1. **AMC Inquiry / Lead Creation (`new`)**
   - A lead is created via Customer Website (`FrontendController`), Customer Mobile App (`POST /api/v1/submit-quick-service-request` with `service_type=amc&amc_type=onsite`), Sales Person App (`POST /api/v1/lead`), or CRM Admin.
   - CRM Lead Detail page allows assigning a **Sales Person** / **Status** and assigning a **Field Executive** for a **Site Audit**.

2. **Site Audit Assignment & Device Inspection (`audit_assignments` -> `audit_devices`)**
   - Admin / Sales assigns a Field Executive (`status: pending`) with `scheduled_date`, `location`, `client_contact`, `notes`.
   - Field Executive starts the audit (`status: in_progress`), adds every inspected device (`device_type`, `brand`, `model`, `serial_number`, `os_version`, `purchase_date`, `existing_issues`, `physical_condition`, `installed_software`, `amc_suggested_price`, `photo`) along with **Manufacturer Warranty** details (`warranty_status`, `warranty_type`, `warranty_start_date`, `warranty_expiry_date`, `warranty_provider`, `warranty_ref_number`), and **submits** the audit (`status: completed`).

3. **Quotation Creation & SRB PDF Generation (`quotations`, `quotation_products`, `quotation_amc_details`)**
   - From the completed audit (or manually), Sales/CRM creates a Quotation (`draft`), auto-prefilling all audited devices, existing issues, warranty status, and suggested prices, plus AMC Plan details (`amc_plan_id`, `plan_duration`, `plan_start_date`, `plan_end_date`, `priority_level`, `total_amount`).
   - Adding a product during quotation editing/creation can save into both the quotation and the linked audit.
   - A branded **SRB Computers Quotation PDF** is generated automatically (`quote_document_path`).

4. **Send Quotation to Customer (`sent` -> Lead `proposal`)**
   - Sending the quotation (`PUT /api/v1/quotation/{id}/send` or CRM action) updates:
     - `quotation.status = 'sent'`, sets `sent_at`
     - `lead.status = 'proposal'` (unless already `won` or `lost`)
     - Generates/refreshes the Quotation PDF
     - Sends a Firebase Push Notification (`type: 'quotation_sent'`, `quotation_id`, `quote_number`) + database notification to the Customer.

5. **Customer Review, Chat Messages, PDF Download & Decision**
   - Customer sees the quotation in **Website My Account -> Quotations** and in **Customer Mobile App -> Quotations** (note: `draft` quotations are hidden from customer APIs).
   - Customer and CRM/Sales staff can exchange messages on the quotation (`quotation_messages` table).
   - Customer can download the Quotation PDF (`GET /api/v1/service-request-quotations/{id}/pdf` or `/api/v1/quotation/{id}/pdf`).
   - **If Rejected**:
     - `quotation.status = 'rejected'`, optional rejection reason is appended to `quotation.notes` and saved as a `quotation_messages` entry (`Rejected Reason: ...`), and staff receives an FCM + CRM notification (`quotation_rejected`).
   - **If Approved / Accepted**:
     - `quotation.status = 'accepted'`, sets `accepted_at`.
     - **Barcodes generated** (`Code 128` PNG + `barcode_value` per `QuotationProduct` in `quotation_products`).
     - **Lead auto-updated** to `status = 'won'` and linked to `amc_id`.
     - **AMC auto-created** (`amcs` with `status = 'active'`, `request_source = 'lead_won'`, `amc_type`), plus scheduled periodic visits (`amc_schedule_meetings`) and covered devices (`amc_products`).
     - Staff receives an FCM + CRM notification (`quotation_accepted`).

6. **Barcode Printing & Field Engineer Scanning**
   - Staff can view/download individual device barcodes or A4 PDF / Word barcode sheets from CRM, or fetch barcode metadata via API.
   - Scanning a device barcode (or searching by `serial_number`) via `GET /api/v1/device/scan/{barcode_value}` returns the complete device, audit, existing issues, manufacturer warranty, quotation, AMC plan, and customer address details.

---

## 2. Backend APIs Created / Updated for This Flow

All routes below are inside `routes/api.php` under prefix `/api/v1` and protected by middleware `['throttle:60,1', 'jwt.verify', 'crm.notifications']` (`Authorization: Bearer <token>`).

### A. Site Audit & Device APIs (Field Executive / Sales)

| Method | Endpoint | Controller Method | Purpose | Key Params / Body & Response |
| :--- | :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/audit-assignments` | `AuditAssignmentController@index` | List audit assignments (Field Executive sees only own `field_executive_id`; other staff see all) | Query: `user_id` (required). Returns `data[]` with `lead.customer`, `fieldExecutive`, `assignedBy`, `devices`. |
| `POST` | `/api/v1/audit-assignment` | `AuditAssignmentController@store` | Assign a Field Executive to audit a lead's devices | Body: `user_id`, `lead_id`, `field_executive_id`, `scheduled_date`, `location?`, `client_contact?`, `notes?`. Creates `status: pending`. |
| `GET` | `/api/v1/audit-assignment/{id}` | `AuditAssignmentController@show` | Get single audit assignment with lead, customer & audited devices | Query: `user_id`. Returns `data` with `devices[]`. |
| `PUT` | `/api/v1/audit-assignment/{id}/status` | `AuditAssignmentController@updateStatus` | Update audit progress status | Body: `user_id`, `status` (`pending \| in_progress \| completed`). |
| `POST` | `/api/v1/audit/{id}/submit` | `AuditAssignmentController@submit` | Field Executive submits completed audit report (requires `>= 1` device and assigned `field_executive_id == user_id`) | Body: `user_id`. Sets `status: completed`, `submitted_at: now()`. |
| `GET` | `/api/v1/audit/{audit_id}/devices` | `AuditDeviceController@index` | List all devices recorded in an audit | Query: `user_id`. Returns `data[]`, `total`. |
| `POST` | `/api/v1/audit/{audit_id}/device` | `AuditDeviceController@store` | Add audited device + manufacturer warranty + photo (multipart if `photo` attached) | Body: `user_id`, `device_type` (`PC\|Laptop\|Server\|Printer\|Other`), `brand?`, `model?`, `serial_number?`, `os_version?`, `purchase_date?`, `existing_issues?`, `physical_condition?` (`good\|average\|poor`), `installed_software?`, `amc_suggested_price?`, `photo?` (jpeg/png/jpg <=5MB), `warranty_status?` (`in_warranty\|expired\|unknown`), `warranty_type?` (`onsite\|carry_in\|mail_in\|none`), `warranty_start_date?`, `warranty_expiry_date?`, `warranty_provider?`, `warranty_ref_number?`. |
| `PUT` | `/api/v1/audit/{audit_id}/device/{device_id}` | `AuditDeviceController@update` | Update an audited device | Body: `user_id` + any device/warranty fields above (except `photo`). |
| `DELETE` | `/api/v1/audit/{audit_id}/device/{device_id}` | `AuditDeviceController@destroy` | Delete an audited device | Body/Query: `user_id`. |
| `GET` | `/api/v1/devices/warranty-expiring` | `AuditDeviceController@warrantyExpiring` | List audited devices whose warranty expires within `days` (default `30`) | Query: `days?`. |
| `GET` | `/api/v1/devices/warranty-expired` | `AuditDeviceController@warrantyExpired` | List audited devices with expired warranty | Returns `data[]` with `auditAssignment.lead.customer`. |

### B. Sales Person Quotation, PDF, Messaging & Barcode APIs

| Method | Endpoint | Controller Method | Purpose | Key Params / Body & Response |
| :--- | :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/quotation` | `Api\QuotationController@index` | List quotations for `staff_id = user_id` | Query: `user_id`. Returns `data[]` with `leadDetails`, `products`, `amcDetail`. |
| `POST` | `/api/v1/quotation` | `Api\QuotationController@store` | Create quotation manually (`draft`) & auto-generate PDF | Body: `user_id`, `lead_id`, `quote_date`, `expiry_date`, `audit_assignment_id?`, `discount_amount?`, `tax_amount?`, `terms_conditions?`, `notes?`, `amc_plan_id?`, `plan_start_date?`, `priority_level?`, `additional_notes?`, `products[]` (supports `name`, `type`, `device_type`, `model_no`, `serial_number`, `os_version`, `hsn`, `sku`, `purchase_date`, `brand`, `description`, `existing_issues`, `warranty_status`, `amc_category`, `audit_device_id`, `quantity`, `unit_price`, `images`). Returns `pdf_url`, `data`. |
| `POST` | `/api/v1/quotation/from-audit/{audit_id}` | `Api\QuotationController@createFromAudit` | Create quotation directly from a `completed` audit (auto-copies all `audit_devices` + suggested prices + generates PDF) | Body: `user_id`, `quote_date`, `expiry_date`, `discount_amount?`, `tax_amount?`, `terms_conditions?`, `notes?`. Returns `pdf_url`, `data`. |
| `GET` | `/api/v1/quotation/{id}` | `Api\QuotationController@show` | Get single staff quotation with `products`, `amcDetail`, `leadDetails`, `messages`, `pdf_url` | Query: `user_id`. |
| `PUT` | `/api/v1/quotation/{id}` | `Api\QuotationController@update` | Edit quotation & its product lines | Body: `user_id`, `lead_id`, quote dates, amounts, `products[]`. |
| `PUT` | `/api/v1/quotation/{id}/send` | `Api\QuotationController@send` | Send quotation to customer: `status -> sent`, Lead `status -> proposal`, generates PDF, sends customer FCM push | Body: `user_id`. |
| `GET` | `/api/v1/quotation/{id}/messages` | `Api\QuotationController@messages` | Get full message thread between customer & staff on this quotation | Returns `data[]` of `QuotationMessage`. |
| `POST` | `/api/v1/quotation/{id}/message` | `Api\QuotationController@storeMessage` | Send a staff (or customer) message on the quotation & notify the other party | Body: `message`, `sender_type?` (`staff\|customer`), `user_id` or `customer_id`. |
| `GET` | `/api/v1/quotation/{id}/pdf` | `Api\QuotationController@downloadPdf` | Download generated SRB Quotation PDF binary (`application/pdf`) | Streams/downloads PDF file. |
| `GET` | `/api/v1/quotation/{id}/barcodes` | `Api\QuotationController@barcodes` | List barcodes for all products on a quotation (auto-generates if quotation is `accepted`/`converted`) | Returns `data[]` with `product_id`, `audit_device_id`, `name`, `brand`, `model`, `serial_number`, `barcode_value`, `barcode_image_url`, `barcode_type`. |
| `GET` | `/api/v1/device/scan/{barcode_value}` | `Api\QuotationController@scanBarcode` | Scan barcode (or fallback by `serial_number`) to inspect device + audit + warranty + AMC + customer details | Returns complete device/audit/warranty/AMC/customer payload in `data`. |

### C. Customer App Quotation, AMC & Inquiry APIs (`AllServicesController`)

| Method | Endpoint | Controller Method | Purpose | Key Params / Body & Response |
| :--- | :--- | :--- | :--- | :--- |
| `POST` | `/api/v1/submit-quick-service-request` | `AllServicesController@submitQuickServiceRequest` | Submit AMC request (`service_type=amc`). If `amc_type=onsite`, creates pending `Amc` + scheduled visits + `AmcProduct`s **AND creates a CRM `Lead`** (`requirement_type=amc`). | Body: `role_id=4`, `user_id`, `customer_address_id`, `service_type=amc`, `amc_type=onsite\|remote`, `amc_plan_id`, `additional_notes?`, `products[]`. |
| `GET` | `/api/v1/service-request-quotations` | `AllServicesController@serviceRequestQuotations` | List non-draft quotations belonging to the customer (`QuotationResource`) | Query: `role_id=4`, `user_id`. Note: backend maps `sent` -> `'pending'`, `accepted` -> `'accepted'`, `rejected` -> `'rejected'`, `converted` -> `'converted'`; returns `pdf_url`, `pdf_download_url`, `sent_at`, `accepted_at`, `notes`, `terms_conditions`, `products[]` (including `serial_number`, `os_version`, `existing_issues`, `warranty_status`, `barcode_value`), and `messages[]`. |
| `GET` | `/api/v1/service-request-quotation-details/{id}` | `AllServicesController@serviceRequestQuotationDetails` | Get full quotation details (`leadDetails.customer`, `amcData.amcPlan`, `products`, `messages`) | Query: `role_id=4`, `user_id`. Top-level JSON returns `success`, `pdf_url`, `pdf_download_url`, `data` (the `Quotation` object), `message`. |
| `POST` | `/api/v1/service-request-quotations/{id}/accept` | `AllServicesController@acceptQuotation` | Customer accepts quotation (`sent` or `draft`): generates barcodes, sets Lead to `won`, auto-creates Active AMC + visits + `amc_products`, notifies staff | Query/Body: `role_id=4`, `user_id`, `message?` (optional acceptance note). |
| `POST` | `/api/v1/service-request-quotations/{id}/reject` | `AllServicesController@rejectQuotation` | Customer rejects quotation (`sent` or `draft`), saves reason in `notes` + `quotation_messages`, notifies staff | Query/Body: `role_id=4`, `user_id`, `reason?`, `message?`. |
| `GET` | `/api/v1/service-request-quotations/{id}/messages` | `AllServicesController@quotationMessages` | Fetch customer/staff messages for this quotation | Query: `role_id=4`, `user_id`. Returns `data[]`. |
| `POST` | `/api/v1/service-request-quotations/{id}/message` | `AllServicesController@sendQuotationMessage` | Customer sends a message on quotation (visible in CRM & Sales App) | Body/Query: `role_id=4`, `user_id`, `message`. |
| `GET` | `/api/v1/service-request-quotations/{id}/pdf` | `AllServicesController@downloadQuotationPdf` | Download customer's quotation PDF (verifies `leadDetails.customer_id == user_id`) | Query: `role_id=4`, `user_id`. Returns binary PDF. |
| `GET` | `/api/v1/customer-amcs` | `AllServicesController@customerAmcs` | List customer AMCs with `amcPlan`, `amcProducts`, and `amc_schedule_meetings_count` | Query: `role_id=4`, `user_id`. |
| `GET` | `/api/v1/customer-amc/{id}` | `AllServicesController@customerAmcDetails` | Get single AMC with `amcPlan`, `amcScheduleMeetings`, and `amcProducts` | Query: `role_id=4`, `user_id`. |

*(Note: `Api\QuotationController` also exposes `PUT /api/v1/quotation/{id}/accept` and `PUT /api/v1/quotation/{id}/reject` using `customer_id`, while the Customer App uses the `AllServicesController` `POST /api/v1/service-request-quotations/{id}/accept` and `/reject` routes.)*

---

## 3. Required Changes in Engineer / Staff App (`D:\Crackteck\final-crackteck`)

`final-crackteck` currently has **no Site Audit flow**, **no Barcode Scanning flow**, and an **incomplete single-product draft-only Sales Quotation flow**.

### 3.1 `pubspec.yaml` & `ApiConstants` / `ApiService` (Shared Foundation)
1. **Add Packages** (`D:\Crackteck\final-crackteck\pubspec.yaml`):
   - Add a camera barcode/QR scanner package (e.g., `mobile_scanner`) so Field Executives can scan `Code 128` barcodes generated on approval.
   - Add `path_provider` / `open_filex` (currently only `url_launcher` and `file_picker` are present) if downloading/opening authenticated quotation PDFs directly inside the app rather than opening a public `pdf_url` in browser.
2. **Add Missing Endpoints** (`lib/constants/api_constants.dart`):
   - Audits:
     - `auditAssignments = '$baseUrl/audit-assignments'`
     - `auditAssignmentDetail = '$baseUrl/audit-assignment/{id}'`
     - `auditAssignmentCreate = '$baseUrl/audit-assignment'`
     - `auditAssignmentStatus = '$baseUrl/audit-assignment/{id}/status'`
     - `auditSubmit = '$baseUrl/audit/{id}/submit'`
     - `auditDevices = '$baseUrl/audit/{audit_id}/devices'`
     - `auditDeviceStore = '$baseUrl/audit/{audit_id}/device'`
     - `auditDeviceUpdateDelete = '$baseUrl/audit/{audit_id}/device/{device_id}'`
     - `devicesWarrantyExpiring = '$baseUrl/devices/warranty-expiring'`
     - `devicesWarrantyExpired = '$baseUrl/devices/warranty-expired'`
   - Quotations & Barcodes:
     - `quotationFromAudit = '$baseUrl/quotation/from-audit/{audit_id}'`
     - `quotationSend = '$baseUrl/quotation/{quotation_id}/send'`
     - `quotationMessages = '$baseUrl/quotation/{quotation_id}/messages'`
     - `quotationSendMessage = '$baseUrl/quotation/{quotation_id}/message'`
     - `quotationPdf = '$baseUrl/quotation/{quotation_id}/pdf'`
     - `quotationBarcodes = '$baseUrl/quotation/{quotation_id}/barcodes'`
     - `deviceScanBarcode = '$baseUrl/device/scan/{barcode_value}'`
3. **Add `ApiService` Methods** (`lib/services/api_service.dart`):
   - Methods for all audit, audit-device (including multipart photo upload for `POST /audit/{audit_id}/device`), submit audit, create quotation from audit, update quotation (`PUT /quotation/{id}`), send quotation (`PUT /quotation/{id}/send`), fetch/post quotation messages, download PDF, list quotation barcodes, scan barcode (`GET /device/scan/{barcode_value}`), and update lead status (`PUT /lead/{id}`).

### 3.2 Field Executive (Engineer) Flow Changes
Currently, `FieldExecutiveHomeTab` (`lib/screens/Field_executive/field_executive_home_tab.dart`) and `FieldExecutiveWorkCallScreen` (`lib/screens/Field_executive/field_executive_work_call.dart`) only fetch `/api/v1/service-requests` (`Installations`, `Repairs`, `AMC`, `Quick Service`).

1. **Add "Site Audits" Entry Point & Audit List Screen**:
   - Add an **Audits** stat/action card on `FieldExecutiveHomeTab` (`field_executive_home_tab.dart`) or an **Audits** tab in `FieldExecutiveWorkCallScreen`.
   - Fetch assigned audits via `GET /api/v1/audit-assignments?user_id=<id>`.
   - Show Lead Number, Customer Name, Contact (`client_contact`), Location, Scheduled Date, Device Count, and Audit Status (`pending`, `in_progress`, `completed`).
2. **Add Audit Detail & Device Entry Flow**:
   - Screen for `GET /api/v1/audit-assignment/{id}?user_id=<id>`.
   - Add **Start Audit** button -> `PUT /api/v1/audit-assignment/{id}/status` with `status: 'in_progress'`.
   - **Add / Edit / Delete Device** form wired to `POST /api/v1/audit/{audit_id}/device`, `PUT /api/v1/audit/{audit_id}/device/{device_id}`, `DELETE /api/v1/audit/{audit_id}/device/{device_id}` supporting all backend fields:
     - Core: `device_type` (`PC`, `Laptop`, `Server`, `Printer`, `Other`), `brand`, `model`, `serial_number`, `os_version`, `purchase_date`, `physical_condition` (`good`, `average`, `poor`), `installed_software`, `existing_issues`, `amc_suggested_price`, optional `photo` upload.
     - Manufacturer Warranty section: `warranty_status` (`in_warranty`, `expired`, `unknown`), `warranty_type` (`onsite`, `carry_in`, `mail_in`, `none`), `warranty_start_date`, `warranty_expiry_date`, `warranty_provider`, `warranty_ref_number`.
   - **Submit Audit Report** button (enabled when `devices.isNotEmpty`) -> `POST /api/v1/audit/{id}/submit`.
3. **Add Barcode Scanner & Scanned Device Detail Screen**:
   - Add a **Scan Barcode** button in `FieldExecutiveHomeTab` (and/or inside AMC service visit detail screens).
   - Scan `Code 128` barcode (or allow manual barcode / serial number input fallback) -> call `GET /api/v1/device/scan/{barcode_value}`.
   - Display full returned payload: Device Specs, Serial No, OS, Installed Software, Existing Issues, Device Photo, Manufacturer Warranty Status/Dates/Provider, Linked Audit info, Quotation/AMC Plan status & validity, and Customer Contact/Address.

### 3.3 Sales Person Flow Changes
1. **Fix Lead Status Mapping & Add Audit Assignment / Status Update** (`lib/screens/sales_person/salesperson_leads_screen.dart` & `lib/model/sales_person/lead_model.dart`):
   - **Bug Fix**: Lines 141–152 of `salesperson_leads_screen.dart` currently check `'nurtured'` and `'quoted'` instead of backend's actual enum values `'proposal'` (set automatically when quotation is sent) and `'nurture'`. Because of that mismatch, leads in `proposal` or `nurture` fall into the `else` branch and show as **`New`**. Update mapping and filters to match all 7 backend statuses: `new`, `contacted`, `qualified`, `proposal`, `won`, `lost`, `nurture`.
   - Add **Change Lead Status** action (`PUT /api/v1/lead/{id}`).
   - Add **Assign Site Audit** action (`POST /api/v1/audit-assignment`) from a Lead detail modal so Sales Person can assign a Field Executive, or at minimum show linked Audit status (`pending` / `in_progress` / `completed`) & AMC link (`amc_id`).
2. **Fix Quotation List & Model** (`lib/model/sales_person/quotation_model.dart` & `lib/screens/sales_person/sales_quatation_tabs_screen.dart`):
   - **Bug Fix**: `_statusFilters` in `sales_quatation_tabs_screen.dart` (line 222) compares capitalized filter labels (`"Draft"`, `"Sent"`, `"Accepted"`, `"Rejected"`) case-sensitively against lowercase backend `status` (`"draft"`, `"sent"`, `"accepted"`, `"rejected"`, `"converted"`), so status filtering fails. Normalize both sides to `.toLowerCase()`.
   - Update `QuotationModel` and `QuotationProductModel` to parse `subtotal`, `discount_amount`, `tax_amount`, `total_amount`, `notes`, `terms_conditions`, `audit_assignment_id`, `pdf_url`, `sent_at`, `accepted_at`, `messages`, `serial_number`, `warranty_status`, `existing_issues`, `amc_category`, `barcode_value`, and `barcode_image_url`.
   - Currently `_QuotationCard`'s `Edit` button (`line 1007`) only shows a snackbar stub `_snack("Edit ${item.quotationId}")`. Wire it to an **Edit Quotation** screen (`PUT /api/v1/quotation/{id}`).
   - In `_openViewPopup` / Quotation Detail screen, add:
     - **Send to Customer** button (for `draft` quotations) -> calls `PUT /api/v1/quotation/{id}/send` (which changes Lead to `proposal`, generates PDF, and notifies Customer).
     - **View / Download PDF** button -> opens `pdf_url` or downloads `/api/v1/quotation/{id}/pdf`.
     - **Customer Messages Thread** -> `GET /api/v1/quotation/{id}/messages` + reply box calling `POST /api/v1/quotation/{id}/message`.
     - **Barcodes Tab / Sheet** (when `accepted` / `converted`) -> `GET /api/v1/quotation/{id}/barcodes` showing `barcode_value` & `barcode_image_url` for each device.
3. **Update Create Quotation Flow** (`lib/screens/sales_person/sales_new_quotation.dart`):
   - Add **"Create from Completed Audit"** mode: fetch completed audits via `GET /api/v1/audit-assignments`, let Sales Person pick an audit, prefill all audited devices + warranty + suggested prices, or call `POST /api/v1/quotation/from-audit/{audit_id}`.
   - Support **multiple product rows** (currently hardcoded to a single `products[0]`), plus **Unit Price, Discount, Tax, Serial Number, Device Type, OS Version, Warranty Status, Existing Issues, and AMC Category**.
   - Fix AMC amount / Grand Total calculation: `sales_new_quotation.dart` currently sends `total_amount` from `selectedPlan['total_cost']` alone (`line 351–353`), ignoring item totals. Update `ApiService.createQuotation` so it submits `unit_price`, `tax_amount`, `discount_amount`, and multi-item `products[i][...]` arrays cleanly.
4. **Notification Deep-Linking** (`lib/services/notification_service.dart` & `lib/screens/notification_center_screen.dart`):
   - Handle `type: 'quotation_accepted'` and `'quotation_rejected'` (and message notifications) from FCM payloads to navigate straight to the relevant quotation detail view.

---

## 4. Required Changes in Customer App (`D:\Crackteck\customer-crackteck`)

`customer-crackteck` already has `QuotationScreen` (`lib/screens/quotation_screen.dart`), `QuotationDetailScreen` (`lib/screens/quotation_detail_screen.dart`), and `MyAmcServicesScreen` / `MyAmcServiceDetailScreen`, so the updates here are targeted fixes and feature completions.

### 4.1 `lib/constants/api_constants.dart` & `lib/services/api_service.dart`
1. **Fix Bug in `quotation_reject` URL** (`lib/constants/api_constants.dart` line 97):
   - Currently: `'$baseUrl/service-request-quotations{id}/reject'` (missing `/` before `{id}`; works only due to helper fallback in `_resolveQuotationActionEndpoint`). Change to `'$baseUrl/service-request-quotations/{id}/reject'`.
2. **Add Missing Quotation Endpoints** (`lib/constants/api_constants.dart`):
   - `quotation_messages = '$baseUrl/service-request-quotations/{id}/messages'`
   - `quotation_send_message = '$baseUrl/service-request-quotations/{id}/message'`
   - `quotation_pdf = '$baseUrl/service-request-quotations/{id}/pdf'`
3. **Fix `getQuotationDetail()` Dropping Top-Level Fields** (`lib/services/api_service.dart` lines 1681–1734):
   - Backend `GET /api/v1/service-request-quotation-details/{id}` returns `pdf_url` and `pdf_download_url` at the **root** of `jsonResponse`, while `data` contains the `Quotation` model. Currently `getQuotationDetail()` returns only `detail` (`jsonResponse['data']`), so `pdf_url` and `pdf_download_url` are lost unless merged into `detail`:
     - Copy `jsonResponse['pdf_url']` and `jsonResponse['pdf_download_url']` into `detail` before returning.
4. **Update `acceptQuotation()` & `rejectQuotation()` Payloads** (`lib/services/api_service.dart` lines 1754–1803):
   - Currently `_submitQuotationAction` always sends an empty `body: {}`. Update it to accept optional `message` (for accept) and `reason` / `message` (for reject) in the POST body (`{'message': ..., 'reason': ...}`).
5. **Add Message & PDF Methods in `ApiService`**:
   - `getQuotationMessages({required int quotationId, required int roleId, required int userId})` -> `GET /api/v1/service-request-quotations/{id}/messages`
   - `sendQuotationMessage({required int quotationId, required int roleId, required int userId, required String message})` -> `POST /api/v1/service-request-quotations/{id}/message`
   - Authenticated PDF downloader helper for `GET /api/v1/service-request-quotations/{id}/pdf?role_id=4&user_id=...` (or opening `pdf_url` via `url_launcher`).
6. **Fix Hardcoded Legacy Domain**:
   - `lib/screens/amc_plan_detail_screen.dart` line 29 still hardcodes `_siteBaseUrl = 'https://crackteck.co.in/'` and `lib/screens/service_request_screen.dart` line 71 hardcodes `https://crackteck.co.in/...`. Switch both to `ApiConstants.siteUrl` (`https://srbcomputers.co.in`).

### 4.2 `lib/screens/quotation_screen.dart` & `lib/screens/quotation_detail_screen.dart`
1. **Fix Status Badges & Final-Decision Check**:
   - Backend `QuotationResource` (list) returns statuses `pending` (mapped from `sent`), `accepted`, `rejected`, `converted`.
   - `serviceRequestQuotationDetails` (detail) returns the raw DB status (`sent`, `accepted`, `rejected`, `converted`).
   - Update `_statusColor()` in both `quotation_screen.dart` and `quotation_detail_screen.dart` to recognize `'sent'` (amber/orange `'Pending Approval'`), `'accepted'` / `'approved'` (green), `'converted'` (teal/green), and `'rejected'` (red).
   - Update `_isFinalDecisionStatus` in `quotation_detail_screen.dart` (line 455) to treat `'accepted'`, `'approved'`, `'rejected'`, and `'converted'` as final (hide Approve/Reject buttons), while keeping them visible for `'pending'` and `'sent'`.
2. **Display Missing Fields in `QuotationDetailScreen`**:
   - Extend `QuotationDetailData` & `QuotationProductLine` in `quotation_detail_screen.dart` to parse & show:
     - `pdfUrl`, `pdfDownloadUrl`, `notes`, `termsConditions`, `messages[]`
     - Product fields: `serialNumber`, `osVersion`, `warrantyStatus`, `existingIssues`, `amcCategory`, `barcodeValue`, `barcodeImageUrl`.
   - Render the **Price Summary** card (`subtotal`, `discountAmount`, `taxAmount`, `totalAmount`) and `notes` / `termsConditions` (currently parsed in `QuotationDetailData` lines 774–777, but **never rendered** in `build()`).
3. **Add PDF Download Button**:
   - Add a **Download PDF** button in the AppBar or Header card of `QuotationDetailScreen` (and optionally on `_QuotationCard` in `quotation_screen.dart`).
   - Use `pdf_download_url` (with JWT header + `role_id=4&user_id=...` downloaded via `http` + `path_provider`) or open `pdf_url` cleanly.
4. **Add Rejection Reason Dialog & Acceptance Note**:
   - When user taps **Reject**, show a dialog with an optional/recommended text field for **Rejection Reason** (`reason`) instead of immediately firing an empty POST.
   - Optionally allow an approval note (`message`) when tapping **Approve**.
5. **Add Quotation Discussion / Messages Section**:
   - Add a **Messages** section inside `QuotationDetailScreen` that renders `messages` (`sender_type`, `sender_name`, `message`, `created_at`) and lets the customer send a reply (`POST /api/v1/service-request-quotations/{id}/message`), which immediately appears on CRM `view-quotation/{id}` as well.
6. **Show Generated Device Barcodes After Approval**:
   - When `quotation.status` is `accepted` or `converted`, display each product's `barcode_value` and `barcode_image_url` inside `_ProductCard` so the customer can also view their asset tags.

### 4.3 `lib/models/customer_amc_model.dart` & `lib/screens/my_amc_service_detail_screen.dart`
1. **Parse & Display `amc_products`**:
   - Backend `GET /api/v1/customer-amcs` and `GET /api/v1/customer-amc/{id}` already return `amc_products`.
   - `CustomerAmc` (`lib/models/customer_amc_model.dart`) currently ignores `amc_products`. Add an `AmcProductItem` list (`name`, `type`, `model_no`, `mac_address` / serial no, `brand`, `purchase_date`, `description`, `images`) and render a **Covered Devices** section in `MyAmcServiceDetailScreen`.
2. **Show Scheduled Upcoming AMC Visits**:
   - Currently `MyAmcServiceDetailScreen` (`line 581`) filters and displays **only completed meetings** (`Only meetings with status completed are shown here`). Since approved quotations automatically generate scheduled future visits (`status: scheduled`), show both **Upcoming Scheduled Visits** and **Completed Visits** so the customer sees their active AMC schedule created upon quotation approval.

### 4.4 Onsite AMC Request Flow (`lib/screens/service_request_screen.dart` & `lib/screens/amc_plan_detail_screen.dart`)
- Currently, selecting **Offline AMC** (`amc_type: 'onsite'`) already skips payment (`_shouldSkipPaymentForAmc`) and calls `POST /api/v1/submit-quick-service-request`, which creates a pending `Amc` AND a CRM `Lead` (`requirement_type: 'amc'`).
- Improvements needed to match the smooth CRM / Website flow:
  - Pass `additional_notes` (e.g. `preferred_start_date`, `estimated_device_count`, and selected `amc_plan_id` JSON/notes) so CRM & `QuotationWorkflowService::createAmcFromAcceptedQuotation` can auto-select the requested plan and start date.
  - Note on UX: `service_request_screen.dart` currently requires attaching at least 1 product photo (`selectedImages.isNotEmpty`) before submitting an Onsite AMC inquiry, whereas on the website an engineer visits first to audit devices. Consider making device photos/list optional for `onsite` AMC inquiries (or clearly labelling it as an "Audit Request").

### 4.5 Customer Notifications (`lib/screens/notification.dart` & FCM Handler)
- Handle incoming FCM / notification payloads with `category == 'quotation'` or `type == 'quotation_sent'` / `'quotation_message'` and navigate directly to `QuotationDetailScreen(quotationId: int.parse(data['quotation_id']))`.

---

## 5. Recommended Implementation Sequence

1. **Customer App Quick Fixes & Quotation Completion** (backend APIs are 100% ready):
   - Fix `ApiConstants.quotation_reject` slash, merge `pdf_url`/`pdf_download_url` in `getQuotationDetail()`, add `Download PDF`, `Reject Reason`, `Messages` thread, pricing summary, `sent`/`converted` status handling, and `amc_products` + scheduled visits in `MyAmcServiceDetailScreen`.
2. **Engineer App — Sales Person Quotation & Lead Sync**:
   - Fix `proposal`/`nurture` lead status mapping and lowercase quotation status filter; add **Create Quotation from Audit**, **Edit Quotation**, **Send to Customer**, **Messages**, **PDF view**, and **Barcodes list**.
3. **Engineer App — Field Executive Site Audit & Barcode Scanner**:
   - Add `mobile_scanner` dependency, build **Audit Assignments List -> Audit Detail -> Add/Edit Audit Device (with Warranty) -> Submit Audit**, and add the **Scan Barcode** screen calling `GET /api/v1/device/scan/{barcode_value}`.
