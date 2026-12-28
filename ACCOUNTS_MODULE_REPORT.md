# Accounts Module Report

**Date:** 25 Dec 2026
**Compared with:** SRB Computers CRM – Accounts Module (md file)
**Tested on:** local site only (http://127.0.0.1:8000). Not tested on the live site or in the real mobile apps.

## Result

All 7 Accounts screens in the md file are built and pass their tests. Razorpay is now connected to Accounts for website orders, app orders, service bills, invoices and AMCs. What remains needs the mobile apps or the live server; it is listed under "Not done".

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
| App orders were recorded as paid before the customer paid | They stay unpaid until Razorpay confirms the payment |
| AMCs bought on the website were saved in paise, so ₹590 would show as ₹59,000 | Saved in rupees. The update also corrects old ones |
| AMCs booked in the app had no price, so Accounts never showed them as due | The plan price is saved and shown in Outstanding until paid |
| If a customer closed the page after paying, the order or AMC could stay unpaid | Razorpay's own message (webhook) and a check every 10 minutes record the payment, once only |
| A late "failed" message could change a paid order to failed | A paid payment stays paid |
| The app could refund a delivered order without approval | Only the payment of a cancelled order can be refunded there |
| The Cash & Bank report did not show the opening balance | New Opening Balance box |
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
| Razorpay on the live site | Keys and webhook secret in the live `.env` file. No real payment has been made yet |
| Automatic confirmation in the app | The app must use the two `bill-payment` calls below. Payments sent the old way still wait for Accounts to confirm them |
| Payment history screen in the Customer App | The server part is ready (see below); the app needs the screen |
| Working without internet | Must be built in the apps. The server already accepts repeated requests safely |
| Salesperson cash against an invoice | The app must send `quotation_invoice_id` |

## For the app developer

All calls are under `/api/v1` with the login token.

- **Pay a bill with Razorpay (confirmed automatically):**
  1. `POST /bill-payment/razorpay` with `role_id=4`, `user_id`, `type` (`service`, `invoice` or `amc`), `bill_id` and optional `amount` in rupees (default: full balance; an AMC must be paid in full). For `service`, `bill_id` is the service quotation id. The reply has `data.razorpay` (`key_id`, `order_id`, `amount` in paise, `currency`) for the Razorpay SDK.
  2. After success, `POST /bill-payment/razorpay/verify` with `role_id`, `user_id`, `razorpay_order_id`, `razorpay_payment_id` and `razorpay_signature`.
- **Product order:** `POST /buy-product/{id}` now creates an unpaid order. Then call `POST /checkout/orders/{order}/razorpay` and `POST /checkout/razorpay/verify`.
- `POST /invoice-payment/{id}` and `POST /service-request-quotation-payment`: send the gateway's `transaction_id` too (optional, up to 100 characters). Send the same one when retrying. The reply has `confirmation_status`: `pending`, `confirmed` or `rejected`. While pending, `payment_status` is not `paid`, so show "waiting for confirmation". An amount above the balance returns 422.
- `GET /payment-history?role_id=4&user_id={customer id}`: returns `outstanding`, `invoices` and `payments`.
- `POST /cash-received` from the Sales Person App: send `quotation_invoice_id` for cash collected on an invoice.

## Before using it live

1. Back up the live database, then update the code.
2. Add the Razorpay keys to the live `.env` file, and the webhook `/api/v1/webhooks/razorpay` in the Razorpay dashboard.
3. Run `php artisan migrate --force` and `php artisan optimize:clear`.
4. Tell the app developer about the payment changes above **before** updating the live site.
5. In Accounts > Dashboard > Branch Setup, set each employee's branch and the opening cash and bank balances.

## Customer App update (26 Dec 2026)

| Flow | Before | Now |
|---|---|---|
| Repair / installation / quick service | Charged in Razorpay, never sent to the server | Request is saved first, then its service bill is paid (`bill-payment`, type `service`) |
| Remote AMC | Same, so it showed as unpaid; the request also failed on a database without two columns | Saved as pending, paid (type `amc`), then active. Migration adds the columns |
| Pay Invoice button | No Razorpay, only reported as paid | Razorpay, confirmed automatically (type `invoice`) |
| Payment history | No screen | Profile > Payment History, with Pay for unpaid bills |

Server: `submit-quick-service-request` accepts `pay_after_submit` and returns `bill` (`id`, `amount`); `payment-history` rows have `bill_type` and `bill_id`.
Tested locally with a fake Razorpay (11 checks) and `flutter analyze`. Not tested on a phone or with a real payment.
Deploy the server (with `php artisan migrate --force`) before releasing the app.
