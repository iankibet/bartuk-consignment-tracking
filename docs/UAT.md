# MVP user acceptance test (CTS011)

Run this on the UAT server with **real BLs** from the agency (2–3 recent ones,
ideally one ICD, one CFS and one direct clearance). Each tester ticks a step
when the result matches, or writes what happened instead.

Tester logins are created by the admin (Section 1). Use real email addresses
for the client login so the request and report emails can be checked.

| Role | Who tests | Login |
|---|---|---|
| Admin | Agency manager | created with `php artisan sh:add-admin` |
| Agent staff | 1–2 ops staff | created in Users |
| Client | 1 friendly client contact | created in Users, linked to their client |

---

## 1. Setup (admin)

| # | Do this | Expect | ✓ / notes |
|---|---|---|---|
| 1.1 | Sign in as admin. | Lands on **Dashboard**. | |
| 1.2 | Settings › Core › **Charge clock**: check "count from next day", weekends skipped, holidays skipped, alert days. | Saves; matches how the port counts free days. | |
| 1.3 | Settings › Core › **Public holidays**: add this year's moveable holidays (Good Friday, Easter Monday, Idd ul-Fitr, …). | Listed with the fixed Kenyan holidays. | |
| 1.4 | Settings › Core › **Daily report**: master switch on, send time, optional BCC (ops inbox). | Saves. | |
| 1.5 | **Shipping lines**: add the lines on the test BLs, with their usual free days. | Listed. | |
| 1.6 | **BL categories**: open a category (or add one), fill **Charges** (name, amount, currency) and **Documents** (required / optional). | Drawer opens; tabs save. | |
| 1.7 | **Clients**: add the test client with their report email(s). | Listed. | |
| 1.8 | **Users**: add an agent staff login and a client login linked to the client. | Each gets a welcome email; both can sign in. | |

## 2. A BL from start to finish (agent staff)

| # | Do this | Expect | ✓ / notes |
|---|---|---|---|
| 2.1 | **Bills of lading › New BL**: real BL number, client, category, shipping line, voyage (vessel + ETA), route (ICD / CFS / direct). | Free days prefill from the line; BL opens. | |
| 2.2 | **Add containers**: paste the real container numbers. | Bad check digits are rejected with a clear message; the good ones are added. | |
| 2.3 | Record the vessel arrival (ATA), then discharge. | BL and container statuses move; the history shows who did what and when. | |
| 2.4 | Move containers to **At ICD / At CFS** with the real dates. | **Charges from** shows remarshalling and storage dates that match the port's own count, after skipping weekends and holidays. | |
| 2.5 | Tick several containers and **Update status** together. | All of them change at once. | |
| 2.6 | **Authority releases › Choose authorities** (e.g. KRA, KEBS), then **Record release** for one. | Shows "1 of 2 released"; the BL is released only once all are recorded. | |
| 2.7 | **KPA charges**: add the category's preset charges, edit an amount, add a custom charge. | Totals add up; the custom charge appears in the dropdown for the next BL in that category. | |
| 2.8 | Record a part payment, then the full payment. | Shows "Partly paid", then "Paid". | |
| 2.9 | **Issues**: raise a hold (e.g. KEBS inspection), then resolve it. | The hold blocks loading while open; it shows on the dashboard under Needs attention. | |
| 2.10 | **Documents**: upload one document, then **Request from client** for another. | The checklist updates; the client gets a request email. | |

## 3. Client (client login)

| # | Do this | Expect | ✓ / notes |
|---|---|---|---|
| 3.1 | Sign in as the client. | Sees **only their own** BLs; no admin menus. | |
| 3.2 | Open the BL. | Sees statuses, containers, charges and releases; cannot edit any of them. | |
| 3.3 | Answer the document request with **Upload**. | The file appears on the BL; staff see it as uploaded by the client. | |
| 3.4 | Try to open another client's BL by changing the URL. | Not found or not allowed. | |

## 4. Loading and daily report (agent staff)

| # | Do this | Expect | ✓ / notes |
|---|---|---|---|
| 4.1 | Once released, KPA paid and no holds: open **Loading queue**. | The containers appear numbered in arrival order within the BL (a guide only). | |
| 4.2 | **Mark loaded** with the date, time and truck number. | The container leaves the queue and shows as Loaded on truck on the BL. | |
| 4.3 | The **Waiting for clearance** tab. | Lists the containers still waiting and what for (authority release, KPA payment, a hold). | |
| 4.4 | On the BL header, open **Daily report: off**, switch it on, then **Preview** and **Send now**. | The client gets an email covering ETA/ATA, discharge, ICD/CFS arrival, charge dates, releases, KPA, ready for loading, issues and changes since the last report. | |
| 4.5 | Next morning: check the inbox. | The report arrives at the set time, once. | |
| 4.6 | Next morning: check the staff inbox / bell. | A storage-charge warning arrives for containers whose charges start within the alert window. | |

## 5. Dashboard (admin or staff)

| # | Do this | Expect | ✓ / notes |
|---|---|---|---|
| 5.1 | Open **Dashboard**. | The tiles match the real BLs: open BLs, vessels due, cleared for loading, charges, holds. | |
| 5.2 | Click a stage bar. | The BL list is filtered to that stage. | |
| 5.3 | Click the › on a row in each list. | It opens the right BL. | |

## Issues found

| # | Step | What happened | Severity (blocker / fix before go-live / later) | Fixed in |
|---|---|---|---|---|
| | | | | |

## Sign-off

The MVP (BL and container tracking, the charge clock, clearance, documents,
the loading queue, daily reports and the dashboard) was tested with real BL
data and is accepted for go-live, subject to the issues listed above marked
"later".

| | Name | Signature | Date |
|---|---|---|---|
| Client (agency) | | | |
| Delivered by | | | |
