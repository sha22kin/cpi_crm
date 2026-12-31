# cPanel-এ চালু করার গাইড (CPI Management & Technology)

এই গাইড অনুসরণ করতে SSH/Terminal লাগবে না — শুধু cPanel-এর **File Manager**, **MySQL Databases**, **phpMyAdmin** ও **Cron Jobs**।

## আপনার যা লাগবে

`deploy\out\` ফোল্ডারে (না থাকলে নিচের "প্যাকেজ তৈরি" দেখুন):

| ফাইল | কাজ |
|---|---|
| `cpi-crm-production.zip` | পুরো অ্যাপ (vendor সহ), production `.env` তৈরি করা আছে |
| `database.sql` | খালি ডাটাবেজ — phpMyAdmin-এ Import করবেন |
| `SETUP-CODE.txt` | প্রথম সুপার অ্যাডমিন তৈরির এককালীন কোড |

> ⚠️ zip ও `SETUP-CODE.txt` গোপন রাখুন — এতে অ্যাপের গোপন চাবি (APP_KEY) ও সেটআপ কোড আছে।

## ধাপ ১ — PHP ভার্সন

cPanel → **Select PHP Version** (বা **MultiPHP Manager**) → **PHP 8.2 বা নতুন** বেছে নিন।
Extensions-এ এগুলো চালু আছে কিনা দেখুন: `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `fileinfo`, `intl`, `zlib`, `gd` (লগইনের captcha ছবির জন্য)।

## ধাপ ২ — ডাটাবেজ

1. cPanel → **MySQL Databases** → নতুন ডাটাবেজ, যেমন `cpi` (পুরো নাম হবে `cpaneluser_cpi`)।
2. নতুন ইউজার তৈরি করুন, শক্ত পাসওয়ার্ড দিন।
3. **Add User To Database** → ইউজার ও ডাটাবেজ বেছে **ALL PRIVILEGES**।
4. cPanel → **phpMyAdmin** → বাঁ দিকে নতুন ডাটাবেজ → **Import** → `database.sql` → **Import**।

## ধাপ ৩ — ফাইল আপলোড

1. cPanel → **File Manager** → আপনার হোম ফোল্ডার (`/home/cpaneluser`) — **public_html-এর ভেতরে নয়**।
2. **Upload** → `cpi-crm-production.zip`।
3. zip-এর ওপর রাইট-ক্লিক → **Extract** → ফলাফল: `/home/cpaneluser/cpi-crm/`।

## ধাপ ৪ — ডোমেইন যুক্ত করা

**বিকল্প A (প্রস্তাবিত) — সাবডোমেইন, যেমন `portal.yourdomain.com`:**
cPanel → **Domains** → **Create A New Domain** → ডোমেইন লিখুন →
"Share document root" টিক তুলে দিন → Document Root: **`cpi-crm/public`** → Submit।

**বিকল্প B — মূল ডোমেইন public_html-এই রাখতে হবে:**
1. `cpi-crm/public/`-এর **সব** ফাইল (লুকানো `.htaccess` সহ — File Manager → Settings → *Show Hidden Files*) `public_html/`-এ কপি করুন।
2. `cpi-crm/cpanel-public_html-index.php` ফাইলটি `public_html/`-এ কপি করে নাম দিন `index.php` (পুরনোটি বদলে)।

> কখনো পুরো `cpi-crm` ফোল্ডার public_html-এ রাখবেন না — তাহলে `.env` ইন্টারনেটে খুলে যেতে পারে।

## ধাপ ৫ — `.env` ঠিক করা

File Manager → *Show Hidden Files* → `cpi-crm/.env` → **Edit**। শুধু এগুলো বদলান:

```
APP_URL=https://portal.yourdomain.com
DB_DATABASE=cpaneluser_cpi
DB_USERNAME=cpaneluser_cpiuser
DB_PASSWORD=ডাটাবেজ-ইউজারের-পাসওয়ার্ড
```

শিক্ষার্থীরা "পাসওয়ার্ড ভুলে গেছেন?" থেকে ইমেইলে লিংক পায় (স্টুডেন্ট প্যানেল: `/student-panel`)। এর জন্য cPanel → **Email Accounts**-এ একটি ইমেইল (যেমন `no-reply@yourdomain.com`) খুলে `.env`-এ দিন:

```
MAIL_MAILER=smtp
MAIL_SCHEME=smtps
MAIL_HOST=mail.yourdomain.com
MAIL_PORT=465
MAIL_USERNAME=no-reply@yourdomain.com
MAIL_PASSWORD=ওই-ইমেইলের-পাসওয়ার্ড
MAIL_FROM_ADDRESS=no-reply@yourdomain.com
MAIL_FROM_NAME="CPI Management & Technology"
```

ইমেইল সেট না থাকলে লিংক যাবে না; তখন স্টাফ "স্টুডেন্ট ইউজার" পেজ থেকে শিক্ষার্থীর পাসওয়ার্ড সেট করে দেবেন।

