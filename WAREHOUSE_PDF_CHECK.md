# Warehouse Module: check against the full PDF

**Date:** 26 Dec 2026
**Compared with:** Warehouse Module.pdf, all 44 pages
**Code:** branch `accounts-module`
**Tested on:** the local site only

## Result

**The office panel and the server side of all 44 pages are built.** What remains are the screens in the two mobile apps, which are a separate project. A few points work slightly differently from the PDF; they are listed below.

Test results and go-live steps are in WAREHOUSE_MODULE_REPORT.md.

## Pages 22 to 44, section by section

| PDF section | Status | Added in this round |
|---|---|---|
| 2. Product List | Done | "Manufacturer Serial Required" (Yes / No), warranty type and duration, reorder quantity |
| 3. Purchase Orders | Done | Payment terms, discount, vendor GST number and address filled in automatically |
| 4. Vendor Invoices | Done | Choosing the PO, saving a draft, receiving warehouse, amount paid |
| 5. GRN | Done | Challan number, short quantity, Validate Serials, Print Barcode Labels, numbers in the form `SRB-000001` |
| 6. Stock Management | Done | In-transit and scrap boxes, rack-wise stock, more filters |
| 7. Racks and bins | Done | Every serial number is linked to its rack; racks have a status |
| 8. Stock Transfers | Done | Destination rack, scan of every unit on receipt, units blocked from the moment of the request |
| 9. Spare Parts Request | Done | Approve, prepare and hand over. The Engineer App can send a required date |
| 10. Engineer Stock | Done, app screen needed | OTP when stock is handed to the engineer |
| 11. Sales Invoice serials | Done | Exact serials are required and reserved |
| 12. Delivery scan | Done, app screen needed | Scan at dispatch and at the customer, then customer OTP |
| 13. Installation scan | Done, app screen needed | Scan must match the invoice; status "Installed" |
| 14. Serial register | Done | Search by GRN, invoice and rack; QR code; Reserved, Installed and Returned |
| 15. Track Product | Done | The complete history of one unit on one page |
| 16. Returns and inspection | Done | Return form, quarantine, inspection |
| 17. Scrap | Done | Always needs approval. A scrapped unit can never go back into stock |
| 18. Warranty Master | Done | A repair keeps the serial number |
| 19. Reports | Done | 21 reports with filters, Excel, PDF and Print |
| 20. Low Stock | Done | Minimum per warehouse, reorder and suggested quantity, "Create Purchase Order" |
| 21. Dashboard | Done | 12 boxes and the pending actions. The charts open with the "Charts" button |

Vendors (page 9): the Remarks field is added.

## Mandatory rules (pages 43 and 44)

| Rule | Status |
|---|---|
| 1. One SRB serial per unit | Done for new units |
| 2. SRB serial linked to the manufacturer serial | Done for new units, when the product is set to require it |
| 3. Serials never reused | Done |
| 4. No sale, issue or transfer without the exact serial | Done in the office panel. Website orders: see below |
| 5. A reserved serial cannot be used elsewhere | Done. The website cannot sell reserved units either |
| 6. Wrong scans rejected | Done |
| 7. Stock changes only through transactions | Done |
| 8. OTP for engineer handover | Done |
| 9. Returns go to quarantine | Done |
| 10. Scrapped serials blocked for good | Done |
| 11. Every movement recorded | Done |
| 12. Quantity-based stock for non-serialized products | Done |

## Different from the PDF, or a choice was made

| Point | How it works |
|---|---|
| When a sale reduces stock | The PDF gives two answers. Pages 33 and 34 are followed: the invoice reserves, dispatch deducts |
| Website orders | Stock still goes down when the order is placed. The app can send the serials at delivery and they are then checked, but this is optional |
| Old serial numbers | The 192 existing units keep their old numbers and have no manufacturer serial. Only new units get `SRB-` numbers |
| Deliveries | One delivery covers all goods of an invoice. Part deliveries are not possible |
| Cash on delivery | The full balance is collected |
| Customer has no OTP | The office can confirm the delivery with a separate permission and a written reason |
| Goods not delivered | They return to the warehouse and stay reserved for the invoice until it is cancelled or sent again |
| Spare parts for a customer | Issue still waits for the customer's approval and payment in CRM, as before |
| Very long lists | PDF shows up to 1,500 rows and Print up to 5,000. Use Excel for more |
