# Scan the accomplishment report with a phone — design

Date: 2026-12-14. Status: approved by the user in conversation ("report only, sounds right, run with it").
Builds the planned feature in `docs/spec.md` §11.3 "Scan with a phone (QR code)".

## Intent and why

Campuses often have the accomplishment report only on paper and no scanner on hand. Today the uploader has to scan it somewhere, move the file to the computer and upload it. With this feature the uploader, while filling in the record form on the computer, picks "Scanned copy", then "Scan with my phone". A QR code appears. They scan it with their phone, photograph the paper report page by page, and the pages arrive on the form. When the form is saved, the pages become one PDF: the record's accomplishment report, marked Scanned copy.

Success: an uploader with only a phone and the computer can attach a multi-page paper report in a few minutes, without installing anything and without signing in on the phone.

## Goals

- Works on the add-record form and on the edit form (replacing the report, exactly like choosing a new file today).
- Covers the accomplishment report only (user decision 2026-12-14).
- Pages are joined into one PDF, so a record still has a single report file.
- The phone needs no account and no app: it opens a link from the QR code in its normal browser.

## Non-goals

- Attendance sheets and photos from the phone (report only).
- Cropping, straightening, black-and-white clean-up.
- A live camera viewfinder inside the web page (needs https; see Constraints).
- Reading the text of the report (OCR / auto-fill is a separate planned feature).

## Anti-goals (failure even if it "works")

- The phone link works for anyone other than the uploader's own phone, or keeps working after the form is saved.
- One user's scanned pages can reach another user's record.
- Abandoned scans pile up in storage forever.
- The existing upload path (choose a file) gets harder or changes behaviour.

## Constraints

- Laravel 13 / PHP 8.5, Blade + Alpine, plain CSS, Eloquent only, thin controllers (logic in Actions/Services), PSR-12, pint on changed files only. Tests with `vendor/bin/phpunit` (in-memory SQLite), `Storage::fake` for files.
- **The record may not exist yet.** A draft cannot be saved without a report, so the scan lives in a temporary *scan session* that the form references when it is saved.
- **The phone is not signed in.** Access is by an unguessable token in the link.
- **Camera access.** A live viewfinder (`getUserMedia`) only works on https or localhost. The phone reaches a local demo over plain http at the laptop's network address, so the phone page uses a file input with `accept="image/*" capture="environment"`, which opens the phone's own camera app and works over http.
- **The phone must reach the server.** On the BISU server this is the normal site address. In a local demo the phone and laptop must be on the same Wi-Fi, the app must listen on the network (e.g. `php artisan serve --host=0.0.0.0`) and the QR code must use the laptop's network address, not `localhost` (`.env` has `APP_URL=http://localhost:8000`).
- The report file limit is `extrack.files.max_mb` (20 MB). The joined PDF must stay under it.
- GD and exif are installed; there is no PDF library and no QR library yet.

## Approaches considered

1. **Phone's own camera app through a file input, pages uploaded one by one to a scan session, joined into a PDF on save (chosen).** Works over plain http on any phone, no app; the computer shows pages as they arrive. Cost: no in-page viewfinder or edge detection.
2. **Live viewfinder in the page (`getUserMedia`).** Nicer capture UI, but blocked on plain http, so it fails in every local demo and needs https on the BISU server. Rejected for now.
3. **Phone uploads a finished PDF made by a scanner app.** No server-side joining, but requires installing an app and the user explicitly wanted the camera. Rejected.

## The design as the user meets it

### On the computer (report step of the record form)

Under "Is the report a soft copy or a scanned copy?", choosing **Scanned copy** shows two ways to provide the file: the existing file input ("Choose a file") and a button **Scan with my phone**. Soft copy shows only the file input, as today.

"Scan with my phone" opens a panel on the form (not a new page):

- A QR code, the line "Scan this with your phone's camera. The link works for 15 minutes.", and the link as text underneath so it can be typed.
- A live status: "Waiting for your phone…", then "Phone connected", then "3 pages received", then "Your phone sent 3 pages. They will be saved as the report when you save this record."
- Buttons **Start over** (ends this session, new QR code) and **Cancel** (back to choosing a file).

