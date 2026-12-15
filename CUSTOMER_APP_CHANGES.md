# Customer App (`customer-crackteck`) — Required Flow & API Changes

- **Repository**: `https://github.com/Sshinde77/customer-crackteck.git`
- **Local Code Path**: `D:\Crackteck\customer-crackteck`
- **Backend Base URL**: `/api/v1` (`Authorization: Bearer <token>`, `jwt.verify` middleware, `role_id = 4`)

---

## 1. Where the Customer App Breaks vs Current Backend Flow

| Stage in Current Backend Flow | Current State in `customer-crackteck` | Required Change |
| :--- | :--- | :--- |
| **1. Onsite AMC Inquiry** | `service_request_screen.dart` calls `submitQuickServiceRequest` (`amc_type=onsite`), which already skips payment and creates a pending `Amc` + CRM `Lead`. However, it requires $\ge 1$ product photo upfront and does not pass `additional_notes` (plan/start-date preferences). | Pass `additional_notes` to prefill CRM quotation plan details; optionally relax mandatory product photo requirement when `amc_type == 'onsite'` since an engineer visits for audit. |
| **2. Quotation List & Statuses** | `quotation_screen.dart` only styles `approved`/`rejected`/`pending`. Backend detail returns `sent` / `accepted` / `converted` / `rejected`. | Support `sent` (`Pending Approval`), `pending`, `accepted`/`approved`, `converted`, and `rejected` in badges and button visibility. |
| **3. Quotation Detail & Pricing** | `api_service.dart` (`getQuotationDetail`) returns only `jsonResponse['data']`, dropping root-level `pdf_url` & `pdf_download_url`. `QuotationDetailScreen` also never renders pricing totals (`subtotal`, `discountAmount`, `taxAmount`, `totalAmount`), `notes`, `terms_conditions`, warranty, or issues. | Merge `pdf_url` & `pdf_download_url` into returned map; parse and render full Price Summary, Notes/Terms, Warranty, Serial No, and Existing Issues per device. |
| **4. Quotation PDF Download** | No **Download PDF** button or API call exists in `QuotationDetailScreen` or `QuotationScreen`. | Add PDF download button using `GET /service-request-quotations/{id}/pdf` (or `pdf_url` via `url_launcher`). |
| **5. Reject Reason & Accept Note** | `quotation_reject` in `api_constants.dart` has typo `service-request-quotations{id}/reject` (missing `/`). `_submitQuotationAction` always sends empty `body: {}`. | Fix URL typo; add a **Rejection Reason** dialog (`reason`) when rejecting and optional approval `message` when accepting. |
| **6. Quotation Messages (Chat)** | Customer App has **no message thread or reply input**, even though Web My Account & CRM `view-quotation/{id}` share live `quotation_messages`. | Add Messages thread + send reply UI wired to `GET/POST /service-request-quotations/{id}/messages` & `/message`. |
| **7. Post-Approval Barcodes & Active AMC** | `QuotationDetailScreen` does not show generated `barcode_value`/`barcode_image_url` after approval. `CustomerAmc` ignores `amc_products` and `MyAmcServiceDetailScreen` hides `scheduled` visits (`Only meetings with status completed are shown here`). | Show device barcodes on accepted quotations; parse `amc_products` and display both **Covered Devices** and **Upcoming Scheduled Visits** in `MyAmcServiceDetailScreen`. |
| **8. Domain Cleanup & Push Routing** | `amc_plan_detail_screen.dart` and `service_request_screen.dart` still hardcode `https://crackteck.co.in/`. | Switch hardcoded URLs to `ApiConstants.siteUrl` (`https://srbcomputers.co.in`) and route quotation push notifications to `QuotationDetailScreen`. |

---

## 2. Backend APIs Available for Customer App (`AllServicesController`)

All routes are under `/api/v1` and require JWT + `role_id=4` + `user_id=<customer_id>`:

1. **`POST /api/v1/submit-quick-service-request`**
   - **Purpose**: Submit AMC request (`service_type: 'amc'`, `amc_type: 'onsite' | 'remote'`). When `amc_type == 'onsite'`, backend **no longer requires product images or creates a premature pending AMC** — it creates a CRM `Lead` (`requirement_type: 'amc'`, `status: 'new'`) with structured `notes` JSON (matching Website onsite AMC) and returns `{ success: true, lead, quick_service_request }`. Active `Amc` + scheduled visits + `AmcProduct`s are created later upon quotation approval.

