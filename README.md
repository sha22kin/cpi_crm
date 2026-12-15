# CPI Management & Technology — Campus Administration Portal

Laravel 12 + MySQL (XAMPP). ডিজাইন `../desing/` ফোল্ডারের HTML থেকে নেওয়া।
Font: শুধু **Hind Siliguri** (`public/fonts/hind-siliguri`, লোকাল — ইন্টারনেট লাগে না)।

## চালানো (XAMPP)

1. XAMPP Control Panel থেকে **MySQL** Start করুন।
2. `start-cpi.bat` ডাবল-ক্লিক করুন (অথবা `C:\xampp\php\php.exe artisan serve`)।
3. ব্রাউজারে খুলুন: <http://127.0.0.1:8000> — লগইন পেজ আসবে।

## লগইন

- প্রত্যেক ইউজার নিজের **ইমেইল ও পাসওয়ার্ড** দিয়ে লগইন করেন। ৫ বার ভুল পাসওয়ার্ড দিলে ১ মিনিট আটকে থাকে।
- প্রথম সুপার অ্যাডমিন (বা কেউ পাসওয়ার্ড ভুলে গেলে রিসেট):

  ```bash
  C:\xampp\php\php.exe artisan cpi:admin your-email@example.com --name="আপনার নাম"
  ```

  পাসওয়ার্ড চাওয়া হবে (কমপক্ষে ৮ অক্ষর)। ইমেইলটি আগে থেকে "ইউজার ও রোল" তালিকায় থাকলে শুধু তার পাসওয়ার্ড বদলাবে।
- বাকি ইউজার: সুপার অ্যাডমিন → **ইউজার ও রোল** → নতুন ইউজার / ইউজার এডিট → পাসওয়ার্ড দিন।
  পাসওয়ার্ড না থাকা ইউজারের নিচে "পাসওয়ার্ড সেট করা হয়নি" লেখা থাকে; তারা লগইন করতে পারেন না।
- নিজের পাসওয়ার্ড: উপরের 🔑 বোতাম। লগআউট: পাশের বোতাম।
- ইউজার নিষ্ক্রিয় করলে বা পাসওয়ার্ড বদলালে তার পুরনো সেশন সঙ্গে সঙ্গে বন্ধ হয়।

### অনুমতি (সার্ভারেও যাচাই হয়)

"ইউজার ও রোল" পেজের অনুমতি (দেখা/যোগ/এডিট/মুছা/ডাউনলোড) সার্ভারেও প্রয়োগ হয়:

- কোন ডেটা কোন মডিউলের অনুমতিতে বদলানো যায় — `config/crm.php` (`modules`)।
- ইউজার, রোল ও অনুমতি শুধু সুপার অ্যাডমিন বদলাতে পারেন; কমপক্ষে একজন সক্রিয় সুপার অ্যাডমিন থাকতেই হবে।
- অনুমতি ছাড়া পাঠানো পরিবর্তন সেভ হয় না, ইউজার বার্তা দেখেন।
- পুরো ডেটার JSON (`/api/state`) শুধু সুপার অ্যাডমিন পান।

> সীমাবদ্ধতা: লগইন করা প্রত্যেক ইউজারের ব্রাউজারে পুরো ডেটা লোড হয় (মেনু অনুমতি অনুযায়ী লুকানো থাকে)। তাই শুধু বিশ্বস্ত কর্মীদের অ্যাকাউন্ট দিন।

## একসাথে কয়েকজন কাজ করলে

- অন্যদের পরিবর্তন খোলা পেজে নিজে থেকে আসে (প্রতি ১৫ সেকেন্ডে; `.env`-এ `CRM_POLL_SECONDS`)। কেউ ফর্ম/পপআপ খোলা রেখে বা টাইপ করতে থাকলে আপডেট সেটা বন্ধ হওয়া পর্যন্ত অপেক্ষা করে।
- প্রতিটি রেকর্ডের একটি ভার্সন (`revision`) আছে। আপনার পেজ পুরনো থাকা অবস্থায় অন্য কেউ একই রেকর্ড বদলালে আপনার সেভ আটকে যায়, সর্বশেষ তথ্য দেখানো হয় এবং বার্তা আসে — কারও কাজ চুপচাপ মুছে যায় না। আলাদা রেকর্ডে (যেমন ভিন্ন শিক্ষার্থীর হাজিরা) একসাথে কাজ করলে কোনো বাধা নেই।
- একটি সেভে কয়েকটি রেকর্ড থাকলে (যেমন পেমেন্ট + বিল) হয় সবগুলো সেভ হয়, নয়তো কোনোটিই না।
- ইনভয়েস নং ও শিক্ষার্থী আইডি (ST ID) দুবার ব্যবহার করা যায় না।
- কোনো বিলে মোট (মূল − ছাড় + জরিমানা)-এর বেশি টাকা জমা নেওয়া যায় না — একই বিল দুজন একসাথে আদায় করলে দ্বিতীয়টি আটকে যায়।
- মুছে ফেলা রেকর্ডের তথ্য `crm_tombstones` টেবিলে থাকে, যাতে অন্যদের খোলা পেজ থেকেও সেটা সরে যায়।

