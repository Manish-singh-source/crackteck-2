# Warehouse Module: check against the full PDF

**Date:** 26 Dec 2026
**Compared with:** Warehouse Module.pdf, all 44 pages
**Code checked:** branch `accounts-module`, commit `e3f1d1a`
**How:** by reading the code and the local database structure. No new tests were run for this check.

## Result

**Not all changes are done.** The basic module (pages 1 to 21) is mostly built. The detailed workflow (pages 22 to 44) is only partly built, because those pages were not in the md file used for the first round.

## Pages 22 to 44, section by section

| PDF section | Status | What is missing |
|---|---|---|
| 2. Product List | Mostly done | "Manufacturer Serial Required" (Yes / No). Warranty is typed as text, not type + duration |
| 3. Purchase Orders | Mostly done | Payment terms, discount, automatic vendor GST number and address |
| 4. Vendor Invoices | Partly done | Choosing the PO on the warehouse form, saving a draft, receiving warehouse. Payment is handled in Accounts |
| 5. GRN | Mostly done | Delivery challan number, short quantity, "Validate Serials" and "Print Barcode Labels" buttons, one box per unit. Numbers look like `PRO-SKU-A1B2`, not `SRB-000001` |
| 6. Stock Management | Partly done | In-transit and scrap boxes, rack column, rack-wise stock, filters for rack, brand and product type |
| 7. Racks and bins | Partly done | A serial number is not linked to its rack. Racks have no status |
| 8. Stock Transfers | Mostly done | Destination rack, scanning every unit on receipt, blocking the stock from the moment of the request (now from approval) |
| 9. Spare Parts Request | Mostly done | The request form in the Engineer App was not checked |
| 10. Engineer Stock | Partly done | **OTP when stock is handed to the engineer** |
| 11. Sales Invoice serials | **Not done as described** | Serial numbers are optional and are marked sold at once. They must be required and reserved first |
| 12. Delivery scan | Partly done | Customer OTP and proof exist. **The scan check at dispatch and at the customer is missing** |
| 13. Installation scan | **Not done** | Scan and match with the invoice serial, "Installed" status |
| 14. Serial register | Partly done | Search by GRN or invoice, rack, QR code, statuses Reserved, Installed and Returned |
| 15. Track Product | **Not done** | Still the old page. The serial page has a history, but without sales invoice, delivery, installation and repair |
| 16. Returns and inspection | **Not done for customer returns** | Return form, quarantine and inspection. Engineer returns are already checked before going back to stock |
| 17. Scrap | Partly done | Approval works, but **scrapped units can still be put back into stock**. Scrap from a warranty claim needs no approval |
| 18. Warranty Master | Partly done | **A repair gives the unit a new serial number**; the PDF says it must stay the same |
| 19. Reports | Partly done | See below |
| 20. Low Stock | Partly done | Reserved, reorder and suggested quantity, minimum per warehouse, "Create Purchase Order" button |
| 21. Dashboard | Partly done | Boxes for inventory value, reserved, in transit, scrap, out of stock and warehouses. The charts are on the Analytics page, not on the Dashboard |

**Vendors (page 9):** done, except the Remarks field.

**Reports (pages 9, 10, 14, 21, 40 and 41):**
- Under Warehouse Reports: stock, purchase, ageing and valuation.
- As separate pages: branch-wise and low stock reports, and lists for stock history, GRN, transfers, serial numbers, engineer stock, damaged stock, scrap and warranty.
- Missing: rack-wise, spare parts usage, sales serial, delivery, installation and return reports.
- Missing: PDF export and Print, and the full set of filters on every report.

## Mandatory rules (pages 43 and 44)

| Rule | Status |
|---|---|
| 1. One SRB serial per unit | Done for new goods; the number format is different |
| 2. SRB serial linked to the manufacturer serial | Partly: both are saved, but the manufacturer serial can be left out. None of the 192 existing units has one |
| 3. Serials never reused | Done |
| 4. No sale, issue or transfer without the exact serial | Issue and transfer done; **sales invoices not** |
| 5. A reserved serial cannot be used elsewhere | **Not done**: serials cannot be reserved |
| 6. Wrong scans rejected | Issue and transfer done; **delivery and installation not** |
| 7. Stock changes only through transactions | Done |
| 8. OTP for engineer handover | **Not done** |
| 9. Returns go to quarantine | Engineer returns done; **customer returns not** |
| 10. Scrapped serials blocked for good | **Not done** |
| 11. Every movement recorded | Done: date, time, user, warehouse and reference |
| 12. Quantity-based stock for non-serialized products | Done |

## The PDF contradicts itself on one point

- Pages 14 and 21: the sales invoice deducts stock when it is **confirmed** (this is how it works now).
- Pages 33 and 34: the invoice only **reserves** the serials; stock is deducted at dispatch / delivery.

Pages 22 to 44 call themselves "the exact workflow specification", so reserving on the invoice and deducting at dispatch is the suggested choice.

## Needs the mobile apps

The server side can be built here. The app developer must add the screens:

- Delivery App: scan at dispatch and at the customer
- Engineer App: OTP for receiving stock, and the installation scan
