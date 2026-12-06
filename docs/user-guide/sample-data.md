# Sample Data

> **Who this is for:** trainers and anyone practising in a training environment
> **Last verified:** 6 December 2026

Use this single dataset throughout the manual. It keeps names, phone numbers, products and amounts consistent across every exercise.

> **Important:** This data is for documentation and training only. It is not automatically created in your database. Type it into a training/local environment, never into production.

---

## 1. Users

All sample users use the password **`Training123!`** in a training environment only.

| Role | Name | Email | Phone | Reports to / paired with |
|---|---|---|---|---|
| Admin | Ada Okonkwo | ada.okonkwo@elkris.test | 08035550101 | — |
| Manager | Musa Bello | musa.bello@elkris.test | 08035550102 | General Manager |
| General Manager | Grace Adeyemi | grace.adeyemi@elkris.test | 08035550103 | — |
| Supervisor | Tunde Balogun | tunde.balogun@elkris.test | 08035550104 | Manager; National scope |
| Regional Manager | Yetunde Ogun | yetunde.ogun@elkris.test | 08035550117 | South region |
| Area Sales Manager | Samuel Eze | samuel.eze@elkris.test | 08035550118 | Lagos / South region |
| Team Lead | Ngozi Eze | ngozi.eze@elkris.test | 08035550105 | Manager |
| Portfolio Agent (Rep) | Emeka Obi | emeka.obi@elkris.test | 08035550106 | Ngozi Eze |
| Field Agent | Fatima Sani | fatima.sani@elkris.test | 08035550107 | Ngozi Eze (manager) |
| Community Sales Rep (CSR) | Chidi Nwosu | chidi.nwosu@elkris.test | 08035550108 | Ngozi Eze; Paired Rep: Emeka Obi |
| Merchandiser | Blessing Okoro | blessing.okoro@elkris.test | 08035550119 | Distributor: Lagos Foods Hub |
| Open Market | Bola Akin | bola.akin@elkris.test | 08035550109 | Musa Bello |
| Retail Market | Ifeoma Uche | ifeoma.uche@elkris.test | 08035550110 | Musa Bello |
| Sales | Sade Ojo | sade.ojo@elkris.test | 08035550111 | Musa Bello |
| Warehouse Manager | Kunle Adebayo | kunle.adebayo@elkris.test | 08035550112 | Musa Bello |
| Accountant | Amaka Iwu | amaka.iwu@elkris.test | 08035550113 | General Accountant; Finance Zone: South |
| General Accountant | Ibrahim Musa | ibrahim.musa@elkris.test | 08035550114 | General Manager |
| Production Management | Zainab Lawal | zainab.lawal@elkris.test | 08035550115 | General Manager |
| HR | Halima Abubakar | halima.abubakar@elkris.test | 08035550116 | General Manager |

> **Admin only:** Create users under **Users**. Choose the **Primary Role** carefully; it controls the landing dashboard and most access.

---

## 2. Locations

| State | LGA | City | Use |
|---|---|---|---|
| Lagos | Lagos Island | Victoria Island | Customer Amina Bello |
| Lagos | Ikeja | Ikeja | Central Lagos Warehouse |
| FCT | Abuja Municipal (AMAC) | Wuse | Customer Blessing Eze; Abuja Warehouse |
| Rivers | Port Harcourt | Port Harcourt | Customer John Okafor |
| Kano | Nassarawa | Kano | Customer Hauwa Sani |
| Oyo | Ibadan North | Ibadan | Customer Musa Danjuma |

If your location list uses slightly different LGA names, choose the closest match.

---

## 3. Warehouses

| Name | Type | State / City | Manager | Modules |
|---|---|---|---|---|
| Central Lagos Warehouse | Central | Lagos / Ikeja | Kunle Adebayo | Production + Raw Material |
| Abuja Distribution Warehouse | State | FCT / Wuse | Kunle Adebayo | Standard |
| Lagos Mini Warehouse | Mini | Lagos / Ikeja | Samuel Eze (ASM) | Standard |

> **Admin only:** A warehouse with **Production Module** can receive production output. A warehouse with **Raw Material Module** can hold raw materials.

### Distributor

| Distributor | State / LGA | Contact | Assigned merchandiser |
|---|---|---|---|
| Lagos Foods Hub | Lagos / Ikeja | 08035550401 | Blessing Okoro |

