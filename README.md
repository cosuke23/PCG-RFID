# PCG RFID ID System

Laravel 13 app for Philippine Coast Guard RFID ID cards (13.56 MHz MIFARE 1K cards, identified by card UID).

## Done
- **Module 0 – Foundation:** login, roles (Admin, ID Officer, Verifier, Viewer), user management, append-only audit log.
- **Module 1 – Personnel registry:** add/edit/view/search, ID photo (center-cropped to 600×600), signature, privacy consent flag, CSV import from Excel, soft delete.
- **Modules 8 + 4 – Reader bridge and card registration:** ACR122U UID reading, register/replace/revoke cards, one active card per person.
- **Module 6 – Verification:** tap a card to see VALID / EXPIRED / REVOKED / NOT ACTIVE / UNKNOWN with photo; every check logged.
- **Module 5 – Card life cycle:** expiry stored on each card (taken from its print), issue numbers, release to holder, expiring-IDs list with renewal printing.
- **Module 2 – Card inventory:** blank PVC card stock: deliveries, adjustments, usage from the print log, low-stock warning.
- **Module 7 – Reports:** cards issued, expired/expiring, revoked/lost, card stock ledger, verification scans, attendance by unit and by person; CSV export and print/PDF.
- **Module 9 – Attendance:** tap kiosk (IN/OUT), duty schedules, holidays, daily report with CSV export, monthly DTR (CS Form 48 layout), manual corrections with approval.
- **Module 3 – ID printing:** CR80 portrait card (54 × 85.6 mm) front and back, batch print from the personnel list, printer shift calibration (saved per PC), A4 plain-paper test sheet, print log with spoiled-card marking.

## RFID reader and card registration (Modules 8 and 4)
Cards are identified by their factory UID. Nothing is written to the card.

**Reader bridge** (`reader-bridge/`): a small Windows program that reads the ACR122U and answers the app on `http://127.0.0.1:47800`. It uses Windows' built-in smart card service, so nothing needs to be installed.
1. Plug in the ACR122U. If Windows does not detect it, install the ACR122U PC/SC driver from the ACS website.
2. Double-click `reader-bridge\start-reader-bridge.cmd`. Keep its window open while using the reader.
3. To start it automatically: press Win+R, type `shell:startup`, and put a shortcut to `start-reader-bridge.cmd` in that folder.

If the app runs on another address or port, start the bridge with `start-reader-bridge.cmd -AllowedOrigins http://your-address:port` and set `READER_BRIDGE_URL` in `.env` if you change the bridge port.

**Registering a card:** personnel page › **Register card** › tap the card › **Register card**.
- One active card per person. **Replace card** revokes the old one.
- **Revoke** (lost, damaged, stolen, separated) stops a card immediately. A revoked UID can never be registered again.
- Keyboard-type USB readers also work without the bridge: click the UID box and tap the card. 10-digit decimal UIDs are converted to hex automatically.

## Verifying cards (Module 6)
**Verify** page (Admin, ID Officer, Verifier; Verifiers go there after login): tap a card and the screen shows the photo, name, rank, unit and one result:

| Result | Meaning (most serious wins) |
|---|---|
| UNKNOWN CARD | UID not registered. |
| REVOKED | Card was revoked (lost, replaced…). The owner is shown so the card can be returned. |
| NOT ACTIVE | Person is inactive or deleted in the registry. |
| EXPIRED | The card is past its "valid until" date. |
| VALID | Everything is fine. A note warns if the card has no expiry date or was never marked released to its holder. |

- A card left on the reader is checked once, not over and over. Lift it off and tap again to re-check.
- Every check is saved. **Scan log** (Admin, ID Officer) lists them with date and result filters.