While a scan is in use, the file input is not required. If the uploader both chooses a file and has scanned pages, the chosen file wins and the scan is ignored (the panel says so); builder may instead disable one of the two — builder's call, as long as it is unambiguous.

If the form comes back with validation errors, the scan is kept: the panel reappears with "3 pages received" and nothing has to be rescanned.

### On the phone

A plain mobile page (EXTRACK logo, no navigation, no sign-in), titled with the record's title if known, otherwise "Accomplishment report":

- **Take a photo of page 1** — opens the camera app. After each photo the page shows thumbnails of all pages so far, numbered.
- **Add next page**, **Retake** (replace the last page), and a remove control on each thumbnail.
- **Send to computer** — finishes the scan; the page then says "Sent. You can put your phone away." and stops accepting pages.
- Each page uploads as soon as it is taken, so the computer's count updates live. Upload progress and a clear retry message on failure.

### Rules

- **Who:** anyone allowed to create the record (or edit it, on the edit form) can start a scan session; the session belongs to that user.
- **Single phone:** the first device that opens the link claims the session (cookie bound to the session). Another device opening the same link sees "This link is already in use on another phone."
- **Time limits:** the link must be opened within 15 minutes of creation. Once claimed, the phone can keep sending pages for up to 60 minutes. After "Send to computer", nothing more is accepted.
- **Ends on save:** saving the form consumes the session; the link then shows "This scan has been saved to the record." A consumed or expired session can never be reused.
- **Pages:** images only; at most 30 pages (config). Each page is downscaled on the phone before upload (long edge at most 2400 px since 2026-12-19, when the scanner was added; JPEG) to keep uploads fast and the PDF under the 20 MB limit; the server re-encodes each page with GD to a clean JPEG (applying EXIF orientation, dropping metadata) and rejects anything that is not an image.
- **The PDF:** one page per photo, in page order, named `<record title> – scanned report.pdf` (filename-safe). Stored as the record's accomplishment report with copy type Scanned, through the same path as an uploaded report (same document kind, same activity logging, replaces the old report on edit exactly as an uploaded file does).
- **Clean-up:** page files of expired or consumed sessions are deleted. Consumed: right after the PDF is made. Expired: by a scheduled prune (and/or opportunistically when a new session is created) — builder's call on the mechanism, but nothing may be left behind indefinitely.
- **Phone address:** a config value (env `PHONE_SCAN_URL`, falling back to `APP_URL`) is the base of the QR link. If its host is `localhost` or `127.0.0.1`, the panel also shows a short note for IT: "Phones can't open localhost. Set PHONE_SCAN_URL to this computer's network address." README explains the local demo setup (same Wi-Fi, listen on the network, set PHONE_SCAN_URL, allow the firewall prompt).

## Decided how (controller's calls, stated to the user)

- Scan sessions in a new table (owner, optional record, hashed token, claimed-device marker, status open/finished/consumed, expiry times, page count); page images as private files under the local disk, e.g. `scans/{session}/…`.
- The token is long and random, stored hashed; the link is `/scan/{token}` outside the auth middleware, rate-limited.
- The computer polls a small status endpoint every few seconds (auth, owner only).
- QR code rendered server-side as inline SVG with a small Composer package (e.g. `bacon/bacon-qr-code`).
- PDF built in-house from JPEGs (JPEG pass-through into a minimal PDF writer) or with a small Composer package such as `setasign/fpdf` — builder's call; it must be unit-tested.
- `docs/spec.md` §11.3 moves this feature into the build and records "report only".
- On save, a hidden scan-session field stands in for `report_file`'s `required` rule. The joined PDF goes through the existing report path (`CreateService` / `UpdateService` / `AttachDocument`), e.g. wrapped as an uploaded file, so logging and report replacement behave exactly as for an uploaded report.
- Using a scan forces the report's copy type to Scanned.
- The session is consumed only after the record saves successfully; a failed save leaves it usable.
- If the PDF cannot be built, or comes out over the report size limit, the save fails with a validation error on the report field (scan kept).

## Left to the builder

- Exact table/column names, routes, Alpine component structure, CSS.
- How the page order is stored (filenames vs a pages table).
- Prune mechanism details (scheduled command vs opportunistic), as long as the clean-up rule holds.
- Exact rate limits.
- Wording beyond the strings quoted above, in the project's plain sentence-case voice.
