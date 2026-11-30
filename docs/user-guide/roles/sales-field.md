# Role Guide — Field Sales

> **Covers:** Field Agent, Community Sales Representative (CSR), Open Market, Retail Market
> **Last verified:** 27 November 2026

---

## Field Agent

### You land on

**Field Agent Dashboard**.

### Your daily routine

1. Review your daily submissions and follow-up list.
2. Add new customers you met in the field.
3. Submit trial orders for products picked up.
4. Follow up on assigned customers and replacement requests.
5. Review replacement requests from your Team Lead.

### What you can do

- Create and edit your own customers.
- Submit trial orders with products and a payment receipt.
- View daily submissions, follow-ups and replacement requests.
- Request customer replacements where allowed.

### What you cannot do

- Create orders or sales records.
- Approve stock or finance documents.
- Access finance, payroll, procurement or settings.

### Sample task — add a customer

1. Open **Customers → Create**.
2. Enter **Customer Name**: `Amina Bello`.
3. Enter **Phone Number**: `08035550201`.
4. Choose your **State** and **LGA** (pre-filled from your profile).
5. Enter **City**: `Victoria Island`.
6. Enter **Address**: `12 Adeola Odeku Street`.
7. Choose **Priority**: `High`.
8. Click **Create**.

**Expected result:** the customer appears in your list with assignment status **Unassigned** or **Pending**, depending on your team setup.

### Sample task — submit a trial order

1. Open **Trial Orders → Create**.
2. Add **Elkris Oat Flour**, weight **650g**, quantity **10**.
3. Confirm the unit price auto-fills at **₦2,500**.
4. Upload the payment receipt.
5. Click **Create**.

**Expected result:** the trial order is **Pending** and waits for accountant verification.

### Common mistakes

- Typing a phone number with spaces or fewer than 11 digits.
- Uploading a receipt that was already used on another trial order.
- Submitting a trial order without confirming the product was actually picked up.

### Escalate to

- **Team Lead** for customer assignment, rejection or replacement.
- **Supervisor** for stock-at-hand issues.
- **Accountant** for trial-order receipt verification.

---

## Community Sales Representative (CSR)

### You land on

**CSR Dashboard**.

### Your daily routine

1. Check **Orders Assigned to Me**.
2. Check your **stock at hand** and **Stock** badges.
3. Accept or reject assigned orders.
4. Create sales records for direct sales.
5. Request stock before promising a delivery.
6. Upload payment proofs and confirm deliveries.
7. Follow up on credit sales and expected collection dates.
8. Submit a stock count if **Stock at hand** is enabled.

### Your dashboard actions

| Action | Purpose |
|---|---|
| **New Sales Record** | Record a direct sale (cash or credit) |
| **New Customer** | Add a customer you own |
| **New Order** | Create a customer order |
| **Request Stock** | Ask a warehouse or peer for stock |
| **Submit Stock Count** | Count physical stock at hand (if enabled) |

### Order assignment and the stock gate

When a Lead, Rep or Sales user assigns an order to you, the system checks your **stock at hand** first.

- If you have enough stock, the assignment appears and **Accept** is available.
- If you do not have enough stock, the assignment is blocked and the assigner sees the shortage.
- If stock changes after assignment, the **Stock** badge shows **Awaiting stock** and **Accept** is hidden.
- You can still **Reject** an assignment you cannot fulfil.

**Resolve a shortage:** request stock, receive the dispatch, then ask the assigner to assign the order again.

> **Common mistake:** Asking the assigner to keep retrying when your stock is zero. Request stock first.

### Sample task — accept an assigned order

1. Open **Orders Assigned to Me**.
2. Find **Order #101** for **Amina Bello**.
3. Confirm the **Stock** badge says **Ready**.
4. Click **Accept**.
5. Click **Upload Payment Proof** and upload `amina-bello-transfer.pdf`.
6. Wait for finance verification if required.
7. Click **Confirm Delivery**.

**Expected result:** the order becomes **Delivered**, your stock reduces by the order quantity, and your stock balance is credited.

### Sample task — record a credit sale

1. Click **New Sales Record**.
2. Turn on **Credit Sale?**.
3. Select customer **John Okafor** or enter the name and phone.
4. Set **Expected Collection Date** to 14 days from today.
5. Add **Elkris Oat Flour 650g**, quantity **10**.
6. Upload the **Credit Authorization Document**.
7. Click **Create**.

**Expected result:** stock is deducted, the sale is **Pending**, and it goes to the Supervisor for approval before the Accountant.

### Duplicate uploads

The same file cannot be used on two different sales. If you see:

> This file was already uploaded for Sales Record #SR-000123…

upload a different proof. Do not rename the same file; the system checks the content.

### Common mistakes

- Confirming delivery before uploading the payment proof.
- Using the same bank slip for two customers.
- Requesting stock for a weight that is not visible to agents.
- Ignoring an overdue credit sale. Check **Overdue Credit Sales** daily.

### Escalate to

- **Supervisor** for assignment, stock, customer or credit issues.
- **Accountant** for payment verification, credit approval or collection.
- **Team Lead / Rep** for portfolio assignment.

---

## Open Market

### You land on

**Agent Dashboard**.

### Your daily routine

1. Review **Daily Submissions**, stock cards and sales stats.
2. Create sales records for market sales.
3. Request stock from a warehouse.
4. Upload payment receipts.
5. Track credit sales and overdue collections.
6. Record damaged or returned stock.

### What you can do

- Create and manage your own customers.
- Create cash and credit sales records.
- Request stock and view stock at hand.
- View credit sales and collections.
- Submit damaged/warehouse returns.

### Sample task — record a paid market sale

1. Click **New Sales Record**.
2. Leave **Credit Sale?** off.
3. Select or create the customer.
4. Add **Elkris Plantain Flour 900g**, quantity **20**.
5. Upload the payment receipt.
6. Click **Create**.

**Expected result:** stock is deducted immediately; the record is **Pending** for finance approval.

### Common mistakes

- Recording a sale without a receipt when the sale is not credit.
- Using **Request stock from warehouse** when you already hold the stock. Choose **Deduct from stock at hand** instead.
- Ignoring the **Stock Source** field.

### Escalate to

- **Supervisor** for stock and customer issues.
- **Accountant** for approval, receipts and credit collection.

---

## Retail Market

### You land on

**Agent Dashboard**.

### Your daily routine

1. Review daily submissions and stock cards.
2. Record sales to restaurants, hotels, supermarkets and other retail businesses.
3. Request stock.
4. Upload receipts and credit authorization documents.
5. Follow up on credit collections.
6. Record damaged or returned stock.

### What you can do

- Create and manage business customers.
- Record cash and credit sales with **Business Name**.
- Request stock and view stock at hand.
- Track credit sales and collections.

### Sample task — record a retail credit sale

1. Click **New Sales Record**.
2. Turn on **Credit Sale?**.
3. Enter **Business Name**: `Ikeja Grand Hotel`.
4. Enter **Customer Name**: `Blessing Eze`.
5. Enter **Customer Phone**: `08035550204`.
6. Set **Expected Collection Date**.
7. Add products and quantities.
8. Upload the **Credit Authorization Document**.
9. Click **Create**.

**Expected result:** the sale is **Pending**, stock is deducted, and the Supervisor/Accountant approval flow starts.

### Common mistakes

- Leaving **Business Name** blank; it is required for Retail Market.
- Uploading a credit authorization that was already used on another sale.
- Selecting **Stock Source = Warehouse** without choosing the fulfilling warehouse.

### Escalate to

- **Supervisor** for stock and customer issues.
- **Accountant** for credit approval and collection.