> Distributors do not have a login. Supervisors submit their stock counts and manage damaged returns.

---

## 4. Suppliers

| Code | Supplier | Supplies | Terms | Contact |
|---|---|---|---|---|
| SUP-000101 | Golden Grain Mills | Oat and plantain flour stock | 30 days | 08035550301 |
| SUP-000102 | SweetPack Packaging | Cartons and printed packaging | 14 days | 08035550302 |
| SUP-000103 | Sahel Transport & Logistics | Haulage and import clearing | 7 days | 08035550303 |

---

## 5. Customers

| Customer | Phone | Address | City / State | Priority | Diabetic aware |
|---|---|---|---|---|---|
| Amina Bello | 08035550201 | 12 Adeola Odeku Street, Victoria Island | Lagos / Lagos | High | Yes |
| John Okafor | 08035550202 | 8 Aba Road | Port Harcourt / Rivers | Medium | Yes |
| Hauwa Sani | 08035550203 | 22 Zoo Road | Kano / Kano | High | Yes |
| Blessing Eze | 08035550204 | 5 Wuse Market Road | Wuse / FCT | Medium | Unknown |
| Musa Danjuma | 08035550205 | 14 Ring Road | Ibadan / Oyo | Low | No |

---

## 6. Products and prices

These are the retail prices created by the standard price-list seeder.

| Product | Weight | Pieces per carton | Unit price | Carton value |
|---|---|---:|---:|---:|
| Elkris Oat Flour | 650g | 24 | ₦2,500 | ₦60,000 |
| Elkris Oat Flour | 1.3kg | 12 | ₦5,000 | ₦60,000 |
| Elkris Oat Flour | 5kg | 3 | ₦20,000 | ₦60,000 |
| Elkris Plantain Flour | 900g | 20 | ₦3,000 | ₦60,000 |
| Elkris Plantain Flour | 1.8kg | 10 | ₦6,000 | ₦60,000 |
| Elkris Poundo Yam | 1.8kg | 12 | Set by your price list | — |
| Oat & Fiber Flour | 1kg | 1 | ₦5,000 | ₦5,000 |
| Oat & Fiber Flour | 2.5kg | 1 | ₦12,500 | ₦12,500 |

> **Common mistake:** Typing the **unit price** as the carton price. A carton of 650g Oat Flour is **₦60,000**, not ₦2,500.

### Standard example lines

| Example | Product | Cartons | Units | Total pieces | Value |
|---|---|---:|---:|---:|---:|
| Order A | Oat Flour 650g | 2 | 0 | 48 | ₦120,000 |
| Order B | Plantain Flour 900g | 1 | 0 | 20 | ₦60,000 |
| Order C | Oat Flour 650g | 0 | 10 | 10 | ₦25,000 |
| Order D | Oat Flour 1.3kg | 1 | 2 | 14 | ₦70,000 |

---

## 7. Stock scenario

Starting point for the warehouse exercises:

| Location | Product | Quantity |
|---|---|---:|
| Central Lagos Warehouse | Oat Flour 650g | 480 pieces |
| Central Lagos Warehouse | Plantain Flour 900g | 200 pieces |
| CSR Chidi stock-at-hand | Oat Flour 650g | 0 pieces |

After a stock request/dispatch/receive of **48 pieces** of Oat Flour 650g:

| Location | Product | Quantity |
|---|---|---:|
| Central Lagos Warehouse | Oat Flour 650g | 432 pieces |
| CSR Chidi stock-at-hand | Oat Flour 650g | 48 pieces |

---

## 8. Orders and sales scenarios

### Order to delivery

| Field | Value |
|---|---|
| Customer | Amina Bello |
| Initiator | Chidi Nwosu (CSR) |
| Product | Elkris Oat Flour 650g |
| Quantity | 2 cartons = 48 pieces |
| Unit price | ₦2,500 |
| Order total | ₦120,000 |
| Payment option | Bank transfer |
| Expected delivery | 3 working days |
| Assigned CSR | Chidi Nwosu |
| Payment proof | `amina-bello-transfer.pdf` |

### Assignment blocked by stock

- CSR Chidi has only **40 pieces** of Oat Flour 650g.
- The order needs **48 pieces**.
- The assignment is blocked with:

> Insufficient stock for: Elkris Oat Flour 650g (required 48, available 40).

### Credit sale to collection

| Field | Value |
|---|---|
| Customer | John Okafor |
| Agent | Chidi Nwosu (CSR) |
| Product | Elkris Oat Flour 650g |
| Quantity | 10 pieces |
| Unit price | ₦2,500 |
| Sale total | ₦25,000 |
| Sale type | Credit |
| Expected collection | 14 days |
| Credit authorization | `john-okafor-credit-authorization.pdf` |
| First collection | ₦10,000 |
| Balance | ₦15,000 |
| Final collection | ₦15,000 |

### Duplicate upload example

- Sales Record A uses `bank-transfer-25k.pdf`.
- Chidi tries to upload the same file to Sales Record B.
- The system blocks it and names Sales Record A.

---

## 9. Procurement scenario

| Field | Value |
|---|---|
| Supplier | Golden Grain Mills |
| Destination warehouse | Central Lagos Warehouse |
| Product | Elkris Oat Flour 650g |
| Quantity | 480 pieces (20 cartons) |
| Illustrative unit cost | ₦1,800 |
| Illustrative total | ₦864,000 |
| Payment terms | 30 days |
| GRN received | 480 pieces |
| GRN rejected | 0 |

> **Note:** The unit cost is illustrative. Use the approved cost from your procurement record.

---

## 10. Production scenario

| Field | Value |
|---|---|
| Bill of Materials | BOM-OAT-650 |
| Finished product | Elkris Oat Flour 650g |
| Batch output | 240 pieces |
| Output warehouse | Central Lagos Warehouse |
| Raw materials | Oat grain, packaging film, cartons |
| Work order | WO-2026-001 |
| Production date | Today |

---

## 11. Payroll scenario

| Employee number | Name | Department | Basic | Housing | Transport | Other | Pension | NHF |
|---|---|---:|---:|---:|---:|---:|---|---|
| EMP-1001 | Adebayo Johnson | Finance | ₦450,000 | ₦150,000 | ₦80,000 | ₦30,000 | Yes | Yes |
| EMP-1002 | Maryam Yusuf | Sales | ₦300,000 | ₦100,000 | ₦50,000 | ₦20,000 | Yes | Yes |
| EMP-1003 | Peter Okoro | Production | ₦350,000 | ₦120,000 | ₦60,000 | ₦25,000 | Yes | Yes |

Payroll period: the current month. The system calculates PAYE, pension, NHF, NSITF, ITF, deductions and net pay. Do not calculate them manually in the exercise.

---

## 12. Fixed asset scenario

| Field | Value |
|---|---|
| Code | FA-1001 |
| Name | Delivery Van — Lagos 1 |
| Category | Motor Vehicle |
| Acquisition date | 1 January of the current year |
| Cost | ₦12,000,000 |
| Residual value | ₦1,200,000 |
| Useful life | 60 months |
| Method | Straight line |
| Monthly depreciation | ₦180,000 |
| Location | Central Lagos Warehouse |
| Custodian | Kunle Adebayo |

---

## 13. Chart of accounts codes used in exercises

| Code | Account |
|---|---|
| 1000 | Cash on Hand |
| 1010 | Bank Account |
| 1100 | Accounts Receivable |
| 1200 | Inventory |
| 1210 | Raw Materials Inventory |
| 1500 | Fixed Assets |
| 1510 | Accumulated Depreciation |
| 2000 | Accounts Payable |
| 2100 | VAT Payable |
| 2400 | PAYE Payable |
| 2410 | Pension Payable |
| 2420 | NHF Payable |
| 2430 | NSITF Payable |
| 2440 | ITF Payable |
| 2450 | Net Pay Payable |
| 2460 | Withholding Tax Payable |
| 3000 | Share Capital |
| 3100 | Retained Earnings |
| 4000 | Sales Revenue |
| 5000 | Cost of Goods Sold |
| 6100 | Salaries and Wages |
| 6400 | Depreciation Expense |
| 6500 | Bank Charges |

---

## 14. Training safety rules

- Use a local or staging environment, never production.
- Use the `.test` email addresses above.
- Do not upload real customer bank statements.
- Reset the training environment before each session.
- If you create records outside this dataset, write them down so the next exercise is not affected.