2. **`GET /api/v1/service-request-quotations?role_id=4&user_id={customer_id}`**
   - **Purpose**: List all non-draft quotations belonging to the customer (`QuotationResource`).
   - **Returned Fields**: `id`, `quote_id`, `lead_id`, `lead_number`, `customer_name`, `phone`, `email`, `quote_number`, `quote_date`, `expiry_date`, `sent_at`, `accepted_at`, `total_items`, `subtotal`, `discount_amount`, `tax_amount`, `total_amount`, `notes`, `terms_conditions`, `pdf_url`, `pdf_download_url`, `status` (`sent` -> `'pending'`, `accepted`, `rejected`, `converted`), `products[]` (includes `serial_number`, `os_version`, `existing_issues`, `warranty_status`, `tax_rate`, `unit_price`, `line_total`, `barcode_value`), and `messages[]`.

3. **`GET /api/v1/service-request-quotation-details/{id}?role_id=4&user_id={customer_id}`**
   - **Purpose**: Fetch single quotation details.
   - **Returned Root JSON**:
     - `success`: `true`
     - `pdf_url`: public URL to generated SRB Quotation PDF
     - `pdf_download_url`: authenticated API download URL
     - `data`: full `Quotation` model with `leadDetails.customer`, `amcData.amcPlan`, `products[]` (including `barcode_value`, `barcode_image_url`, `warranty_status`, `existing_issues`, `serial_number`), and `messages[]`.

4. **`POST /api/v1/service-request-quotations/{id}/accept`**
   - **Query/Body**: `role_id=4`, `user_id={customer_id}`, `message?` (optional note).
   - **Side Effects on Backend**: Updates quotation to `accepted`, generates `Code 128` barcodes for every product, updates Lead to `won`, auto-creates an **Active AMC** (`request_source = 'lead_won'`) + scheduled `amc_schedule_meetings` + `amc_products`, and notifies Sales/CRM staff.

5. **`POST /api/v1/service-request-quotations/{id}/reject`**
   - **Query/Body**: `role_id=4`, `user_id={customer_id}`, `reason?`, `message?`.
   - **Side Effects on Backend**: Updates quotation to `rejected`, saves reason in `quotation.notes` + `quotation_messages` (`Rejected Reason: ...`), and notifies staff.

6. **`GET /api/v1/service-request-quotations/{id}/messages?role_id=4&user_id={customer_id}`**
   - **Purpose**: List conversation messages (`id`, `sender_type`, `sender_name`, `message`, `created_at`).

7. **`POST /api/v1/service-request-quotations/{id}/message`**
   - **Body/Query**: `role_id=4`, `user_id={customer_id}`, `message`.
   - **Purpose**: Post customer message visible on CRM (`view-quotation/{id}`) and Sales App, and trigger staff notification.

8. **`GET /api/v1/service-request-quotations/{id}/pdf?role_id=4&user_id={customer_id}`**
   - **Purpose**: Download the generated SRB Quotation PDF (`application/pdf`).

9. **`GET /api/v1/customer-amcs?role_id=4&user_id={customer_id}`** & **`GET /api/v1/customer-amc/{id}?role_id=4&user_id={customer_id}`**
   - **Purpose**: List customer AMCs and full AMC details including `amcPlan`, `amcScheduleMeetings`, and `amcProducts`.

---

## 3. Exact Code Changes Needed in `D:\Crackteck\customer-crackteck`

### 3.1 `lib/constants/api_constants.dart`
- **Fix Line 97**:
  ```dart
  static const String quotation_reject = '$baseUrl/service-request-quotations/{id}/reject';
  ```
- **Add Missing Constants**:
  ```dart
  static const String quotation_messages = '$baseUrl/service-request-quotations/{id}/messages';
  static const String quotation_send_message = '$baseUrl/service-request-quotations/{id}/message';
  static const String quotation_pdf = '$baseUrl/service-request-quotations/{id}/pdf';
  ```

### 3.2 `lib/services/api_service.dart`
- **`getQuotationDetail(...)` (Lines 1717–1735)**:
  - Merge root-level `jsonResponse['pdf_url']` and `jsonResponse['pdf_download_url']` into `detail` so `QuotationDetailScreen` receives them.
- **`acceptQuotation(...)`, `rejectQuotation(...)`, `_submitQuotationAction(...)` (Lines 1754–1803)**:
  - Add optional `String? message` and `String? reason` parameters and forward them in `_performAuthenticatedPost(url, body: payload)` instead of always sending `body: {}`.
