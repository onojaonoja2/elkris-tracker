# Logistics & Delivery

> **Who uses this:** Warehouse Manager, Supervisor, Manager, General Manager, Admin
> **Last verified:** 27 November 2026

Logistics groups customer orders and stock transfers into delivery runs, assigns a driver/vehicle, and records proof of delivery.

---

## 1. Master data

### Delivery routes

Path: **Delivery Routes**

| Field | Meaning |
|---|---|
| **Origin Warehouse** | Where the run starts |
| **Destination State** | Route destination |
| **Name/Code** | Route identifier |
| **Active** | Whether the route can be used |

### Drivers

Path: **Drivers**

| Field | Meaning |
|---|---|
| **Name / Phone** | Driver contact |
| **Linked User Account** | Optional system user |
| **Licence Number** | Driver’s licence number |
| **Active** | Whether available |

### Vehicles

Path: **Vehicles**

| Field | Meaning |
|---|---|
| **Plate Number** | Vehicle registration |
| **Type/Capacity** | Van, truck, etc. |
| **Active** | Whether available |

---

## 2. Delivery board

Path: **Delivery Board**

The board shows:

- eligible orders awaiting delivery
- eligible stock transfers
- runs in progress
- failed/returned stops

Use it to see what can be added to a run.

---

## 3. Create a delivery run

1. Open **Delivery Runs → Create**.
2. Choose **Run Date**, **Driver**, **Vehicle** and **Route**.
3. Enter a **Logistics Provider** if using a third party.
4. Save.

### Add stops

From the run:

- **Add Order Stop** — choose an eligible order.
- **Add Transfer Stop** — choose an eligible stock transfer.

Each stop has a sequence, recipient, address and status.

### Dispatch the run

1. Review the stops and sequence.
2. Click **Dispatch**.

**Result:** the run becomes **Dispatched**; stops become **Pending**.

### Complete the run

1. As each stop is delivered, record proof of delivery.
2. After all stops are resolved, click **Complete**.

**Result:** the run becomes **Completed**.

---

## 4. Proof of delivery (POD)

For each stop:

1. Click **Capture POD**.
2. Enter recipient name and phone.
3. Upload the signed delivery note/photo.
4. Add notes.
5. Save.

**Result:** the stop becomes **Delivered** and the POD is stored.

### Failed/returned stops

- **Mark Failed** — customer unavailable/refused; enter the reason.
- **Mark Returned** — goods returned to the warehouse; enter the reason.

---

## 5. Statuses

### Delivery run

| Status | Meaning |
|---|---|
| **Planned** | Created, not dispatched |
| **Dispatched** | Driver is on the road |
| **Completed** | All stops resolved |
| **Cancelled** | Run cancelled |

### Delivery stop

| Status | Meaning |
|---|---|
| **Pending** | Not yet delivered |
| **Delivered** | POD captured |
| **Failed** | Delivery attempt failed |
| **Returned** | Goods returned |

---

## 6. Sample exercise

1. Create route **Lagos Island → Victoria Island** from Central Lagos Warehouse.
2. Create a run for today with **Kunle Adebayo** as driver and the sample vehicle.
3. Add the order for **Amina Bello**.
4. Dispatch the run.
5. Capture POD with recipient **Amina Bello**.
6. Complete the run.

**Expected result:** the order stop is **Delivered**, the POD is stored, and the run is **Completed**.

---

## 7. Common errors

| Error | Cause | Fix |
|---|---|---|
| No eligible orders | Order already delivered/assigned | Check order status |
| Cannot add stop | Order/transfer already on another run | Remove it from the other run first |
| Cannot complete | Pending stops remain | Deliver, fail or return every stop |
| POD upload fails | File type/size | Use a supported image/PDF under the limit |
| Driver/vehicle unavailable | Inactive or already on a run | Choose another |
