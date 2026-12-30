PARA NIMO NI LUKE HAHAHHAHAHAHAHAH

# EXTRACK

EXTRACK is the BISU repository of completed extension services. Each campus records the extension work it has finished (what was done, where, when, for whom and at what cost) and attaches the accomplishment report and photos. Nothing is requested or approved here; a record is saved as a draft and then published.

Four roles use it:

- **Extension Director**: adds, edits and publishes the records of any department of their own campus, and sees all of the campus's drafts. Drafts are private to the campus.
- **Department Uploader**: adds, edits and publishes records for their own department (college) only, and sees only that department's drafts. Set by the University President on the Users page.
- **Campus Director**: views the published records and the dashboard of their own campus.
- **University President**: views every campus, deletes a published record with a reason, reads deleted records, manages users and reference data, and reads the activity log.

What it has: a repository list with filters and search, a dashboard per role, a map of published services across Bohol, report exports (PDF and Excel), a department panel per campus, notifications, scanning paper reports with a phone, light and dark mode, a reference data page (categories, sectors, departments) and an activity log. Reference codes look like `BAL-2026-001` (campus, year of the start date, running number) and are given when a record is published.

The University President sets school years and targets on the **Targets** page (Administration section of the sidebar). Each campus's Extension Director divides the campus target among its departments on the **Department targets** page.