## অনলাইনে (cPanel) চালু করা

ধাপে ধাপে নির্দেশনা: **[DEPLOY.md](DEPLOY.md)**। সংক্ষেপে:

- `powershell -ExecutionPolicy Bypass -File deploy\build-package.ps1` → `deploy\out\`-এ zip, `database.sql`, `SETUP-CODE.txt`।
- production-এ নমুনা ডেটা নেই (`CRM_SAMPLE_DATA=false`); প্রথম সুপার অ্যাডমিন `/setup` পেজ থেকে (একবারই কাজ করে)।
- দৈনিক ব্যাকআপ: `php artisan cpi:backup` → `storage/app/backups/*.sql.gz` (phpMyAdmin-এ Import করে ফেরত আনা যায়)।
- লোকালে (XAMPP) `.env`-এ `CRM_SAMPLE_DATA` না থাকলে খালি ডাটাবেজে আগের মতো নমুনা ডেটা আসে।

## নতুন কম্পিউটারে সেটআপ

```bash
composer install
copy .env.example .env
C:\xampp\php\php.exe artisan key:generate
# phpMyAdmin-এ ডাটাবেজ তৈরি: cpi_crm (utf8mb4_unicode_ci)
C:\xampp\php\php.exe artisan migrate
C:\xampp\php\php.exe artisan cpi:admin your-email@example.com --name="..."
```

`composer.json`-এ platform PHP 8.2.12 (XAMPP) লক করা আছে।

## টেস্ট

```bash
C:\xampp\php\php.exe artisan test
```

লগইন, ভুল পাসওয়ার্ড আটকানো, অনুমতি অনুযায়ী সেভ, রোল পরিবর্তন রোধ, পাসওয়ার্ড পরিবর্তন, `cpi:admin` কমান্ড, এবং একসাথে কাজের নিয়ম (পুরনো পেজ থেকে সেভ আটকানো, ডুপ্লিকেট নম্বর, দুবার আদায়, পরিবর্তন পৌঁছানো) পরীক্ষা করে।

## ডেটা কীভাবে রাখা হয়

| অংশ | কোথায় |
|---|---|
| প্রতিটি কালেকশন (students, invoices, payments, staff, attendance …) | আলাদা MySQL টেবিল, প্রতি রেকর্ড এক row (`record_key`, `position`, `data` JSON) — তালিকা `config/crm.php` |
| সেটিংস (fees, feePolicy, roleMatrix, idCardSettings …) | `app_settings` টেবিল |
| লগইন অ্যাকাউন্ট (পাসওয়ার্ড hash) | `users` টেবিল — "ইউজার ও রোল" তালিকার সঙ্গে স্বয়ংক্রিয়ভাবে মিলিয়ে রাখা হয় |
| ভাষা বাছাই | ব্রাউজারের localStorage |

ব্রাউজারে কোনো পরিবর্তন হলে `public/js/cpi-sync.js` শুধু বদলানো রেকর্ডগুলো (সঙ্গে তাদের ভার্সন) `POST /api/sync`-এ পাঠায়, এবং অন্যদের পরিবর্তন `GET /api/changes?since=…` থেকে আনে।

## ফাইল

- `resources/views/portal.blade.php` — পোর্টাল পেজ; `resources/views/auth/login.blade.php` — লগইন পেজ
- `public/css/app.css`, `public/css/id-card.css`, `public/css/fonts.css`
- `public/js/app.js` — ডিজাইনের মূল স্ক্রিপ্ট
- `public/js/cpi-sync.js` — MySQL সিঙ্ক
- `public/js/cpi-i18n.js` — বাংলা মোডে ডেটা/তালিকার English মান (পেমেন্ট মেথড, পদবি, টেকনোলজি, রসিদ, আইডি কার্ড …) বাংলায় দেখায় (Google Translate থেকে, হাতে সংশোধিত)। নতুন English মান বাংলায় দেখাতে এর `DICT`-এ যোগ করুন।
- `app/Services/CrmStore.php` (ডেটা), `CrmPermissions.php` (অনুমতি), `UserDirectory.php` (অ্যাকাউন্ট সিঙ্ক)
- `app/Http/Controllers/` — `PortalController`, `AuthController`, `AccountController`
- `app/Console/Commands/CreateAdmin.php` — `cpi:admin`
- `database/migrations/`
