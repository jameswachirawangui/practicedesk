# PracticeDesk

Time, budgets and engagement control for audit, accounting and advisory firms. Each firm uses it under its own name, logo and colour, with its data kept apart from every other firm’s.

It answers one question early: **which jobs will run over, and by how much?**

![The partner’s overview on a computer, and a staff member’s on a phone. All firms, people and figures are made up.](docs/preview.png)

## How it works

1. **Plan.** Create an engagement with a fee, a team and a total budget. The hours are shared across the service’s usual phases.
2. **Record.** People fill in one week at a time, on a computer or phone. It saves as they type, and starts from last week’s lines.
3. **Approve.** Managers approve their own team’s time or send it back with a note. Nobody approves their own, except partners, who self-certify.
4. **Judge progress.** The manager says how much of each phase is done. The forecast follows from that.
5. **Act.** The overview puts the engagements that need attention first, with the reason.

### The numbers

- **Forecast hours** for a phase = hours used ÷ share of the work done. Half done after 60 hours means 120 hours in total. Below 10% done, it assumes the budget.
- **Recovery** = fee ÷ forecast hours valued at charge-out rates.
- **Margin** = (fee − forecast cost) ÷ fee. Only partners see it.
- **Overrun** means more than 10% over, or past the budget already. **Watch** means more than 2% over, past the due date, no budget, or half the budget used with no progress recorded.
- All recorded time counts, approved or not, so warnings come early.
- Rates are fixed when time is recorded. Later rate changes don’t alter the past.

### AI timesheet drafts

Off until a partner turns it on in **Settings**, with the firm’s own OpenAI key. People then describe their week in English, Swahili or a mix, and AI suggests the lines.

- **It never saves anything.** Suggested hours have dashed borders until the person keeps or undoes them, and hours they already typed are never replaced.
- **What is sent:** their description, the week’s dates, their normal day length, and the names of the jobs and phases they may record time on. Fees, budgets, rates and other people’s work are never sent.
- **Client names** are replaced with codes, for the names it recognises. Misspelt names and people’s names go as typed. A partner can turn this off.
- **OpenAI** says it doesn’t train on API data by default, and keeps it up to 30 days to check for abuse. Each firm should check this against its client agreements.
- **Cost:** the firm’s OpenAI account pays. There is a monthly limit on drafts, and the firm should also set a spending limit in OpenAI.
- **The key** is encrypted with `APP_KEY`. Back up `APP_KEY`, because changing it means entering the key again.
- Set the model with `AI_MODEL` in `.env`. AI is always off on demo sites.

### Who can do what

| | Staff | Manager | Partner |
| --- | --- | --- | --- |
| Record own time | Yes | Yes | Yes |
| See engagements | On the team | On the team, or runs it | All |
| See fees and recovery | No | On engagements they run | All |
| See cost and margin | No | No | Yes |
| Approve time | No | Their team | Everyone else’s |
| People, rates, brand, activity | No | No | Yes |

## Run it on Windows, without WAMP

You need PHP 8.3 or later (8.6 is best), Composer, and MySQL if you want to use it. Laravel has its own small web server for development, so there is no Apache to set up.

### 1. PHP