- **Add New Methods**:
  - `getQuotationMessages({required int quotationId, required int roleId, required int userId})` -> `GET /service-request-quotations/{id}/messages`
  - `sendQuotationMessage({required int quotationId, required int roleId, required int userId, required String message})` -> `POST /service-request-quotations/{id}/message`
  - `downloadQuotationPdfBytes` / file saver using `path_provider` for `GET /service-request-quotations/{id}/pdf?role_id=4&user_id=...` with Bearer token (or launch `pdf_url` cleanly).

### 3.3 `lib/screens/quotation_screen.dart`
- **`_statusColor()` (Lines 412–423)**: Support `'sent'`, `'accepted'`, `'approved'`, `'converted'`, and `'rejected'` (show `'sent'` / `'pending'` cleanly as Pending Approval).
- **`QuotationItem.fromJson`**: Ensure `pdfUrl` / `pdfDownloadUrl` / `notes` can be parsed if adding a quick PDF download button on list cards too.

### 3.4 `lib/screens/quotation_detail_screen.dart`
- **Status Logic**:
  - Update `_statusColor()` for `'sent'`, `'accepted'`, `'converted'`, `'rejected'`.
  - Update `_isFinalDecisionStatus()` (Line 455) to return `true` for `'accepted'`, `'approved'`, `'rejected'`, and `'converted'` (and `false` for `'sent'` and `'pending'`).
- **Model Extensions (`QuotationDetailData`, `QuotationProductLine`, plus new `QuotationMessageItem`)**:
  - Add `pdfUrl`, `pdfDownloadUrl`, `notes`, `termsConditions`, `messages` to `QuotationDetailData`.
  - Add `serialNumber`, `osVersion`, `warrantyStatus`, `existingIssues`, `amcCategory`, `barcodeValue`, `barcodeImageUrl` to `QuotationProductLine`.
- **UI Additions**:
  - **Download PDF Button**: In AppBar or Header section (`GET /service-request-quotations/{id}/pdf` or `pdfUrl`).
  - **Price Summary Card**: Render `subtotal`, `discountAmount`, `taxAmount`, `totalAmount` (already parsed on lines 774–777 but never shown in `build()`).
  - **Notes & Terms Section**: Show `notes` and `termsConditions` when non-empty.
  - **Device Audit/Warranty Details & Barcodes**: Show `serialNumber`, `warrantyStatus`, `existingIssues`, pricing (`unitPrice`, `taxRate`, `lineTotal`) inside `_ProductCard`, plus `barcodeValue` & barcode image once status is `accepted` or `converted`.
  - **Reject Reason Dialog & Approve Confirmation**: Prompt for optional/required rejection `reason` on Reject tap and optional `message` on Approve tap.
  - **Quotation Messages Section**: Display message thread (`messages`) + text field & Send button calling `sendQuotationMessage(...)` with instant refresh.

### 3.5 `lib/models/customer_amc_model.dart` & `lib/screens/my_amc_service_detail_screen.dart`
- **`CustomerAmc`** (`customer_amc_model.dart`):
  - Parse `amc_products` returned by `/customer-amcs` and `/customer-amc/{id}` into a `List<CustomerAmcProduct>` (`name`, `type`, `modelNo`, `macAddress` / serial, `brand`, `purchaseDate`, `description`, `images`).
- **`MyAmcServiceDetailScreen`** (`my_amc_service_detail_screen.dart`):
  - Add a **Covered Devices** card displaying `amc.amcProducts`.
  - Add an **Upcoming Scheduled Visits** section (`status == 'scheduled'`) alongside Completed Meetings (currently line 581 restricts display to completed visits only, hiding visits auto-generated on quotation approval).

### 3.6 `lib/screens/amc_plan_detail_screen.dart`, `lib/screens/service_request_screen.dart` & Notifications
- Replace hardcoded `'https://crackteck.co.in/...'` (`amc_plan_detail_screen.dart` line 29 & `service_request_screen.dart` line 71) with `ApiConstants.siteUrl`.
- In `service_request_screen.dart`, send `additional_notes` with onsite AMC inquiries and review whether product images should be optional when `amc_type == 'onsite'`.
- In `lib/screens/notification.dart` and FCM tap handler, detect quotation notifications (`quotation_sent`, `quotation_message`, `quotation_id`) and navigate directly to `QuotationDetailScreen(quotationId: ...)`.
