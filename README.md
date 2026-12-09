# CipherGate

A secure login system with a dashboard, plus an encryption and hashing tool, built on the RSA algorithm.
It covers both project ideas in one website.

- **Front end:** React 19, Vite, Tailwind CSS
- **Back end:** Laravel 13 (JSON API with Sanctum)
- **Database:** PostgreSQL
- **Crypto:** RSA written from scratch (PHP + GMP), AES-256-GCM, Argon2id, TOTP

| Project idea | Where in the app |
|---|---|
| (i) Login, registration, dashboard with search, security measures | Sign in, Register, Dashboard, Admin |
| (ii) Encrypt and decrypt text and files with a key k, plus hashing | Cipher Tool, Hash Tool |
| Extras | RSA Vault, X-Ray panel, Attack Lab, RSA Playground, signed audit log |

## Features

- Username and password, with a live password checklist (10+ characters, upper and lower case, number, symbol)
- Two-factor authentication with an authenticator app (Google or Microsoft Authenticator)
- Password hashing with Argon2id
- Lockout after 3 failed attempts (60 s, doubling up to 15 min)
- Password recovery with an emailed code and a recovery key
- Email alert when a new device signs in
- Protection against SQL injection, XSS and CSRF
- Dashboard with search, security score, sign-in history and trusted devices
- RSA vault: AES-256 encrypts the data, your RSA key encrypts the AES key
- Cipher Tool and Hash Tool

---

# Full run guide (Windows, PowerShell)

Run every command in **PowerShell**. Commands that need a different folder say so.
In the examples, `ciphergate` means the project folder (the one that contains `backend`, `frontend` and `docs`).

## 1. Install the requirements

| Tool | Version | Check with |
|---|---|---|
| PHP | 8.3 or newer | `php -v` |
| Composer | 2.x | `composer -V` |
| Node.js and npm | Node 20 or newer | `node -v` and `npm -v` |
| PostgreSQL | 14 or newer (tested on 16) | `psql --version` |

PHP needs these extensions turned on in `php.ini`: `gmp`, `pdo_pgsql`, `openssl`, `mbstring`, `fileinfo`.
Check them:

```powershell
php -m | findstr /i "gmp pdo_pgsql openssl mbstring fileinfo"
```

All five names must appear. If one is missing, open `php.ini` (find it with `php --ini`), remove the `;` in front of the line `extension=gmp` (or the missing name), save, and check again.

For the advertised file sizes, set `upload_max_filesize = 10M` and `post_max_size = 12M` in the same `php.ini`. The encrypted copy of a 2 MB file is slightly larger than the original. Restart PHP after changing these settings.

## 2. Open the project folder

```powershell
cd D:\Alif\OWN\ciphergate
```

Use your own path if the project is somewhere else.

## 3. Set your database password

Open `backend/.env` and make sure these lines match your PostgreSQL:

```
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=ciphergate
DB_USERNAME=postgres
DB_PASSWORD=your_postgres_password
```

If `backend/.env` does not exist, create it first:

```powershell
cd backend
copy .env.example .env
php artisan key:generate
cd ..
```

Then edit it as above. Never share your `.env` file.

## 4. Create the database

This is **one** command. It asks for your PostgreSQL password. Copy the whole line.

```powershell
& "C:\Program Files\PostgreSQL\16\bin\createdb.exe" -U postgres ciphergate
```

If your PostgreSQL version is not 16, change `16` in the path. If the database already exists, you will see "already exists". That is fine.

## 5. Install the back end and create the tables

```powershell
cd backend
```

```powershell
composer install
```

```powershell
php artisan migrate
```

## 6. Build the front end

```powershell
cd ../frontend
```

```powershell
npm install
```

```powershell
npm run build
```

The build is saved into `backend/public/spa`, and Laravel serves it. So you only need to run one server.

## 7. Start the app

```powershell
cd ../backend
```

```powershell
php artisan serve --port=8765
```

Open <http://localhost:8765> in your browser. Keep the PowerShell window open while you use the app. Press `Ctrl+C` in it to stop the server.

## 8. First use

1. Click **Register** and fill in the form. The password checklist must be all green.
2. Write down the **recovery key**. It is shown only once.
3. Scan the QR code with Google or Microsoft Authenticator, type the 6-digit code, and press **Verify**.
4. You land on the Dashboard. Try **RSA Vault**, **Cipher Tool** and **Hash Tool** from the top menu.