## ধাপ ৬ — HTTPS

cPanel → **SSL/TLS Status** → ডোমেইন টিক → **Run AutoSSL**।
`.htaccess` নিজে থেকেই সব http অনুরোধ https-এ পাঠাবে।

## ধাপ ৭ — প্রথম সুপার অ্যাডমিন

1. ব্রাউজারে খুলুন `https://portal.yourdomain.com` → লগইন পেজে **"প্রথমবার? সুপার অ্যাডমিন তৈরি করুন"**।
2. `SETUP-CODE.txt`-এর কোড, আপনার নাম, ইমেইল ও পাসওয়ার্ড দিন।
3. অ্যাকাউন্ট তৈরি হলেই সেটআপ পেজ চিরতরে বন্ধ হয়ে যায় (চাইলে `.env` থেকে `CRM_SETUP_TOKEN` লাইনও মুছে দিন)।

ডেটা একদম খালি থেকে শুরু হবে — কোনো নমুনা শিক্ষার্থী/বিল/ডেমো ইউজার নেই।
প্রথমে **সেটিংস ও ডেটা** থেকে ফি-র হার, এবং **স্টুডেন্ট আইডি কার্ড → সেটিংস** থেকে প্রতিষ্ঠানের ঠিকানা/ফোন দিন।
তারপর **ইউজার ও রোল** থেকে অন্য কর্মীদের ইউজার (পাসওয়ার্ডসহ) তৈরি করুন।

> টার্মিনাল থাকলে বিকল্প: `php artisan cpi:admin you@example.com --name="আপনার নাম"`

## ধাপ ৮ — স্বয়ংক্রিয় ব্যাকআপ (Cron Jobs)

cPanel → **Cron Jobs** → **Add New Cron Job**:

| কখন | Command |
|---|---|
| Once Per Day (মিনিট `30`, ঘণ্টা `2`) | `/usr/local/bin/php /home/cpaneluser/cpi-crm/artisan cpi:backup >/dev/null 2>&1` |
| Once Per Month | `/usr/local/bin/php /home/cpaneluser/cpi-crm/artisan cpi:prune-tombstones >/dev/null 2>&1` |
| Once Per Month | `/usr/local/bin/php /home/cpaneluser/cpi-crm/artisan cpi:prune-activity >/dev/null 2>&1` |

- `cpaneluser` আপনার cPanel ইউজার নাম দিয়ে বদলান।
- PHP-র পথ হোস্টভেদে আলাদা হতে পারে (যেমন `/opt/cpanel/ea-php82/root/usr/bin/php`); হোস্টিং সাপোর্ট বা MultiPHP Manager-এ দেখে নিন।
- ব্যাকআপ জমা হয় `cpi-crm/storage/app/backups/` ফোল্ডারে (`cpi-crm-তারিখ.sql.gz`), শেষ ১৪টি রাখা হয় (`.env`-এ `CRM_BACKUP_KEEP`)।
- একই সার্ভারে থাকা ব্যাকআপ সার্ভার নষ্ট হলে হারাবে। অন্য ডিস্ক বা সিঙ্ক করা ফোল্ডার থাকলে `.env`-এ `CRM_BACKUP_COPY_DIR=/পুরো/পথ` দিন, প্রতিটি ব্যাকআপের দ্বিতীয় কপি সেখানে যাবে।
- মাঝে মাঝে File Manager থেকে একটি ব্যাকআপ নিজের কম্পিউটারে ডাউনলোড করে রাখুন।

- `.env`-এ `CRM_BACKUP_PASSWORD` দিলে ব্যাকআপ এনক্রিপ্ট হয় (`.sql.gz.enc`)। পাসওয়ার্ডটি সার্ভারের বাইরে লিখে রাখুন; হারালে ব্যাকআপ আর খোলা যাবে না।

**এনক্রিপ্ট করা ব্যাকআপ খোলা:** `php artisan cpi:backup-open ফাইলের-নাম.sql.gz.enc` (অথবা যেকোনো কম্পিউটারে `openssl enc -d -aes-256-cbc -pbkdf2 -iter 600000 -md sha256 -in FILE.enc -out FILE`)। কাজ শেষে খোলা কপিটি মুছে দিন।

**নতুন সার্ভারে ফেরত আনলে:** ব্যাকআপের শুরুতে থাকা `APP_KEY` নতুন `.env`-এ বসান। ফোন ও NID নম্বর এই চাবি দিয়ে এনক্রিপ্ট করা; চাবি না মিললে পড়া যাবে না। তাই **`APP_KEY` কখনো বদলাবেন না**।

**ব্যাকআপ থেকে ফেরত আনা:** phpMyAdmin → ডাটাবেজ → **Import** → `.sql.gz` ফাইল → Import (বর্তমান ডেটা ব্যাকআপের সময়ের অবস্থায় ফিরে যাবে)।

