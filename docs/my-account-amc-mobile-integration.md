# My Account AMC – Mobile Integration Handoff

## 1. Scope

This document covers only the customer AMC list and AMC detail pages:

```text
https://srbcomputers.co.in/website/my-account-amc
https://srbcomputers.co.in/website/my-account-amc/{id}
```

The website implementation is Laravel server-rendered. The mobile app should
recreate the same two screens using the existing AMC APIs and the response
expansion described below.

> The live URL was not reachable through the available web inspection tool.
> The page behaviour documented here was verified from the repository routes,
> controllers, Blade views, models, and API controllers.

## 2. Website routes

All website routes are under the `/website` prefix.

| Purpose | Method | URL | Laravel action |
|---|---:|---|---|
| AMC list | GET | `/website/my-account-amc` | `MyAccountController@amcServices` |
| AMC detail | GET | `/website/my-account-amc/{id}` | `MyAccountController@viewAmcService` |

The requested URL ending in `/6` is the detail page for AMC record ID `6`.

## 3. Authentication and ownership

### Website

Both pages require the `customer_web` guard.

- Unauthenticated users are redirected back and shown the login modal.
- The AMC list is filtered using the authenticated customer ID.
- The detail page loads an AMC only when both the AMC ID and customer ID match.
- An AMC belonging to another customer is treated as not found.

### Mobile

The mobile API is protected by the `jwt.verify` middleware group. Send:

```http
Authorization: Bearer {token}
Accept: application/json
```

The current API also requires `role_id=4` and `user_id={customerId}`. The
backend should verify that `user_id` matches the authenticated JWT customer, or
derive the customer ID directly from the token.

## 4. AMC list page

Website route:

```http
GET /website/my-account-amc
```

Controller: `MyAccountController@amcServices`

The controller loads AMC records using:

- `customer_id = authenticated customer`
- `amc_plan_id IS NOT NULL`
- newest records first
- `amcPlan` relationship
- `customer` relationship
- count of `amcProducts`

### List fields shown in the website

| UI field | Source/calculation |
|---|---|
| Service ID | `amcs.request_id` |
| Products | `amc_products_count` + `Product(s)` |
| Plan name | `amcPlan.plan_name` |
| Start date | `amcs.created_at`, formatted `d M Y` |
| End date | `created_at + amcPlan.duration` months |
| Status | `amcs.status` |
| Action | Navigate to `/website/my-account-amc/{amc.id}` |

Possible status values in the UI include active, inactive, expired, and
cancelled. If no AMC records exist, the website shows an empty state with a
link to the onsite AMC request page.

## 5. AMC detail page

Website route:

```http
GET /website/my-account-amc/{id}
```

Controller: `MyAccountController@viewAmcService`

The controller authorizes the record using:

```text
amcs.id = {id}
amcs.customer_id = authenticated_customer_id
```

The page loads these relationships:

- `amcPlan`
- `customer`
- `customer.companyDetails`
- `customer.branches`
- `amcProducts`
- `amcScheduleMeetings`
- `amcScheduleMeetings.activeAssignment.engineer`
- `amcScheduleMeetings.activeAssignment.transferredTo`
- `amcScheduleMeetings.remoteSupportJob.engineer`
- `amcScheduleMeetings.serviceRequest`

### 5.1 Service header

- Service ID: `request_id`
- Created date: `created_at`, formatted `d M Y, h:i A`
- AMC status badge
- Back-to-AMC-list action

### 5.2 Customer information

- First name and last name
- Email
- Phone
- Date of birth
- Company name, when available
- Company address, when available
- GST number, when available

### 5.3 AMC plan details

- Plan name: `amcPlan.plan_name`
- Start date: AMC `startDate` accessor, based on `created_at`
- Plan type: static label `AMC Service`
- Priority label: static label `Normal`
- Duration: `amcPlan.duration`
- End date: AMC `endDate` accessor, based on `created_at + duration months`
- Total visits: `amcPlan.total_visits`
- Total amount: `amcPlan.total_cost`

### 5.4 Service locations

If branches exist, the page displays every customer branch:

- Branch name
- Address line 1 and address line 2
- City, state, pincode, and country

### 5.5 AMC products

The page displays an AMC product table containing:

- Product name
- Device type
- Brand
- Model number
- Serial number / MAC address
- SKU
- HSN
- Purchase date

If no products exist, it displays `No products added`.

Barcode scanning and product-ticket actions are intentionally excluded from
this mobile scope.

### 5.6 Service history

When scheduled meetings exist, the page displays:

- Engineer name
- Assigned date/time
- Scheduled visit date
- Meeting status
- Completed date/time
- Engineer acceptance state
- Remote support status
- Remarks or remote-support notes
- Related service report link when the meeting is completed