## Issuing and renewing cards (Module 5)
1. **Print** the card (it gets a "valid until" date, default 3 years).
2. **Register** it: tap the printed card. The card takes the expiry date of that print and the next issue number (#1, #2…).
3. **Release** it: when the holder receives the card, click **Mark released** on their page.
4. **Renew**: **ID cards › Expiring IDs** lists active cards expired or expiring within 30/60/90 days. Tick people, print renewal cards, then **Replace card** on each person's page. The old card is revoked automatically.

## Blank card stock (Module 2)
ID cards › **Card stock** (Admin, ID Officer).
- **Delivery:** enter each box of blank cards received, with supplier, delivery receipt / PO number and unit cost.
- **Adjustment:** after a physical count, or for cards damaged or lost in storage. Use a negative quantity to remove cards. A reason is required.
- **Usage is automatic:** every card front recorded in the print log uses one blank card, spoiled ones included. Officers do not enter usage.
- **On hand** = deliveries + adjustments − all printed fronts.
- **Low-stock warning:** the Card stock tab shows "Low", and the print page shows cards on hand, when stock is at or below `CARD_REORDER_LEVEL` (default 20, in `.env`). The print page also warns when a batch needs more cards than are on hand. Printing is never blocked.
- Before the first delivery is entered, no stock line or warning appears.

## Reports (Module 7)
**Reports** in the menu (Admin, ID Officer). Choose a report, a date range (default: this month) and optionally a unit, then **Show**.

| Report | What it lists |
|---|---|
| Cards issued | Cards registered in the period: issue no., UID, released date, valid until, status |
| Expired and expiring cards | Active cards expired or expiring by the To date (From is not used) |
| Revoked and lost cards | Cards revoked in the period, with reason. "Lost" is counted from the reason text, so write "lost" in the reason |
| Blank card stock | Opening balance, deliveries, adjustments, daily prints, running balance, closing balance |
| Verification scans | Every card check with result and who checked it |
| Attendance summary by unit / by person | Days present, days absent, times late, late and undertime totals, days with no OUT, refused taps. At most 62 days per report |

- **Export CSV (Excel)** downloads exactly what is on screen.
- **Print / Save as PDF** prints the table on A4 landscape without the menu. Choose "Save as PDF" as the printer for a PDF file.

## Attendance (Module 9)
**Set up once** (Attendance › Schedules and holidays):
1. Add duty schedules (start, end, grace minutes, work days). An end time before the start time is a night shift.
2. Assign a schedule to each unit (or per person on the personnel Edit page). People without a schedule are still recorded, but lateness and absences are not computed.
3. Add the year's holidays. No one is marked absent on a holiday.

**Tap station:** Attendance › Open kiosk (Admin, ID Officer, Verifier). Use a Verifier account on the station PC. Set the station name and mode in **Station settings**:
- *Automatic*: first tap is IN, next tap is OUT. After 16 hours without OUT, the next tap starts a new duty (the old day shows "No OUT").
- *IN only* / *OUT only*: for separate entry and exit gates.
- A second tap within 60 seconds is ignored. Expired, revoked, inactive and unknown cards get a red screen; the attempt is logged but does not count.
- An OUT after midnight belongs to the duty date of its IN (night shifts).
- The clock and all recorded times come from the server.

**Reports:** Attendance › Daily (IN, OUT, late, undertime, status per person; filter by unit; **Export CSV** opens in Excel). **DTR** link per person prints a monthly Daily Time Record in the CS Form No. 48 layout; undertime column = late + early departure.

**Corrections** (Attendance › Corrections): for a missed tap, enter service number, duty date, IN/OUT, actual time and reason. It counts only after an **administrator who did not enter it** approves it. Card taps are never edited or deleted. With only one admin account, create a second admin to approve that admin's own entries.

## ID card printing
1. Put the official PCG seal at `public/img/pcg-seal.png` (transparent PNG). The card prints without it if the file is missing.
2. Personnel list › tick people › **Print ID cards for selected**.
3. First print an **A4 test sheet** on plain paper and hold a real card over it to check size.
4. In the print dialog: paper size CR80 (54 × 86 mm), margins None, scale 100%.
5. Print all **fronts**, confirm they printed (this records them in the print log), turn the cards over, print the **backs**.
6. If text lands off-center, adjust **Shift right / Shift down** in mm and print again. Misprints: Card prints › Mark spoiled.

## Run
Start **Apache** and **MySQL** in the XAMPP Control Panel, then open http://localhost:8000 and log in with `ADMIN_EMAIL` / `ADMIN_PASSWORD` from `.env`. Change that password after the first login (Users › Edit).

The app runs on XAMPP's own Apache and PHP (`C:\xampp\php`, PHP 8.5). Port 8000 belongs to this app; port 80 stays free for other sites in `htdocs`. Do not run `php artisan serve` at the same time, because it uses the same port.

After changing `.env`, run `php artisan config:clear`. No Apache restart is needed.

## Fresh setup on another PC
Needs PHP 8.3 or newer (with `pdo_mysql` and `gd` enabled), Composer, and XAMPP (MariaDB/MySQL).
1. Start MySQL in the XAMPP Control Panel.
2. Create the database (or in phpMyAdmin, collation `utf8mb4_unicode_ci`):
```
C:\xampp\mysql\bin\mysql -u root -e "CREATE DATABASE pcg_rfid CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
```
3. Install:
```
composer install
copy .env.example .env
php artisan key:generate
# set ADMIN_PASSWORD in .env (and DB_PASSWORD if your MySQL root account has one)
php artisan migrate --seed
```
4. Set up Apache (once):
   - In `C:\xampp\php\php.ini`, enable `extension=gd` (remove the `;`). Photos are cropped with GD.
   - Copy `deploy/apache-pcg-rfid.conf` to `C:\xampp\apache\conf\extra\httpd-pcg-rfid.conf`. If the project is not in `C:\Users\Desktop\Desktop\pcg-rfid-id`, change the two paths in it.
   - Add `Include "conf/extra/httpd-pcg-rfid.conf"` at the end of `C:\xampp\apache\conf\httpd.conf`.
   - Restart Apache in the XAMPP Control Panel. Apache errors for this app go to `C:\xampp\apache\logs\pcg-rfid-error.log`.

## Notes
- Database: XAMPP MySQL/MariaDB, database `pcg_rfid`, settings in the `DB_*` lines of `.env`. Back up with phpMyAdmin (Export) or `C:\xampp\mysql\bin\mysqldump -u root pcg_rfid > backup.sql`.
- Photos and signatures are stored in `storage/app/private/personnel` and are served only to logged-in users. Back up this folder together with the database.
- Tests: `php artisan test` uses a temporary in-memory SQLite database and never touches `pcg_rfid`. To run them on MySQL, create a `pcg_rfid_test` database and run with `DB_CONNECTION=mysql` and `DB_DATABASE=pcg_rfid_test` set.
