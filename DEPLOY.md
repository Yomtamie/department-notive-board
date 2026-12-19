# Departmental Board v1: deployment guide (cPanel)

About 30 to 40 minutes. You need: your hosting (PHP 8.0+ and MySQL), a domain, a Telegram account, and optionally Cloudflare.

## 1. Create the Telegram bot (5 min)
1. In Telegram open **@BotFather** > `/newbot` > give it a name and a username ending in `bot`.
2. Copy the **token** it gives you (keep it secret) and the **username**.
3. Optional but recommended: `/setdescription` and `/setuserpic` so staff recognise it as the hospital's bot. Also run `/setjoingroups` > Enable (needed only if you want group notices).
4. Open **@userinfobot** > Start. It shows **your numeric Telegram ID**. You will become the first Admin with it.

## 2. Create the subdomain and database (10 min)
1. cPanel > **Domains/Subdomains**: create e.g. `board.yourdomain.com`. Note its folder (for example `/home/USER/board.yourdomain.com`).
2. cPanel > **SSL/TLS Status** (or **AutoSSL**): make sure the subdomain has a valid HTTPS certificate. Telegram requires HTTPS. If you use Cloudflare, set SSL mode to **Full (strict)**.
3. cPanel > **MySQL Databases**: create a database, a user with a strong password, and add the user to the database with **All privileges**. Note the full names (they carry your cPanel prefix).
4. cPanel > **MultiPHP Manager**: set the subdomain to PHP 8.1 or newer (8.0 minimum). In **Select PHP Version > Extensions** confirm `pdo_mysql`, `curl`, `mbstring`, `openssl` are ticked.

## 3. Upload the files (5 min)
1. Upload `deptboard.zip` into the subdomain folder using cPanel **File Manager**, then **Extract** it there. You should see `index.php`, `api.php`, `bot.php`, `core/`, `modules/`, `assets/` directly inside the folder.
2. Delete the `tests/` folder and the zip file.
3. Copy `config.sample.php` to **`deptboard-config.php` one level ABOVE the subdomain folder** (for example `/home/USER/deptboard-config.php`), which is outside the public web folder, and fill it in:
   - `base_url`: `https://board.yourdomain.com`
   - `db`: the MySQL names and password from step 2
   - `bot_token`, `bot_username`: from step 1
   - `webhook_secret` and `install_key`: two long random strings you invent (24+ characters)
   - `first_admin_telegram_id`: your numeric ID
   - `hospital_name`
   If your host does not let you write outside the web folder, name it `config.php` inside the subdomain folder instead (the included `.htaccess` blocks downloading it).

## 4. Run the installer (2 min)
Open in your browser: `https://board.yourdomain.com/install.php?key=YOUR_INSTALL_KEY`

You should see numbered steps ending in "Done". It creates the tables, adds 10 starter departments, registers the Telegram webhook and locks itself. Then **delete `install.php`** in File Manager.

If the webhook step says FAILED: check the bot token and that the HTTPS address opens in a browser.

## 5. First login (2 min)
1. In Telegram open your bot > **Start** > **Share my phone number** > choose your department > type your name.
2. You become the Admin immediately. Tap **Open board**.
3. Admin > **Depts**: rename or add your real departments. Hide the ones you do not use (untick Active).

## 6. Pilot setup
1. Ask 2 or 3 department heads to open the bot and register. You (Admin) get an Approve/Reject message for each person; once a department has a head, the head also receives requests for their own department's staff.
   To make someone a head: Admin > Users > change their role to **Department head**.
2. Group notices (optional): add the bot to the department's Telegram group, then the department head sends `/linkgroup` in that group. (Admin: `/linkgroup SURG`, using the department code.)
3. Tell staff the three rules: no patient names, initials plus last 3-4 MRN digits only, no photos.

## Backups (do not skip)
- cPanel > **Backup Wizard**, or **Cron Jobs** with a nightly `mysqldump` of the database. Download a copy monthly.
- Keep `deptboard-config.php` and the zip somewhere safe (not in GitHub).

## GitHub
Commit the project **without** `config.php` / `deptboard-config.php`. Add a `.gitignore` containing `config.php`, `install.lock`. Keep the repository **private**.

## Cloudflare (optional)
Proxy (orange cloud) the subdomain, SSL mode Full (strict). Do NOT add Cloudflare Access to this subdomain: Telegram's servers must reach `bot.php`, and Cloudflare Access would block them.

## Adding a module later
1. Create `modules/yourmodule/` with `manifest.php`, `api.php` (function `yourmodule_handle($action, $user, $in)`), `view.js` (calls `DB.register('yourmodule', {render})`) and optional `schema.sql`.
2. Add `'yourmodule'` to `modules` in the config and open `install.php` again (delete `install.lock` first) to create its tables, then delete `install.php` again.
Copy the `notices` module as the starting pattern.

## Behaviour to know
- Telegram alerts contain only titles such as "New urgent consult from Surgery". Patient initials, MRN digits and question text never leave your server except to the logged-in, authorised staff inside the Mini App.
- Initials and masked MRN are cleared automatically 30 days after a consult is closed (`purge_patient_ref_days`). Exports contain timing and status only.
- Someone changes phone or Telegram account: Admin > Users > disable the old account; they register again from the new one.
- Disabling a user stops access at once. Their past activity stays in the log.

## Troubleshooting
| Problem | Check |
|---|---|
| "Open from Telegram" page | Open it from the bot's button, not a browser |
| Bot does not answer /start | Re-run the installer (delete `install.lock`), check the HTTPS address and token |
| "Server error" | cPanel > Errors / `error_log` file in the subdomain folder |
| No alerts arrive | The person must have pressed Start in the bot at least once |
| White page | PHP version below 8.0, or a missing extension |
