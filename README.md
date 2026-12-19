PARA NIMO NI LUKE HAHAHHAHAHAHAHAH

# EXTRACK

EXTRACK is the BISU repository of completed extension services. Each campus records the extension work it has finished (what was done, where, when, for whom and at what cost) and attaches the accomplishment report and photos. Nothing is requested or approved here; a record is saved as a draft and then published.

Four roles use it:

- **Extension Director**: adds, edits and publishes the records of any department of their own campus, and sees all of the campus's drafts. Drafts are private to the campus.
- **Department Uploader**: adds, edits and publishes records for their own department (college) only, and sees only that department's drafts. Set by the University President on the Users page.
- **Campus Director**: views the published records and the dashboard of their own campus.
- **University President**: views every campus, deletes a published record with a reason, reads deleted records, manages users and reference data, and reads the activity log.

What it has: a repository list with filters and search, a dashboard per role, a map of published services across Bohol, report exports (PDF and Excel), a department panel per campus, notifications, a reference data page (categories, sectors, departments) and an activity log. Reference codes look like `BAL-2026-001` (campus, year of the start date, running number) and are given when a record is published.

This guide gets it running on your own computer. It assumes Windows with Laragon.

---

## 1. Install what you need

You need these once:

| What | Why | Where to get it |
|---|---|---|
| **Laragon** (Full edition) | Gives you PHP, MySQL and Composer in one install | [laragon.org/download](https://laragon.org/download/) |
| **Node.js** (20.19 or newer) | Builds the CSS and JavaScript (`npm run build`) | Comes with Laragon Full, or [nodejs.org](https://nodejs.org/) |
| **Git** | To download the project | Comes with Laragon, or [git-scm.com](https://git-scm.com/) |

Check that Laragon's **PHP is 8.3 or newer**. In Laragon, right-click → **PHP** → **Version**. If it's older, download a newer PHP from [windows.php.net](https://windows.php.net/download/) (the x64 Thread Safe zip). Unzip it into `C:\laragon\bin\php\`, then pick it in that same menu.

The project also needs these PHP extensions: **intl, pdo_mysql, fileinfo, gd, zip**. The demo seeder draws its sample photos with **gd**. To turn them on, right-click Laragon → **PHP** → **Extensions** and make sure each is checked.

**Upload limits.** Records carry reports and photos of up to 20 MB each (the `files.max_mb` setting in `config/extrack.php`), up to 15 photos per record, and one save can send several files. PHP's defaults are much lower. In Laragon, open **Menu → PHP → php.ini**, set these lines, save, then click **Reload** (or **Stop** and **Start All**):

```ini
upload_max_filesize = 25M
post_max_size = 200M
max_file_uploads = 50
```

`upload_max_filesize` must be a little above `files.max_mb`, so EXTRACK (not PHP) rejects an oversized file with a clear message. `post_max_size` is the limit for everything sent in one save. If a save is bigger than `post_max_size`, EXTRACK shows "This file is larger than the 20 MB limit" instead of an error page. `max_file_uploads` is the number of files one save can carry (PHP's default is 20). If you raise `files.max_mb`, raise the first two.

> Not on Windows? Any setup with PHP 8.3+, Composer and MySQL (or MariaDB) works. The commands below are the same.

---

## 2. Get the code

**Option A: fork it (if you'll make changes).** On the GitHub page, click **Fork**. Then copy *your* fork's address from the green **Code** button.

**Option B: just clone it.** Use the original repository's address.

Open Laragon's **Terminal** (the **Terminal** button in Laragon) and run:

```bash
cd C:\laragon\www
git clone https://github.com/YOUR-USERNAME/EXTRAK.git
cd EXTRAK
```

Replace `YOUR-USERNAME` with your GitHub username. If you didn't fork, use `johnashborn`.

---

## 3. Set it up

Run these inside the `EXTRAK` folder, in this order.

**3.1 Start MySQL.** In Laragon, click **Start All**.

**3.2 Create the database.** In Laragon, click **Database**. It opens HeidiSQL; log in with user `root` and no password. Right-click the server on the left, choose **Create new**, then **Database**, and name it `extract`. Or from the terminal:

```bash
mysql -u root -e "CREATE DATABASE extract"
```

If your MySQL has a password, or you named the database differently, change `DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD` in `.env` (created in step 3.4).

**3.3 Set the php.ini limits.** See "Upload limits" in step 1. Do this before you try uploading files.

**3.4 Install and build.**

```bash
composer install
copy .env.example .env
php artisan key:generate
npm install
npm run build
```

On macOS or Linux, use `cp` instead of `copy`.

**3.5 Create the tables and the sample data, then start the site.**

```bash
php artisan migrate:fresh --seed
php artisan serve
```

`migrate:fresh` deletes every table before it recreates them, so only use it on a database you can lose. The seed fills in the campuses, departments, categories, sectors and Bohol's municipalities and barangays. Because `.env.example` has `APP_DEMO=true`, it also adds the demo accounts and 17 sample records (15 published, 2 drafts) with placeholder reports and photos. Those files are written under `storage/app/private/documents`.

The app runs on Philippine time (`APP_TIMEZONE=Asia/Manila` in `.env.example`; Manila is also the default if the line is missing), so dates, the year in reference codes and "x minutes ago" follow the campus clock.

Open **http://127.0.0.1:8000**. Keep the terminal open while you use the site; press `Ctrl + C` to stop it. Next time you only need **Start All** in Laragon and then `php artisan serve`.

---

## 4. Sign in

Click **Sign in** on the landing page. With `APP_DEMO=true`, the login page lists a **Sign in as** button for every active account, so you can switch roles without typing. You can also type the email and the password `password`.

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

**Turning the demo buttons off.** Set `APP_DEMO=false` in `.env` (then run `php artisan config:clear`). The login page then shows only the email and password form, and `php artisan db:seed` adds no demo accounts or records (unless `APP_ENV=local`, where the seeder always adds them). The demo accounts that already exist stay in the database, so on a real install, set `APP_ENV=production` and `APP_DEMO=false` before you seed, or switch off the `@extrack.test` users on the Users page.

**Setting the University President on a real install.** There is only ever one active President. For a real (non-demo) install, set them from the terminal:

```bash
php artisan extrack:president dr.someone@bisu.edu.ph --name="Dr. Someone"
```

If the email already has an account, it becomes the President; otherwise `--name` creates and invites the account. Any other President account is switched off. Add `--force` to skip the confirmation question.

**Behind a proxy on a real server.** With `APP_ENV=production`, EXTRACK does not trust forwarded addresses from any proxy. If the server sits behind one (a load balancer or nginx on another machine), set `TRUSTED_PROXIES` in `.env` to the proxy's address. Without it, sign-in limits count everyone as one visitor and links may use `http`.

**Scan with a phone in a local demo.** On the record form, choose **Scanned copy** and press **Scan with my phone**: a QR code appears, and the pages you photograph on the phone become the report when you save the record. The phone has to reach your laptop, so:

1. Put the phone and the laptop on the same Wi-Fi.
2. Start the server so that other devices can reach it: `php artisan serve --host=0.0.0.0 --port=8000`.
3. In `.env`, set `PHONE_SCAN_URL=http://<your laptop's IP address>:8000` (find the address with `ipconfig`), then run `php artisan config:clear`.
4. When Windows asks whether PHP may use the network, allow it (private networks).
5. Open the site on the laptop at `http://<your laptop's IP address>:8000` too, so the record form and the phone use the same address.

Without `PHONE_SCAN_URL` the QR code points at `APP_URL`, and the form warns that phones can't open localhost.

**Two things to try.** As the Balilihan CCIS uploader, add a record with a report and two photos, save it as a draft, then publish it; it gets the next `BAL-2026-0xx` code. As the President, find it in the repository, open its report, export a report and check the activity log and the map.

---

## 5. Something went wrong?

| What you see | What to do |
|---|---|
| `SQLSTATE[HY000] [2002] No connection could be made` | MySQL isn't running. Click **Start All** in Laragon. |
| `Unknown database 'extract'` | You skipped step 3.2. Create the database, then run `php artisan migrate:fresh --seed`. |
| `composer` is not recognized | Use Laragon's **Terminal**, not the normal Windows one. |
| `Your requirements could not be resolved` / PHP version error | Your PHP is older than 8.3. See step 1. |
| `ext-intl` (or another `ext-...`) missing | Turn that extension on in Laragon, PHP, Extensions, then run `composer install` again. |
| `No application encryption key` | Run `php artisan key:generate`. |
| The page is unstyled, or says the Vite manifest is missing | Run `npm install` and `npm run build`. |
| "This file is larger than the 20 MB limit" for a small file, or an upload fails with no message | The php.ini limits in step 1 are still at their defaults. Set them, reload PHP, and try again. |
| No "Sign in as" buttons | `APP_DEMO` is not `true` in `.env`, or the config is cached. Run `php artisan config:clear`. |
| Login says the credentials don't match | The account doesn't exist yet. Run `php artisan migrate:fresh --seed` (this erases the data) or invite the user from the Users page. |
| Page looks broken or old after pulling changes | Run `composer install`, `php artisan migrate` and `php artisan optimize:clear`, then refresh with `Ctrl + F5`. |
| Port 8000 is busy | Run `php artisan serve --port=8001` and open http://127.0.0.1:8001. |

---

## 6. Getting the latest changes

If you **cloned** the original repository:

```bash
git pull
composer install
npm install
npm run build
php artisan migrate
```

If you **forked** it, first click **Sync fork** on your fork's GitHub page, then run the same commands.

---

## What it's built with

Laravel 13, PHP 8.3 or newer, Blade and Alpine.js, Vite, plain CSS, MySQL, and Leaflet with OpenStreetMap for the map.
