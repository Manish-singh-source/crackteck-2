# Accounts Module Report

**Date:** 25 Dec 2026
**Compared with:** SRB Computers CRM – Accounts Module (md file)
**Tested on:** local site only (http://127.0.0.1:8000). Not tested on the live site or in the real mobile apps.

## Result

All 7 Accounts screens in the md file are built and pass their tests. What remains needs the mobile apps or a payment gateway connection; it is listed under "Not done".

## What was checked

| Area | Result | What works |
|---|---|---|
| Dashboard | Pass | 8 boxes, date and branch filters, recent transactions, branch table, and links to the matching lists |
| Sales & Invoices | Pass | Create, draft, generate, record payment, download, cancel; stock and serial numbers follow the invoice |
| Purchases & Vendor Payments | Pass | Bill, approve or reject, part payment, purchase return, link to Purchase Request and GRN |
| Receipts & Collections | Pass | Office, app and gateway payments; cash handover and dispute; confirmation of app payments |
| Expenses & Staff Payouts | Pass | Expense, reimbursement and payout: approve first, then pay |
| Outstanding | Pass | Customer and vendor sections, statements |
| Reports | Pass | The 14 reports in the md file plus Scrap & Write-off; Excel, PDF and print |
| Branch access | Pass | Branch staff see only their own branch; the Super Admin sees all |
| Duplicates | Pass | Double clicks, repeated app requests and repeated reference numbers are not counted twice |
| Activity log | Pass | Changes from Accounts, the apps, the gateway and older pages are recorded |

## Problems found and fixed

| Problem | Now |
|---|---|
| Service bill and invoice payments sent by the Customer App were marked paid without any check | They show as **Pending Confirmation**. Accounts checks the bank or gateway, then confirms or rejects |
| A part payment from the app marked the whole invoice as paid | The balance stays due |
| Refunds had no approval step | Request, approve, pay. Totals change only after payment |
| Purchase returns were not in Accounts | After approval the amount payable goes down |
| Vendor bills were not linked to Warehouse orders | Choose the Purchase Request on the bill; an approved bill has a "Receive Goods (GRN)" button |
| Using a PO number twice crashed the bill page | A clear message is shown. Numbers of a rejected bill can be used again |
| Scrap was not in Accounts | New Scrap & Write-off report, at cost price |
| 6 older pages failed when the web address was altered (Creditors Report, Delivery Board, Barcode Report, Branch Stock, Purchase Requests, Warranty Claims) | They open normally |
| A role with only the Accounts Dashboard got "access denied" after login | Accounts staff land on the Accounts Dashboard |
| Roles with only some Accounts modules saw links to screens they could not open | Those links are hidden; the figures stay visible |
| "Select all" on the role page ticked every module, even with a filter typed | It ticks only the modules shown by the filter |

## Test results

| Test | Result |
|---|---|
| Accounts tests | 25 of 25 pass (702 checks) |
| Admin pages opened | 227, no server errors |
| Earlier checks of the other sections | All pass |
| Project's own test suite | 32 pass, 22 cannot run |
| Main Accounts screens in Chrome | No errors |

The 22 tests that cannot run are the cart, checkout and coupon tests. They were written for an older version of the shop and use test builders and tables that are no longer in the project. They stopped before testing anything, so they say nothing about whether the shop works.

## Not done

| Point | Needed |
|---|---|
| Automatic check of app payments with the gateway | A PhonePe or Razorpay connection for service bills and invoices. Until then Accounts confirms them by hand |
| Payment history screen in the Customer App | The server part is ready (see below); the app needs the screen |
| Working without internet | Must be built in the apps. The server already accepts repeated requests safely |
| Salesperson cash against an invoice | The app must send `quotation_invoice_id` |

## For the app developer

All calls are under `/api/v1` with the login token.

- `POST /invoice-payment/{id}` and `POST /service-request-quotation-payment`: send the gateway's `transaction_id` too (optional, up to 100 characters). Send the same one when retrying. The reply has `confirmation_status`: `pending`, `confirmed` or `rejected`. While pending, `payment_status` is not `paid`, so show "waiting for confirmation". An amount above the balance returns 422.
- `GET /payment-history?role_id=4&user_id={customer id}`: returns `outstanding`, `invoices` and `payments`.
- `POST /cash-received` from the Sales Person App: send `quotation_invoice_id` for cash collected on an invoice.

## Before using it live

1. Back up the live database, then update the code.
2. Run `php artisan migrate --force` and `php artisan optimize:clear`.
3. Tell the app developer about the payment change above **before** updating the live site.
4. In Accounts > Dashboard > Branch Setup, set each employee's branch and the opening cash and bank balances.