1. Install the [Visual C++ runtime (x64)](https://aka.ms/vc14/vc_redist.x64.exe).
2. From [php.net](https://www.php.net/downloads.php?os=windows), download the **x64 Non Thread Safe** zip of the newest PHP and extract it to `C:\php`.
3. In PowerShell, create the settings file and turn on what the app needs:

```
Copy-Item C:\php\php.ini-development C:\php\php.ini
Add-Content C:\php\php.ini @('', 'extension_dir="C:\php\ext"', 'extension=curl', 'extension=fileinfo', 'extension=gd', 'extension=mbstring', 'extension=openssl', 'extension=pdo_mysql', 'extension=pdo_sqlite', 'extension=zip')
```

4. In Windows, search for “Edit the system environment variables”, open **Environment Variables**, and add `C:\php` to the top of the system `Path`.
5. Open a new terminal. `php -v` should show the new version. If it shows an old one, `where.exe php` tells you which folder comes first.

### 2. Composer

Run the installer from [getcomposer.org](https://getcomposer.org/download/) and choose `C:\php\php.exe` when it asks.

### 3. The app

```
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate
php artisan db:seed --class=DemoSeeder
php artisan serve
```

If it asks to create the database, answer yes. Until you set up MySQL, it keeps everything in one SQLite file, which is fine for trying it. On Mac or Linux, use `cp` in place of `copy`.

Open http://127.0.0.1:8000/f/mlima and sign in with password `demo-practice-2027`:

- Partner: `amina@mlima.example`
- Manager: `daniel@mlima.example`
- Staff: `brian@mlima.example`
- A second firm with its own brand, at `/f/harbour`: `joseph@harbour.example`

All names, clients and figures in the demo are invented.

### 4. MySQL

1. Install MySQL 9.7 LTS from [dev.mysql.com](https://dev.mysql.com/downloads/mysql/). In the Configurator, choose **Development Computer**, set a root password and keep the Windows service. If WAMP is still on this computer, use port **3307**, so the two don’t clash.
2. Open “MySQL Command Line Client” and run this, with a password of your own:

```
CREATE DATABASE practicedesk;
CREATE DATABASE practicedesk_test;
CREATE USER 'practicedesk'@'localhost' IDENTIFIED BY 'your-password';
GRANT ALL ON practicedesk.* TO 'practicedesk'@'localhost';
GRANT ALL ON practicedesk_test.* TO 'practicedesk'@'localhost';
```

3. In `.env`, set these, then run `migrate` and `db:seed` again:

```
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3307
DB_DATABASE=practicedesk
DB_USERNAME=practicedesk
DB_PASSWORD="your-password"
```

## Update an existing copy

Extract the new version over the old folder. Your `.env` and database stay as they are. Then run:

```
composer install
php artisan migrate
php artisan view:clear
```

## Set up a real firm

```
php artisan firm:create "Firm name" "Partner name" partner@example.co.ke
```

It prints the firm’s sign-in page and a link for the partner to choose a password. The partner then sets the logo, colour, real hourly rates, services and people in the app. A firm can have its own web address with `--domain=time.example.co.ke`.

If no partner can sign in, run `php artisan user:link partner@example.co.ke`.

## Put it online

- Point the site at the `public` folder, never the project folder.
- In `.env`: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` with https, and `SESSION_SECURE_COOKIE=true`.
- Run `composer install --no-dev`, `php artisan migrate --force` and `php artisan optimize`.
- Back up the database every day, and test restoring it.
- Never load the demo data on a real firm’s site. Its password is public.

For a public demo site, set `DEMO_MODE=true` and run `php artisan demo:reset` every night. It **erases the whole database** and reloads the made-up firms, so use a separate database.

## Change the name

Set `PRODUCT_NAME` in `.env`, and replace `public/favicon.svg` and the mark in `resources/views/components/logo.blade.php`. `SHOW_POWERED_BY=false` removes the product name from firms’ sign-in pages.

## Tests

```
php artisan test
```

They run on SQLite. To run them on MySQL, use the empty test database, because **the tests erase whatever database they use**. In PowerShell:

```
$env:DB_CONNECTION="mysql"; $env:DB_DATABASE="practicedesk_test"; php artisan test
```

Close that terminal afterwards, so nothing else uses those settings.

They check that firms can’t reach each other’s records, what each role can see and do, the timesheet and approval rules, the forecast, accounts, readable brand colours, exports, and that wrong AI answers are rejected.

## Not in version 1

Invoices, eTIMS, M-Pesa, email reminders, expenses, leave balances, two-step sign-in, and AI beyond timesheet drafts. Links for new people are copied and sent by hand.

Built on Laravel 13, which gets security fixes until March 2028.

## Copyright

© 2027 Fledge Solutions Limited. All rights reserved. This code is public so it can be read. Please ask before you copy, use or sell any of it. The Archivo font is under the SIL Open Font License, in `public/fonts/LICENSE.txt`.
