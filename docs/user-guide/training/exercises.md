# Training Exercises

> **Who this is for:** trainees and trainers
> **Last verified:** 6 December 2026

Use the [Sample Data](../sample-data.md) for every exercise. Complete the exercises for your role; trainers can assign the full set.

---

## Exercise 1 — Create users and master data (Admin)

**Objective:** set up the minimum data needed for training.

1. Create the 16 sample users with their primary roles.
2. Create the two sample warehouses.
3. Confirm the product types and retail prices.
4. Confirm the chart of accounts and current accounting periods.

**Expected result:** each user can log in and lands on the correct dashboard; warehouses and products are selectable.

**Pass criteria:** at least one user per role; correct warehouse manager; correct product weights and prices.

---

## Exercise 2 — Customer onboarding (Field Agent / CSR / Team Lead / Rep)

**Objective:** create, assign and accept a customer.

1. As **Chidi Nwosu**, create **Amina Bello** with the sample data.
2. As **Ngozi Eze**, assign Amina to **Emeka Obi**.
3. As **Emeka**, accept the customer.
4. Log a call with outcome **Connected** and a next call date.

**Expected result:** customer is active in Emeka’s portfolio, with a call log and follow-up date.

**Pass criteria:** correct phone format; assignment status **Accepted**; call log saved.

---

## Exercise 3 — Stock request and receipt (CSR / Supervisor / Warehouse)

**Objective:** move 48 pieces from Central Lagos to Chidi.

1. As **Chidi**, request 48 pieces of Oat Flour 650g.
2. As **Tunde Balogun**, approve.
3. As **Kunle Adebayo**, dispatch.
4. As **Chidi**, receive 48.

**Expected result:** warehouse 432, Chidi 48, transfer **Received**.

**Pass criteria:** stock ledger shows request, dispatch and receipt; no negative stock.

---

## Exercise 4 — Order delivery with sufficient stock (CSR / Lead / Finance)

**Objective:** complete an order when the CSR has stock.

1. As **Ngozi Eze**, assign Order #101 (48 pieces) to Chidi.
2. As **Chidi**, accept.
3. Upload `amina-bello-transfer.pdf`.
4. As **Amaka Iwu**, verify payment.
5. As **Chidi**, confirm delivery.

**Expected result:** order **Delivered**; Chidi stock 0; balance +₦120,000; lifetime purchases updated.

**Pass criteria:** payment proof uploaded, verification correct, stock/balance correct.

---

## Exercise 5 — Blocked assignment (CSR / Lead)

**Objective:** see the stock gate in action.

1. Set Chidi’s Oat Flour 650g stock to **40**.
2. As **Ngozi Eze**, try to assign an order needing **48**.
3. Read the shortage message.
4. Request/receive 48 pieces.
5. Assign again.

**Expected result:** first assignment blocked and order stays **Pending**; second assignment succeeds.

**Pass criteria:** no assignment row for the blocked attempt; shortage message names the product and quantities.

---

## Exercise 6 — Stock count approval (CSR / Supervisor)

**Objective:** submit and approve a stock count.

1. As **Chidi**, click **Submit Stock Count**.
2. Count 48 and submit as an initial count.
3. As **Tunde**, approve.

**Expected result:** count **Approved**; stock matches the count.

**Pass criteria:** correct count type (initial vs additional); no unintended increment.

---

## Exercise 7 — Procure to pay (Procurement / Finance)

**Objective:** buy and receive 480 pieces from Golden Grain Mills.

1. Create a requisition.
2. Approve, convert to PO, submit, approve, send.
3. Receive 480 and post the GRN.
4. Create and match the supplier invoice.
5. Post the invoice.
6. Pay with the applicable WHT and post.

**Expected result:** inventory +480; PO **Received**; payable reduced; WHT recorded.

**Pass criteria:** GRN matches PO; invoice matched; payment allocated; WHT correct.

---

## Exercise 8 — Production run (Production / Warehouse)

**Objective:** produce 240 pieces of Oat Flour 650g.

1. Create BOM `BOM-OAT-650` with 240 output.
2. Create run `WO-2026-001`.
3. Choose Central Lagos as output.
4. Review as **Reviewed**.

**Expected result:** finished goods +240; run **Reviewed**; costing posted.

**Pass criteria:** raw material consumption and output quantities correct; run locked.

---

## Exercise 9 — Credit sale and duplicate upload (CSR / Supervisor / Finance)

**Objective:** sell ₦25,000 on credit, collect it, and test the duplicate rule.

1. As **Chidi**, create the credit sale for John Okafor.
2. As **Tunde**, approve as Supervisor.
3. As **Amaka**, approve.
4. Record ₦10,000 collection with proof.
5. Try to reuse the same proof on another sale. Confirm it is blocked.
6. Record the ₦15,000 balance.

**Expected result:** sale **Collected**; balance 0; agent balance +₦25,000; duplicate blocked.

