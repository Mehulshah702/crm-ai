# SetuCRM v4: run it on your computer

This folder is the complete Laravel project. It includes:

- `vendor/` (Composer packages already installed), `composer.json` and `composer.lock`
- every new module:
  - WhatsApp Lite and its Node.js gateway
  - Kommo-style UI
  - Lead Mail with Gmail
  - Instagram, Facebook, LinkedIn and IndiaMART channels
  - Setu AI, duplicate control and the telecaller API

**It does not include** (on purpose):

- **The `.env` file:** it holds passwords and keys. Copy `.env.example` instead (step 2).
- **Any database or customer data:** you create a fresh database, and demo data can be seeded.
- **Live WhatsApp logins** (`wa-gateway/data`) and `wa-gateway/node_modules`.

## What you need

- PHP 8.2 or newer. The project was tested with PHP 8.4. Needed extensions:
  - `pdo_mysql`, `mbstring`, `openssl`, `curl`, `zip`, `gd`
  - `bcmath`, `intl`, `fileinfo`, `xml`, `ctype`, `tokenizer`
- MySQL 8 or MariaDB 10.6 or newer.
- Composer 2. This is only needed if you want to update packages: `vendor/` is already included.
- Node.js 20 or newer. This is only needed for the WhatsApp Lite gateway.

Easy installers:

| System | Option |
|---|---|
| Windows | Laragon or XAMPP with PHP 8.2+ |
| Mac | Laravel Herd plus DBngin, or Homebrew |
| Linux | `apt install php8.3 php8.3-mysql …` |

## Setup

### 1. Create a database

```sql
CREATE DATABASE setucrm CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

### 2. Environment file

```bash
cd setucrm
cp .env.example .env
php artisan key:generate
```

In `.env`, set:

```dotenv
APP_URL=http://localhost:8000
DB_DATABASE=setucrm
DB_USERNAME=root
DB_PASSWORD=your-mysql-password
```

### 3. Tables and demo data

```bash
php artisan migrate --seed
php artisan storage:link
```

This seeds the roles, the users and a demo workspace (pipelines, stages, leads). It also gives the Admin, Manager and Employee roles the permissions for the new modules. You can change them in Users → Roles: look for the Inbox, Whatsapp lite, Lead mail, Integrations, Ai, Insights, Lead duplicates and Telecaller groups. Logins (all with password `password`):

| Role | Email |
|---|---|
| Super admin | `superadmin@gmail.com` |
| Company admin | `admin@gamil.com` (spelled "gamil", as in the seeder) |
| Employees | `employee1@gmail.com` … `employee5@gmail.com` |

### 4. Run it

```bash
php artisan serve                 # http://localhost:8000
php artisan queue:work            # second terminal: background jobs
php artisan schedule:work         # third terminal: Salesbot, broadcasts, call summaries, nudges
```

### 5. Optional: WhatsApp Lite

```bash
cd wa-gateway
cp .env.example .env              # set GATEWAY_API_KEY and WEBHOOK_SECRET to two long random strings
                                  # CRM_WEBHOOK_URL=http://127.0.0.1:8000/walite/webhook
npm install
node src/index.js                 # or: npx pm2 start ecosystem.config.cjs
```

Then put the same two strings in the Laravel `.env`:

```dotenv
WALITE_GATEWAY_URL=http://127.0.0.1:3100
WALITE_GATEWAY_KEY=<GATEWAY_API_KEY>
WALITE_WEBHOOK_SECRET=<WEBHOOK_SECRET>
```

Run `php artisan config:clear`. Then in SetuCRM, open Chats → WhatsApp Lite → Numbers, add a number and scan the QR code with WhatsApp on the phone (Linked devices).

## Where things are

| Feature | Code | Menu |
|---|---|---|
| UI styles, advanced search, card fields, stage colours, zoom | `app/SetuUi`, `public/assets/{css,js}/setu-*.{css,js}` | Profile → UI Style; Pipeline |
| WhatsApp Lite, templates, Salesbot, broadcasts | `app/WaLite`, `resources/views/walite`, `wa-gateway/` | Chats rail |
| Email from leads, Gmail | `app/LeadMail` | Lead → Email; Integrations |
| Instagram, Messenger, Lead Ads, LinkedIn, IndiaMART, unified inbox | `app/Social` | Chats; Integrations |
| Setu AI, Find lead (duplicates), insights, telecaller API | `app/SetuPro` | Header ✨ and Find lead; Pipeline → Work / AI & calls |

Provider registration is in `config/app.php`. Each module registers its own routes. The new tables come from the migrations dated `2026_10_29` to `2026_10_31`.

The `install-*.php` files at the project root are the scripts that patched the core views. They are already applied in this copy; do not run them.

## Settings that need outside accounts

- **AI:** after login, go to Integrations → Setu AI. Choose a provider (OpenAI, Claude, Gemini, Groq or OpenRouter), paste the key and press "Save and test connection".
- **Gmail sending:** fill `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET`, and add the redirect URI `http://localhost:8000/lead-mail/google/callback` in Google Cloud.
- **Instagram and Facebook:** fill `META_*`. The Meta webhook needs public HTTPS, so use ngrok or cloudflared locally. Integrations → Instagram includes test channels that work without Meta.
- **IndiaMART, telecaller:** set up on screen. The call simulator works without the app.

## Troubleshooting

- **"No application encryption key":** run `php artisan key:generate`.
- **Blank page or 500 error:** check `storage/logs/laravel.log`. Make sure `storage/` and `bootstrap/cache/` are writable.
- **Styles look old:** hard-refresh the browser (Ctrl/Cmd + Shift + R) and run `php artisan view:clear`.
- **Messages sent twice:** only one `schedule:work` may run.
