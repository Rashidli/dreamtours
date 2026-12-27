# DreamTour — Backups, monitoring and disaster recovery

Last reviewed: 2026-11-28. Owner: the developer + the office manager. CRM §25.

## 1. What runs where

| Part | Production | Staging |
|---|---|---|
| Code | `/var/www/dreamtourpa` (branch `phase-1-tz-fixes`) | `/var/www/staging.dreamtourpa` (branch `develop`) |
| Database | MySQL 8.4, `websites_tours` | `websites_tours_staging` |
| Uploaded files | `storage/app/public`, `storage/app` (receipts, proofs, guides) | same layout |
| Queue worker (emails) | systemd `dreamtour-queue` | `dreamtour-staging-queue` |
| Web | nginx site `dreamtourpa`, PHP 8.5-FPM, Let's Encrypt (certbot) | `staging.dreamtourpa` |
| Source code | GitHub `Rashidli/dreamtours` | same |
| Server | Hostinger VPS (Ubuntu) | same server |

Secrets live only in each `.env` (never in git). Keep a copy of the production `.env` in the office password manager.

## 2. Backups

| Backup | How often | Where | Kept |
|---|---|---|---|
| Hostinger whole-server backup | Daily (provider) | Hostinger | Provider's policy — check hPanel |
| App database dump `php artisan backup:database` | Daily 3:30 AM Toronto (scheduler) | `storage/app/backups/db-*.sql.gz` (0600) | Newest 14 |
| Before every deploy | Each deploy | `/root/backups/` (DB + `.env` + code) | Manual clean-up |
| Code | Every push | GitHub | Forever |

Important: the app dump is on the same server. If the whole server is lost, the Hostinger backup is the copy that remains. Recommended next step: copy the daily dump off the server (e.g. to a cloud bucket) once a storage account is chosen.

## 3. Monitoring — Admin › Team & access › System health

Shows: scheduler running, each scheduled job's last success/failure, queue worker check-in and waiting jobs, failed jobs, email sending mode, errors in the last 24 h, last database backup, last restore test, disk space, debug mode. Every reported error is listed once with its count; a new error (or one that comes back after "Mark fixed") raises a staff alert for people with `view-system-health` (superadmin always).

**Installed on production 2026-12-27 (`/etc/cron.d/dreamtour-production`, runs as www-data):**
```
* * * * * cd /var/www/dreamtourpa && php artisan schedule:run >> /dev/null 2>&1      (same command)
```
Without it: no reminders, seat notices, scheduled campaigns, trip-day alerts or app backups — System health shows "Scheduler: Problem".

## 4. Restore test (monthly)

```
sudo bash /var/www/dreamtourpa/scripts/restore-test.sh /var/www/dreamtourpa
```
Restores the newest app dump into a temporary database `<db>_restorecheck`, compares tables and row counts with the live database, records the result in System health and drops only the temporary database. First run (staging, 2026-11-28): 135/135 tables, restored in 7 s.

## 5. Recovery playbooks

**A. A bad deploy (site broken after an update)**
1. `cd /var/www/dreamtourpa && php artisan down`
2. `git log --oneline -5`, then `git reset --hard <previous commit>` (the pre-deploy commit is in the deploy notes / `/root/backups`).
3. If a migration ran: restore the pre-deploy DB dump from `/root/backups` (see C) — migrations here are additive, so usually the old code works with the new tables and no DB restore is needed.
4. `php artisan optimize:clear && php artisan optimize && systemctl restart dreamtour-queue && php artisan up`

**B. Data entered wrongly / deleted by mistake (one record)**
Do not restore the whole database. Restore yesterday's dump into a temporary database (as in the restore test, without dropping it), copy the needed rows back by hand, then drop the temporary database. Customer/booking records are soft-deleted (archived) and can usually be recovered in the admin.

**C. Database lost or corrupted**
1. `php artisan down`
2. `mysql -e "CREATE DATABASE websites_tours_new"` and `gunzip -c <newest dump> | mysql websites_tours_new`
3. Check counts (as the restore script does), then point `.env DB_DATABASE` to the new database (keep the broken one until checked).
4. `php artisan optimize && systemctl restart dreamtour-queue && php artisan up`
5. Anything entered after the dump time must be re-entered from emails / bank records. Tell staff the cut-off time.

**D. Whole server lost**
1. Restore the server from the Hostinger backup in hPanel (fastest), or:
2. New Ubuntu VPS → install nginx, PHP 8.5-FPM (+ mysql, gd, intl, bcmath, zip, mbstring), MySQL 8.4, composer, certbot.
3. `git clone` the repo, checkout `phase-1-tz-fixes`, restore `.env` from the password manager, `composer install --no-dev`.
4. Create the DB and user, import the newest dump; copy `storage/app` from the Hostinger backup.
5. `php artisan storage:link && php artisan optimize`; nginx site, certbot; systemd `dreamtour-queue`; the cron line above.
6. Point DNS to the new server. Target: back online within one working day.

**E. Emails not going out**
System health → "Email sending" and "Queue worker". `systemctl status dreamtour-queue`; `php artisan queue:failed` and `queue:retry all` after fixing SMTP settings.

## 6. Contacts / accounts to keep in the password manager
Hostinger (hPanel), GitHub, domain registrar / DNS, email (SMTP) provider, production `.env`, the superadmin 2FA recovery codes.