Engineer name is selected from the active assignment first, otherwise from the
remote support job.

### 5.7 Additional notes

The page displays `additional_notes` only when the value exists.

## 6. Existing mobile APIs

API prefix: `/api/v1`

### 6.1 AMC list API

```http
GET /api/v1/customer-amcs?role_id=4&user_id={customerId}
```

Controller: `AllServicesController@customerAmcs`

Required parameters:

| Parameter | Type | Required | Rule |
|---|---|---:|---|
| `role_id` | integer | yes | Must be `4` |
| `user_id` | integer | yes | Must exist in `customers.id` |

Current response includes:

- AMC records
- `amcPlan`
- `amcProducts`
- `amc_schedule_meetings_count`

The current endpoint does not explicitly apply the website’s
`amc_plan_id IS NOT NULL` filter. Add that filter if the mobile list must match
the website exactly.

The current endpoint also trusts the submitted `user_id` for filtering. This
must be checked against the authenticated JWT customer.

### 6.2 AMC detail API

```http
GET /api/v1/customer-amc/{amcId}?role_id=4&user_id={customerId}
```

Controller: `AllServicesController@customerAmcDetails`

Current eager-loaded relationships:

- `amcPlan`
- `amcScheduleMeetings`
- `amcProducts`

This is enough for a basic AMC detail screen, but not full website parity
because customer company details, branches, engineer assignments, remote
support jobs, and related service requests are not currently loaded by this API.

## 7. Recommended mobile response

The existing endpoints can be extended without changing their route names.

### AMC list item

Recommended normalized fields:

```json
{
  "id": 6,
  "request_id": "AMC-00006",
  "status": "active",
  "created_at": "2026-01-15T10:30:00Z",
  "start_date": "15 Jan 2026",
  "end_date": "15 Jan 2027",
  "products_count": 2,
  "amc_plan": {
    "id": 1,
    "plan_name": "Annual AMC",
    "duration": 12,
    "total_visits": 4,
    "total_cost": 5000
  }
}
```

### AMC detail item

The detail endpoint should return the AMC plus:

```json
{
  "customer": {},
  "company_details": {},
  "branches": [],
  "amc_plan": {},
  "products": [],
  "schedule_meetings": [],
  "additional_notes": null,
  "start_date": "15 Jan 2026",
  "end_date": "15 Jan 2027"
}
```

Each product should expose normalized fields such as `name`, `device_type`,
`brand`, `model_no`, `serial_number`, `sku`, `hsn`, `purchase_date`, and
`status`.

Each service-history item should expose `scheduled_at`, `assigned_at`,
`completed_at`, `status`, `engineer`, `remote_support_status`, `remarks`, and
`service_request_id`.

## 8. Mobile screen flow

### AMC list screen

1. Authenticate the customer and store the JWT securely.
2. Call `GET /api/v1/customer-amcs`.
3. Display service ID, plan name, product count, dates, and status.
4. Tapping an AMC opens the detail screen using its AMC `id`.
5. Display an empty state when the response has no AMC records.

### AMC detail screen

1. Call `GET /api/v1/customer-amc/{id}`.
2. Display the service header.
3. Display customer and company information when returned.
4. Display plan details and calculated dates.
5. Display all service locations.
6. Display AMC products.
7. Display service history and visit status.
8. Display additional notes when present.
9. Do not display barcode scanning or ticket creation controls.

## 9. Backend changes needed for full parity

1. Derive the customer ID from the JWT, or verify the submitted `user_id` against
   the JWT customer.
2. Add `whereNotNull('amc_plan_id')` to the list API if exact website parity is
   required.
3. Extend detail API eager loading with customer/company/branch relationships,
   active assignment relationships, remote support relationships, and the
   related service request.
4. Return normalized `start_date` and `end_date` values.
5. Return normalized product `device_type` values.
6. Return stable status values so the mobile app does not depend on website CSS
   classes or display text.

## 10. Error handling

| HTTP | Situation | Mobile action |
|---:|---|---|
| 401 | Missing or expired JWT | Refresh token or open login |
| 404 | AMC does not exist or is not owned by customer | Show AMC not found |
| 422 | Invalid `role_id` or `user_id` | Show validation error |
| 429 | API throttle limit reached | Retry with backoff |
| 500 | Unexpected server error | Show retry option and log error |

## 11. Source files reviewed

- `routes/frontend.php`
- `routes/api.php`
- `app/Http/Controllers/MyAccountController.php`
- `app/Http/Controllers/Api/AllServicesController.php`
- `resources/views/frontend/my-account-amc.blade.php`
- `resources/views/frontend/my-account-amc-view.blade.php`
- `app/Models/Amc.php`
- `app/Models/AmcProduct.php`
- `app/Models/AmcPlan.php`
- `app/Models/AmcScheduleMeeting.php`