**Pass criteria:** approval order correct; duplicate message names the first record; collections total ₦25,000.

---

## Exercise 10 — Payroll cycle (HR / Finance)

**Objective:** prepare, approve and pay payroll.

1. As **Halima**, create the current-month run.
2. Calculate and review deductions.
3. As **Amaka/Ibrahim**, approve and pay.
4. Download a payslip.
5. Record PAYE/pension remittance.

**Expected result:** run **Paid**; payslip available; statutory liabilities reduced.

**Pass criteria:** HR cannot approve/pay; gross − deductions = net; remittance correct.

---

## Exercise 11 — Fixed asset cycle (Finance)

**Objective:** capitalise and depreciate the delivery van.

1. Create FA-1001 with cost ₦12,000,000, residual ₦1,200,000, 60 months.
2. Capitalise.
3. Run depreciation for the month.
4. Dispose with proceeds.

**Expected result:** monthly depreciation ₦180,000; disposal gain/loss posted.

**Pass criteria:** asset register and journal entries agree.

---

## Exercise 12 — Month-end close (Finance)

**Objective:** close a month.

1. Complete the month-end checklist.
2. Reconcile the bank statement.
3. Review trial balance and balance sheet.
4. Close the period.
5. Try posting a new entry — confirm it is blocked.

**Expected result:** period **Closed**; reports balanced; new postings blocked.

**Pass criteria:** checklist complete; no unexplained differences.

---

## Exercise 13 — Admin delete and upload audit (Admin)

**Objective:** reverse a duplicate sales record and grandfather legacy uploads.

1. Run `php artisan documents:audit`.
2. Review the CSV.
3. Run `--commit`.
4. Open **Settings → Upload Audit** and allow pending legacy rows.
5. Delete a duplicate sales record with a reason.
6. Confirm stock, invoice, voucher and collection effects.

**Expected result:** legacy rows approved; sales record removed; reversal complete; audit trail checked.

**Pass criteria:** reason recorded; invoice Void; stock restored; no orphaned voucher/collection.

---

## Exercise 14 — Troubleshooting drill

**Objective:** diagnose common errors.

Trainer presents one error at a time:

1. duplicate upload
2. assignment shortage
3. closed period
4. missing payment proof
5. supervisor approval missing
6. insufficient warehouse stock

Participant explains the cause and the correct fix.

**Pass criteria:** correct cause and fix for at least 5 of 6.

---

## Exercise 15 — Add Agent and Assign Merchandiser

**Objective:** register a merchandiser and assign them to a distributor.

1. As a Supervisor or Manager, open **Add Agent**.
2. Choose **Merchandiser**.
3. Create **Blessing Okoro** with the sample state and assigned cities.
4. Open **Assign Merchandiser**.
5. Assign Blessing to **Lagos Foods Hub**.
6. Confirm the merchandiser dashboard shows the assignment.

**Expected result:** merchandiser created with one primary distributor assignment.

**Pass criteria:** correct role, state and assignment; no EPA/portfolio fields used.

---

## Exercise 16 — Distributor inventory and merchandiser sale

**Objective:** create distributor inventory and sell from it.

1. As a Supervisor, open **Distributor Inventory Counts**.
2. Submit an opening count for **Lagos Foods Hub**.
3. As an Accountant, approve the count.
4. Confirm the distributor inventory quantity.
5. As Blessing, open **New Sale**.
6. Choose **Distributor inventory** and record a sale.
7. Confirm the inventory reduces.

**Expected result:** approved count creates inventory; sale deducts it.

**Pass criteria:** no sale is possible before approval; inventory balance matches the sale.

---

## Exercise 17 — Merchandiser approval and accountant flag

**Objective:** run the full merchandiser approval and clarification path.

1. As Blessing, submit a merchandiser sale.
2. As the ASM, approve the sale.
3. As the Accountant, flag a second sale with a reason.
4. As the ASM, resolve the flag with clarification notes.
5. As a Supervisor/ASM/RM, approve the resolved sale.

**Expected result:** the Accountant cannot approve/reject; the ASM resolves; the field approver completes the sale.

**Pass criteria:** flag status, resolution notes and approver are recorded.

---

## Exercise 18 — Mini warehouse and RM/ASM dashboard

**Objective:** supply and sell from a mini warehouse.

1. As Admin, create a **Mini Warehouse** in Lagos and assign it to **Samuel Eze (ASM)**.
2. As a Warehouse Manager, dispatch stock to the mini warehouse.
3. As Samuel, open the **Operations Dashboard** and receive the stock.
4. Dispatch stock to a CSR/merchandiser.
5. Record a direct mini-warehouse sale.
6. Confirm the RM/ASM dashboard is scoped to assigned states.

**Expected result:** mini warehouse stock moves correctly and the RM/ASM sees only scoped data.

**Pass criteria:** receipt, dispatch, direct sale and scoped dashboard all work.