To make yourself an administrator (adds the **Admin** page), run this in the `backend` folder:

```powershell
php artisan ciphergate:make-admin your_username
```

## 9. Run the tests

Tests use an in-memory SQLite database, so they never touch your real data (needs the `pdo_sqlite` extension).

```powershell
cd backend
```

```powershell
php artisan test
```

## 10. Daily use (after the first setup)

You only need these two commands each time:

```powershell
cd D:\Alif\OWN\ciphergate\backend
```

```powershell
php artisan serve --port=8765
```

Make sure the PostgreSQL service is running (open **Services**, find `postgresql-x64-16`, and start it if it is stopped).

## 11. Changing the front end (optional)

After you edit anything in `frontend/src`, rebuild:

```powershell
cd frontend
npm run build
```

For live reload while developing, keep the Laravel server running on 8765, then in a second PowerShell window:

```powershell
cd frontend
npm run dev
```

Open the address Vite prints (usually <http://localhost:5173>). It forwards API calls to port 8765.

---

# Cipher Tool and Hash Tool

Sign in, then open **Cipher Tool** to encrypt text or any file (max 2 MB) with your own key k, and decrypt it again with the same key.
Encrypted text starts with `CG1.` and encrypted files get the `.cgv` extension. Three wrong keys in a row lock the tool for a minute.
**Hash Tool** gives SHA-256, SHA-512, SHA3-256 and MD5 of text or a file, and can check them against an expected hash.

The Cipher Tool mixes your key with a secret derived from `APP_KEY` in `backend/.env`. Decryption requires both your key and that installation's secret.
**Back up `APP_KEY`.** If it changes, files encrypted earlier can never be opened.

# Demo mode

`CIPHERGATE_DEMO=true` in `backend/.env` turns on the X-Ray panel, Attack Lab and Demo Mailbox.
The Demo Mailbox requires a signed-in administrator. Keep demo mode disabled outside classroom or local use.
Restart the server after changing `.env`.

For real email, set `MAIL_MAILER=smtp` and the `MAIL_*` values in `.env` with your own mail app password.

# About CSRF (419 "CSRF token mismatch")

CSRF is a fake request sent by another website using your logged-in browser. Every state-changing request in CipherGate must carry a secret token that other sites cannot read.
In the **Attack Lab**, "Send forged request" leaves the token out on purpose, so 419 there means the protection works.
If you see 419 during normal use, the page was open too long: refresh it (F5) and try again.

# Troubleshooting

| Problem | Fix |
|---|---|
| `-U : The term '-U' is not recognized` | The database command is one line starting with `&`. Copy the whole line. |
| `Could not open input file: artisan` | You are in the wrong folder. Run `cd backend` first. |
| `could not find driver` | Enable `pdo_pgsql` in `php.ini` (step 1). |
| `Class "GMP" not found` or similar | Enable the `gmp` extension in `php.ini` (step 1). |
| `password authentication failed` | `DB_PASSWORD` in `backend/.env` is wrong. |
| `database "ciphergate" does not exist` | Do step 4. |
| `Connection: sqlite ... no column named username` | An old server is still running with SQLite settings. Find it with `Get-NetTCPConnection -LocalPort 8765 -State Listen`, stop it with `Stop-Process -Id <OwningProcess> -Force`, then start `php artisan serve --port=8765` again. Restart the server after every `.env` change. |
| Port 8765 already in use | Stop the other program, or use another port. Update the proxy target in `frontend/vite.config.js` if you use Vite. |
| `vendor/autoload.php` not found | Run `composer install` in `backend`. |
| Blank page or "Build the frontend first" | Run `npm run build` in `frontend`. |
| 419 CSRF token mismatch while using the app normally | Refresh the page (F5). Also open the site as `localhost:8765`, not `127.0.0.1:8765`. |
| Old files cannot be decrypted | `APP_KEY` changed. Restore your backed-up `APP_KEY` in `.env`. |

# Where the code is

| Path | Contents |
|---|---|
| `backend/app/Crypto` | RSA, AES envelope, Cipher Tool, TOTP |
| `backend/app/Services` | Lockout, audit log, notifications, X-Ray |
| `backend/app/Http` | Controllers and security middleware |
| `backend/routes` | API routes and the page that serves the React app |
| `backend/tests` | Automated tests |
| `frontend/src` | React pages |
| `docs` | Report, slides, viva sheet, screenshots |