This guide gets it running on your own computer. It assumes Windows with Laragon. The first install mostly waits on downloads; after that, starting it takes two steps (see [Starting it again](#5-starting-it-again)).

1. [Install what you need](#1-install-what-you-need)
2. [Get the code](#2-get-the-code)
3. [Set it up](#3-set-it-up)
4. [Sign in](#4-sign-in)
5. [Starting it again](#5-starting-it-again)
6. [Scan with your phone](#6-scan-with-your-phone)
7. [Getting the latest changes](#7-getting-the-latest-changes)
8. [Something went wrong?](#8-something-went-wrong)
9. [Running the tests](#9-running-the-tests)
10. [Putting it on a real server](#10-putting-it-on-a-real-server)

---

## 1. Install what you need

You need these once:

| What | Version | Where to get it |
|---|---|---|
| **Laragon** (Full edition) | any recent one | [laragon.org/download](https://laragon.org/download/). Brings MySQL, Composer, Git and Node.js |
| **PHP** | **8.4.1 or newer** (8.5 is what we use) | See below. The PHP inside Laragon is often older |
| **Node.js** | 22.13 or newer | Comes with Laragon Full, or [nodejs.org](https://nodejs.org/) |

### Check your PHP first

Open Laragon's **Terminal** (the button in the Laragon window) and run:

```bash
php -v
node -v
```

If PHP says 8.4.1 or higher, go to step 2. If it says 8.3 or lower, `composer install` will fail, so add a newer PHP:

1. On [windows.php.net/download](https://windows.php.net/download/), find **PHP 8.5** and download the **x64 Thread Safe** zip.
2. Make a new folder in `C:\laragon\bin\php\` with the same name as the zip, for example `php-8.5.14-Win32-vs17-x64`, and unzip into it. `php.exe` must be directly inside that folder.
3. In Laragon, right-click → **PHP** → **Version**, and pick the new one.
4. Close the Terminal, open it again, and check `php -v`.

If PHP complains about `VCRUNTIME140.dll`, install Microsoft's [Visual C++ Redistributable (x64)](https://aka.ms/vs/17/release/vc_redist.x64.exe).

### Check the PHP settings

In Laragon, right-click → **PHP** → **Extensions**, and make sure these are checked: **curl, fileinfo, gd, intl, mbstring, openssl, pdo_mysql, pdo_sqlite, zip**.

Then open **PHP** → **php.ini** and check these three lines. Laragon usually sets the first two much higher, which is fine; `max_file_uploads` is normally 20 and needs changing.

```ini
upload_max_filesize = 25M
post_max_size = 200M
max_file_uploads = 50
```

Treat them as minimums. A record can carry a report, other documents and 15 photos of up to 20 MB each, all sent in one save. Save the file, then click **Stop** and **Start All** in Laragon.

> Not on Windows? Any setup with PHP 8.4.1+, Composer, Node.js and MySQL works. The commands below are the same, except `cp` instead of `copy`.

---

## 2. Get the code

In Laragon's **Terminal**:

```bash
cd C:\laragon\www
git clone https://github.com/johnashborn/EXTRAK.git
cd EXTRAK
```

If you prefer to work on your own fork, click **Fork** on the GitHub page and use your fork's address instead.

---

## 3. Set it up

Run everything in Laragon's **Terminal**, inside the `EXTRAK` folder, in this order.

**3.1 Start MySQL.** In Laragon, click **Start All**.

**3.2 Create the database.**

```bash
mysql -u root -e "CREATE DATABASE extract"
```

Or click **Database** in Laragon, log in as `root` with no password, right-click the server on the left, then **Create new** → **Database**, and name it `extract`.

**3.3 Install the packages and make your settings file.**

```bash
composer install
copy .env.example .env
php artisan key:generate
npm install
npm run build
```

`.env` holds the settings of your own computer and is never committed. If your MySQL has a password, or you gave the database another name, change `DB_PASSWORD` or `DB_DATABASE` in it now.

**3.4 Create the tables and the demo data.**

```bash
php artisan migrate --seed
```

This adds the campuses, departments, categories, sectors, Bohol's municipalities and barangays, the demo accounts, and 17 sample records (15 published, 2 drafts) with placeholder reports and photos. It also sets up two school years with targets.

**3.5 Start the site.**

```bash
php artisan serve
```

Open **http://127.0.0.1:8000**. Keep the Terminal open while you use the site, and press `Ctrl + C` to stop it.

**Starting over.** To erase everything in your database and get the demo data back:

```bash
php artisan migrate:fresh --seed
```

This deletes every record and account in that database. Uploaded files stay in `storage/app/private/documents`.

---

## 4. Sign in

Click **Sign in** on the landing page. The login page has a **Sign in as** button for every demo account, so you can switch roles without typing. You can also type an email from this list with the password `password`.

| Role | Name | Email |
|---|---|---|
| University President | Mr. Anthony M. Penaso | `president@extrack.test` |
| Extension Director, Balilihan | Sir Marc Olaguir | `extension.balilihan@extrack.test` |
| Department Uploader, Balilihan, CCIS | CCIS Uploader, Balilihan | `uploader.balilihan.ccis@extrack.test` |
| Department Uploader, Balilihan, CTAS | CTAS Uploader, Balilihan | `uploader.balilihan.ctas@extrack.test` |
| Department Uploader, Balilihan, CCJ | CCJ Uploader, Balilihan | `uploader.balilihan.ccj@extrack.test` |
| Campus Director, Balilihan | Mrs. Marietta Macalolot | `cd.balilihan@extrack.test` |
| Extension Director, Main | Extension Director of Main Campus | `extension.main@extrack.test` |
| Department Uploader, Main, CAS | CAS Uploader, Main | `uploader.main.cas@extrack.test` |
| Extension Director, Bilar | Extension Director of Bilar Campus | `extension.bilar@extrack.test` |
| Department Uploader, Bilar, CTAS | CTAS Uploader, Bilar | `uploader.bilar.ctas@extrack.test` |
| Extension Director, Calape | Extension Director of Calape Campus | `extension.calape@extrack.test` |
| Department Uploader, Calape, CF | CF Uploader, Calape | `uploader.calape.cf@extrack.test` |
| Department Uploader, Calape, CTAS | CTAS Uploader, Calape | `uploader.calape.ctas@extrack.test` |
| Extension Director, Candijay | Extension Director of Candijay Campus | `extension.candijay@extrack.test` |
| Department Uploader, Candijay, CFMS | CFMS Uploader, Candijay | `uploader.candijay.cfms@extrack.test` |
| Extension Director, Clarin | Extension Director of Clarin Campus | `extension.clarin@extrack.test` |
| Department Uploader, Clarin, CSM | CSM Uploader, Clarin | `uploader.clarin.csm@extrack.test` |

All of them use the password `password`. The two drafts belong to the Balilihan CTAS and CCIS uploaders; each draft is visible only to its own department's uploader and to the Balilihan Extension Director.

**Two things to try.** As the Balilihan CCIS uploader, add a record with a report and two photos, save it as a draft, then publish it; it gets the next `BAL-2026-0xx` code. As the President, find it in the repository, open its report, export a report and check the activity log and the map.

---

## 5. Starting it again

1. In Laragon, click **Start All**.
2. In the Terminal:

```bash
cd C:\laragon\www\EXTRAK
php artisan serve
```

Then open http://127.0.0.1:8000.

If you are changing files in `resources/css` or `resources/js`, run `npm run dev` in a second Terminal so your changes show while you work. Otherwise, run `npm run build` after each change.

---

## 6. Scan with your phone

On the record form, choose **Scanned copy** and press **Scan with my phone**. A QR code appears. Scan it with the phone's camera and photograph the pages. The phone straightens and cleans each page, and the pages are attached to the record when you save it. It works for the report and for the other documents.

The phone has to reach your laptop, so this needs a little setup:

1. Connect the phone and the laptop to the same Wi-Fi.
2. Run `ipconfig` in the Terminal and note the **IPv4 Address** of your Wi-Fi, for example `192.168.1.5`.
3. Add this line to `.env`, with your own address:

```ini
PHONE_SCAN_URL=http://192.168.1.5:8000
```

4. Start the site so other devices can open it:

```bash
php artisan config:clear
php artisan serve --host=0.0.0.0 --port=8000
```

5. If Windows asks whether PHP may use the network, allow it.
6. On the laptop, open the site at `http://192.168.1.5:8000` (your own address), not `127.0.0.1`.

The address can change when you join another Wi-Fi. If the phone stops connecting, check `ipconfig` again and update `.env`. While the site runs this way, anyone on the same Wi-Fi can open it and use the demo accounts, so use it only on a network you trust.

---

## 7. Getting the latest changes

```bash
git pull
composer install
npm install
npm run build
php artisan migrate
php artisan optimize:clear
```

If you use a fork, first click **Sync fork** on your fork's GitHub page.

---

## 8. Something went wrong?

| What you see | What to do |
|---|---|
| `Your requirements could not be resolved`, or `requires php >=8.4.1` | Your PHP is too old. See "Check your PHP first" in step 1. |
| `php -v` still shows the old version | Close the Terminal and open it again after picking the version in Laragon. |
| `ext-intl` (or another `ext-...`) missing, or `could not find driver` | Turn that extension on in Laragon (`pdo_mysql` for the driver message), then try again. |
| `composer`, `mysql` or `php` is not recognized | Use Laragon's **Terminal**, not the normal Windows one. |
| `No connection could be made` | MySQL isn't running. Click **Start All** in Laragon. |
| `Unknown database 'extract'` | Create the database (step 3.2), then run `php artisan migrate --seed`. |
| `Access denied for user 'root'` | Your MySQL has a password. Put it in `DB_PASSWORD` in `.env`. |
| `No application encryption key` | Run `php artisan key:generate`. |
| The page is unstyled, or says the Vite manifest is missing | Run `npm install` and `npm run build`. |
| The page looks old after pulling changes | Run all the commands in step 7, then refresh with `Ctrl + F5`. |
| The site looks different from everyone else's | You may be on another branch. Run `git switch main`, then the commands in step 7. |
| "This file is larger than the 20 MB limit" for a small file, or some photos are missing after saving | Check the three `php.ini` lines in step 1. |
| No "Sign in as" buttons | `APP_DEMO` is not `true` in `.env`. Fix it and run `php artisan config:clear`. |
| Login says the credentials don't match | The demo accounts aren't there yet. Run `php artisan migrate:fresh --seed` (this erases your data). |
| Port 8000 is busy | Run `php artisan serve --port=8001` and open http://127.0.0.1:8001. |
| The phone can't open the scan page | Check that both are on the same Wi-Fi and that the address in `.env` is the current one. School or public Wi-Fi often blocks devices from reaching each other; use a phone hotspot instead. |

---

## 9. Running the tests

```bash
php vendor/bin/phpunit
npm test
```

The first checks the server side, the second the phone scanner. They use their own temporary database, so your data is safe.

---

## 10. Putting it on a real server

You don't need this part to run EXTRACK on your own computer.

**Turning the demo buttons off.** Set `APP_DEMO=false` in `.env` (then run `php artisan config:clear`). The login page then shows only the email and password form, and `php artisan db:seed` adds no demo accounts or records (unless `APP_ENV=local`, where the seeder always adds them). The demo accounts that already exist stay in the database, so on a real install, set `APP_ENV=production` and `APP_DEMO=false` before you seed, or switch off the `@extrack.test` users on the Users page.

**Setting the University President on a real install.** There is only ever one active President. For a real (non-demo) install, set them from the terminal:

```bash
php artisan extrack:president dr.someone@bisu.edu.ph --name="Dr. Someone"
```

If the email already has an account, it becomes the President; otherwise `--name` creates and invites the account. Any other President account is switched off. Add `--force` to skip the confirmation question.

If the President's link is lost or expires before it is used, run the same command again to get another one. If the President forgets the password, add `--new-link`:

```bash
php artisan extrack:president dr.someone@bisu.edu.ph --new-link
```

For everyone else, the President presses **New link** beside the person's name on the Users page. The old password and any earlier link stop working.

**Before a real server goes live.** Check each of these:

- `.env`: `APP_ENV=production`, `APP_DEBUG=false`, `APP_DEMO=false`, and `APP_URL` with the real `https://` address. (Demo sign-in is off in production even if `APP_DEMO` is left on.)
- `.env`: `SESSION_SECURE_COOKIE=true`, so the sign-in cookie is sent only over https.
- The scheduler runs every minute (`php artisan schedule:run` from cron or Task Scheduler). It removes old phone scans.
- `php.ini`: `memory_limit=256M` or more for large consolidated reports, and `upload_max_filesize` and `post_max_size` large enough for a report with its photos.
- Backups of the database and of the uploaded files. EXTRACK does not make them itself.

**Behind a proxy on a real server.** With `APP_ENV=production`, EXTRACK does not trust forwarded addresses from any proxy. If the server sits behind one (a load balancer or nginx on another machine), set `TRUSTED_PROXIES` in `.env` to the proxy's address. Without it, sign-in limits count everyone as one visitor and links may use `http`.

---

## What it's built with

Laravel 13, PHP 8.4 or newer, Blade and Alpine.js, Vite, plain CSS, MySQL, and Leaflet with OpenStreetMap for the map.