## পরে নতুন ভার্সন দেওয়া

1. নিজের কম্পিউটারে প্যাকেজ আবার তৈরি করুন (নিচে)।
2. আগে একটি ব্যাকআপ নিন (`cpi:backup` বা phpMyAdmin → Export)।
3. সার্ভারে `cpi-crm/.env` ও `cpi-crm/storage/` রেখে বাকি ফাইল নতুন zip থেকে বদলান (নতুন zip-এর `.env` ব্যবহার করবেন না)।
4. `cpi-crm/bootstrap/cache/`-এর `.php` ফাইলগুলো মুছে দিন।
5. ডাটাবেজে নতুন পরিবর্তন থাকলে: Terminal থাকলে `php artisan migrate --force`; না থাকলে আমাকে জানান — আলাদা SQL দেওয়া হবে।
   - স্টুডেন্ট লগইন (স্টুডেন্ট প্যানেল) ফিচারের ভার্সনে migrate **অবশ্যই** চালাতে হবে, যেমন: `/opt/alt/php82/usr/bin/php artisan migrate --force`। এটি নতুন টেবিল বানায় এবং ইমেইল থাকা পুরোনো শিক্ষার্থীদের লগইন অ্যাকাউন্ট নিজে থেকে তৈরি করে।

   - নিরাপত্তা আপডেটের ভার্সনেও migrate **অবশ্যই** লাগবে (কার্যক্রমের লগ, ২-ধাপ লগইন ও নম্বর এনক্রিপশনের জন্য; আগে ব্যাকআপ নিন); না চালালে লগইন ও সেভ কাজ করবে না।

## ২-ধাপ লগইন

এখন **বন্ধ**। চালু করতে `.env`-এ `CRM_TWO_FACTOR=true` দিন, তারপর `php artisan config:cache`। চালু থাকলে সুপার অ্যাডমিনের জন্য বাধ্যতামূলক (`CRM_REQUIRE_2FA=false` দিলে ঐচ্ছিক): প্রথম লগইনেই চালু করার পেজ আসবে। অন্য স্টাফ ও শিক্ষার্থীরা চাইলে চালু করবেন। শিক্ষার্থীর মোবাইল হারালে অফিস থেকে নতুন পাসওয়ার্ড সেট করলেই ২-ধাপ বন্ধ হয়ে যায়।

পোর্টাল → নিজের প্রোফাইল → **২-ধাপ লগইন** (বা `/security`) → পাসওয়ার্ড দিন → অথেনটিকেটর অ্যাপে QR স্ক্যান → কোড দিন → রিকভারি কোড লিখে রাখুন।
মোবাইল ও রিকভারি কোড দুটোই হারালে: অন্য সুপার অ্যাডমিন `/security` থেকে বন্ধ করে দেবেন, অথবা Terminal-এ `php artisan cpi:2fa-off you@example.com`।

## প্যাকেজ তৈরি (নিজের কম্পিউটারে)

XAMPP-এর MySQL চালু রেখে প্রজেক্ট ফোল্ডারে:

```
powershell -ExecutionPolicy Bypass -File deploy\build-package.ps1
```

প্রতিবার নতুন APP_KEY ও সেটআপ কোড তৈরি হয় — **চালু সার্ভারের `.env` কখনো নতুনটা দিয়ে বদলাবেন না**, নইলে সবাই লগআউট হয়ে যাবে।

## সমস্যা হলে

| লক্ষণ | কী দেখবেন |
|---|---|
| সাদা পেজ / 500 Error | `cpi-crm/storage/logs/laravel-তারিখ.log`; PHP ভার্সন ৮.২+ কিনা |
| "Database connection" ত্রুটি | `.env`-এর `DB_*`; ইউজারকে ডাটাবেজে যুক্ত করা হয়েছে কিনা |
| 419 / বারবার লগইনে ফেরত | `APP_URL` ঠিক https ঠিকানা কিনা; SSL চালু কিনা |
| CSS/ফন্ট আসছে না | ডোমেইনের Document Root `cpi-crm/public` কিনা (বিকল্প B-তে public ফাইল কপি হয়েছে কিনা) |
| ফোল্ডার পারমিশন | ফোল্ডার `755`, ফাইল `644`; `storage` ও `bootstrap/cache` লেখার অনুমতি |

## নিরাপত্তা চেকলিস্ট

- [ ] `.env`-এ `APP_DEBUG=false`, `APP_ENV=production` (zip-এ আগে থেকেই আছে)
- [ ] `cpi-crm` ফোল্ডার public_html-এর বাইরে
- [ ] HTTPS চালু
- [ ] প্রত্যেক কর্মীর নিজস্ব অ্যাকাউন্ট ও শক্ত পাসওয়ার্ড; চলে গেলে অ্যাকাউন্ট নিষ্ক্রিয়
- [ ] দৈনিক ব্যাকআপ cron চালু, মাঝে মাঝে ব্যাকআপ ডাউনলোড
