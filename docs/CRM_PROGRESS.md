# DreamTour CRM: iş jurnalı və davam etmək üçün qeydlər

> **Vəziyyət (2026-12-27):** production = staging (`8ebc73c`): dashboard, qaranlıq rejim, pul düzəlişləri, abunə düzəlişləri production-dadır. Production-da cron QOŞULUB (`/etc/cron.d/dreamtour-production`, `schedule:run`). Aşağıdakı köhnə "yalnız staging-də" və "cron yoxdur" qeydləri keçmişə aiddir. Backup: `/root/backups/*before-dashboard-release-*20261227*`. Balans xatırlatma qaydası 2026-12-28-də qoşulub (§12); e-poçt siyahısı üzrə test sahibkarın qərarı ilə sonraya saxlanılıb.

Son yenilənmə: **28 noyabr 2026**. Production = staging (`develop`): **`94e71be`**, hər şey canlıdadır (modullar 7–9, waitlist, admin redizaynı).

Bu sənəd yeni sessiyada (və ya yeni developer üçün) işi qaldığı yerdən davam etdirmək üçündür. Hər modul bitəndə yenilənir.

---

## 1. Mühit

| | Production | Staging |
|---|---|---|
| URL | https://dreamtourpa.com | https://staging.dreamtourpa.com |
| Qovluq | `/var/www/dreamtourpa` | `/var/www/staging.dreamtourpa` |
| Baza | `websites_tours` | `websites_tours_staging` |
| Git branch | `phase-1-tz-fixes` | `develop` |
| Növbə (systemd) | `dreamtour-queue` | `dreamtour-staging-queue` |

- **Stack:** Laravel 13.42, PHP 8.5-FPM, MySQL 8.4 (`ONLY_FULL_GROUP_BY` aktivdir), Nginx, certbot.
- **Repo:** https://github.com/Rashidli/dreamtours
- **Admin teması:** Nazox, Bootstrap **5.1.3**. Versiyanı dəyişmə, tema 5.1 üçün yazılıb.
- **Test bazası:** `websites_tours_test`. `phpunit.xml` bu bazanı məcbur edir.
- **Backup-lar:** `/root/backups/`. Hər deploy-dan əvvəl baza, `.env` və kod (`*before-moduleN-*`).
- **Sənədlər:**
  - CRM tələbləri: `/var/www/dreamtourpa/DreamTour_CRM_Developer_Requirements.pdf`
  - Change request: `/var/www/dreamtourpa/DreamTour_Website_Developer_Change_Request.pdf`

## 2. Dəyişməz qaydalar (istifadəçinin tələbi)

1. **Production canlıdır, data silən heç bir əmr işlətmə:** `migrate:fresh/refresh/reset/rollback`, `db:wipe`, `DROP`, `TRUNCATE`, `DELETE`, overwrite edən seeder və s. Yalnız əlavə edən migration-lar.
2. **Testləri heç vaxt production qovluğunda işlətmə.** Staging-də əvvəlcə `config:clear` et. Bir dəfə keşlənmiş config staging bazasını silib.
3. **Artisan və testləri `sudo -u www-data php artisan …` ilə işlət.** Root kimi işlədəndə `storage/` və `bootstrap/cache`-də root-a məxsus fayllar yaranır və sayt sınır.
4. **Fayl sahibliyini yoxla:**
   - layihə: `root:www-data`;
   - `storage` və `bootstrap/cache`: `www-data:www-data`;
   - `.env`: 640.
5. **Server resurslarını izlə:** disk, RAM, yük.
6. **Git iş axını:** işə başlamazdan əvvəl commit və push, hər task ayrıca commit, sonda hamısını push.
7. **Admin UI qaydaları:**
   - UX/UI qaydalarına əməl et, panel həmişə istifadəçi dostu olsun;
   - siyahılarda qısa xülasə və "Details" düyməsi ilə modal;
   - `small`, `table-sm` və `-sm` inputlarla səhifə qurma, ortaq `crm-*` class-larından istifadə et (bax §5).
8. **Rəqəmlər dəqiq olmalıdır:** pul `bcmath` ilə hesablanır (`App\Support\Money`). Hesabat cəmləri filtrlənmiş sorğunun özündən SQL-də hesablanır. Hər yeni hesabat əl ilə hesablanmış ssenari testi ilə yoxlanır.

## 3. Deploy addımları (hər modul üçün eyni)

```bash
# staging-də: testlər keçib, commit olunub
cd /var/www/staging.dreamtourpa && git push origin develop && git push origin develop:phase-1-tz-fixes

# production
cd /var/www/dreamtourpa
git fetch origin && git merge-base --is-ancestor HEAD origin/phase-1-tz-fixes   # fast-forward olmalıdır
# backup: mysqldump websites_tours | gzip > /root/backups/websites_tours-before-moduleN-$TS.sql.gz ; .env ; tar kod
sudo -u www-data php artisan down --retry=30
git merge --ff-only origin/phase-1-tz-fixes
# composer.lock dəyişibsə: COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader, sonra chown
chown -R www-data:www-data storage bootstrap/cache
sudo -u www-data php artisan optimize:clear
sudo -u www-data php artisan migrate --pretend --force   # DROP/DELETE/TRUNCATE/RENAME olmamalıdır
sudo -u www-data php artisan migrate --force
sudo -u www-data php artisan permission:cache-reset && sudo -u www-data php artisan cache:clear
sudo -u www-data php artisan optimize && systemctl restart dreamtour-queue
sudo -u www-data php artisan up
# yoxla: əsas səhifələr 200, logda production.ERROR yoxdur, sahiblik qaydasındadır
```

- `migrate --pretend` 000009-da xəta verir: dry-run rejimində `insertGetId` `null` qaytarır. Bu zərərsizdir. Belə halda migration kodunu oxuyub yoxla.
- JS yoxlaması: serverdə brauzer yoxdur.
  1. `apt-get install --no-install-recommends nodejs`
  2. Səhifəni HTTP kernel vasitəsilə www-data kimi render et və stdout-a çıxar.
  3. `node --check`
  4. `apt-get purge nodejs node-undici`
- Staging-i production-dan təzələyəndə həm `storage/app/public`, həm `storage/app/private` köçürülməlidir (ödəniş skrinşotları private-dadır).

## 4. Görülən işlər

### Change request (CR 01–06): production-da
- Invoice Request düyməsi silindi.
- "Infant" etiketi əlavə olundu.
- Turlara `show_in_carousel` əlavə olundu.
- Admin tur siyahısına tarix filtrləri və sıralama gəldi.
- Toplu qalereya yükləmə əlavə olundu.
- Yeni email şablonları hazırlandı.
- Əlavə olaraq: HEIC şəkillər, link önizləmələri, 50 MB yükləmə limiti; admin qeydiyyatı bağlandı.

### CRM Faza 1

| # | Modul | Status | Əsas commit-lər |
|---|---|---|---|
| 1 | Audit log / activity history (§22) | ✅ production | `542a51f`, `6687f12` |
| 2 | Müştərilər, import, birləşdirmə (§4, §25) | ✅ production | `50f4fe1`, `2d13937` |
| 3 | Lead pipeline (§3) | ✅ production | `146a483` … `b391a3a` |
| 4 | Ödəniş jurnalı, hesabatlar, qəbzlər (§7) | ✅ production | `127f671`, `9d642b6`, `c54bf92`, `a41ad4c`, `c9041fc` |
| — | Ortaq admin CSS (oxunaqlılıq) | ✅ production | `1fea9a1` |
| 5 | Rollar və icazə redaktoru (§16) | ✅ production | `8ae96ea` |
| 5 | Çıxışa işçi təyini + My trips (§5, §12) | ✅ production | `a2906aa` |
| 6 | Sərnişin siyahısı, check-in, no-show (§11) | ✅ production | `f8be481` |
| 7 | Avtobuslar və oturacaq sxemi (§9, AT-03, AT-06) | 🟦 staging-də hazır | `e08e2be`, `5bd696d` |
| 8 | Dashboard, admin bildirişləri, lead/bron export-ları (§2, §15, §25) | 🟦 staging-də hazır | `3b3919a`, `6fbe6ae`, `352ea62` |
| 9 | Admin-dən bron, sərnişini köçürmək/ləğv etmək, capacity override (§6, §8, AT-05) | 🟦 staging-də hazır | `463fd70` |
| 9b | Gözləmə siyahısı / waitlist (§8) | 🟦 staging-də hazır | `4c89a78` |
| — | `/admin` daxil olmuşu dashboard-a yönləndirir, session regenerate | 🟦 staging | `7cfc5cd` |
| — | Vehicles & seating: yaxınlaşan tarixlər cədvəli | 🟦 staging | `5584671` |

### Modulların qısa xəritəsi (hansı kod harada)

- **Audit:**
  - `App\Support\Activity::record()`;
  - `RecordsActivity` trait: modeldə `$activityIgnore` sahələri tarixçəyə yazılmır, `saveQuietly()` heç nə yazmır;
  - cədvəl: `activity_logs` (sütunlar `actor_id`, `subject_*`, `changes` JSON).
- **Müştərilər:**
  - `App\Support\Customers` uyğunlaşdırır: e-poçt ilə, e-poçt yoxdursa telefonla;
  - `Customer::withStats()`: `total_paid` = `amount_paid`-in cəmi (xalis), `outstanding` = `outstanding_amount`-un cəmi.
- **Lead-lər:** `App\Support\Leads`, `RememberAttribution` middleware (UTM məlumatı).
- **Ödənişlər:**
  - `App\Support\BookingMoney`: `summary()`, `sync()`, `record`, `confirm`, `reject`, `refund`, `void`, `adjust`;
  - `bookings.amount_paid` = **xalis** (ödənişlər − geri qaytarmalar), `outstanding_amount` bu ledger-dən hesablanır;
  - `default_deposit_percent` = **50** (sənəd §7, Settings-dən dəyişir), `balance_due_days` = 7;
  - əmr: `crm:sync-payments [--dry-run]`.
- **Rollar:**
  - `App\Support\StaffRoles::DEFAULTS` rolları yalnız mövcud deyilsə yaradır; seeder `install(topUp: true)` işlədir;
  - `App\Support\PermissionGroups`: redaktor üçün qrid, insan dilində adlar, `ROLE_HINTS`;
  - superadmin `Gate::before` ilə bütün icazələrə malikdir.
- **Maliyyə görünürlüğü:** `view-financial-info` icazəsi. Bu icazə olmadan məbləğlər, qəbzlər, pul filtrləri və CSV-dəki pul sütunları bağlıdır. Yoxlama serverdə aparılır.
- **İşçi təyini:**
  - `departure_staff` cədvəli (rollar: leader, driver, guide, coordinator);
  - `DepartureStaffController` (`assign-departure-staff` icazəsi);
  - `MyTripsController`: tura giriş = **cari təyinat** VƏ YA `list-bookings` (ofis baxışı);
  - `users.phone` sütunu;
  - lider daxil olanda `home` onu My trips-ə yönləndirir.
- **Check-in:**
  - `App\Support\Attendance`:
    - irəli getmək üçün `check-in-passengers` kifayətdir;
    - geri qaytarmaq üçün `undo-check-in` lazımdır, yalnız öz qeydini 10 dəqiqə ərzində düzəltmək istisnadır;
    - yola düşməyə 30 dəqiqə qalanda "missing" xəbərdarlığı göstərilir.
  - `App\Support\Roster`: filtrlər, sıralama, export sütunları; liderin nüsxəsində bron statusu və pul yoxdur.
  - `App\Support\RosterExport`: csv, xlsx (openspout), pdf (dompdf); hər yükləmə activity log-a yazılır.
  - Tarixçə: `passenger_attendance_events`.
- **Avtobuslar və oturacaqlar (Modul 7):**
  - `vehicle_layouts`: şablonlar, `VehicleLayout::generate/clean/seatLabels`; layout JSON = `{rows, cols, cells[[{t, l?}]]}`, növlər: seat, leader, driver, door, aisle, empty;
  - `departure_vehicles`: tarixin avtobusları; şablonun **kopyası**, `blocked`, `seats_changed_at` (publish-dən sonrakı dəyişiklik = qaralama), `published_at`;
  - `booking_passengers.departure_vehicle_id` + `seat_number`; **unique(departure_vehicle_id, seat_number)**; `seat_notified` = qonağa son göndərilən yer;
  - `App\Support\Seating`: `place()` (bütün dəyişikliklər, kilid + toqquşma yoxlaması), `block`, `autofill`, `release` (ləğvdə), `publish`, `state` (lövhə JSON);
  - `SeatNotices::blocker`: avtobuslu tarixdə qaralama varsa e-poçt göndərilmir;
  - icazələr: `list/create/edit/delete-vehicle-layouts`, `manage-seating` (yalnız admin);
  - səhifələr: Admin › Vehicles & seating; tarix › Seating (`/admin/departures/{id}/seating`).
- **Dashboard (Modul 8a):** `App\Support\Dashboard::for($user)` — hər kart yalnız icazə varsa və öz filtrli linki ilə; bron siyahısına `booked_from/booked_to` filtri əlavə olunub.
- **Admin bildirişləri (Modul 8b):** `staff_alerts` (unique `dedupe_key`), `App\Support\Alerts` (`TYPES` = növ → icazə, `raise`, `resolve`, `listen()` model hadisələri, `checkCapacity`, `sweep`/`sweepIfDue` 10 dəq-dən bir, əmr `crm:alerts`). Header zəngi sayı göstərir, siyahı `alerts.dropdown`-dan yüklənir. Hədlər: Settings › Staff alerts; növləri açıb-söndürmək: Alerts səhifəsi (`alerts_off`). Yalnız in-app.
- **Bron nəzarəti (Modul 9):** `ManualBookingController` (yeni bron `bookings/new`, müştəri axtarışı `bookings/customer-lookup`, `movePassenger`, `cancelPassenger`); `App\Support\BookingSplit` (sərnişin öz bronuna ayrılır, `bookings.split_from_booking_id`; heç nə silinmir); `App\Support\Capacity::claim()` — yer əlavə edən bütün admin yolları buradan keçir, artıq bron yalnız `override-capacity` + səbəb ilə (activity `capacity_override`). İcazələr: `create-bookings` (admin, Sales Manager), `override-capacity` (admin).
- **Gözləmə siyahısı:** `waitlist_entries` (status waiting/offered/booked/removed, `position`), `App\Support\Waitlist` (`open`, `add`, `offer`, `booked`, `remove`, `move`, `seatsFreed` — `Alerts::checkCapacity` yer boşalanda çağırır). Sayt: `tours/{slug}/waitlist?departure=` (yalnız dolu gələcək tarix; honeypot + throttle). Admin: `Admin › Waitlist`; "Book" → `bookings/new?waitlist=ID`. E-poçt: `WaitlistSeatAvailable`. Bildirişlər: `waitlist_joined`, `waitlist_seat_free`.
- **Export-lar (Modul 8c):** `App\Support\TableExport` (csv/xlsx); `export-leads`, `export-bookings`; bron export-unda pul sütunları yalnız `view-financial-info` ilə.

### Rollar (production)

| Rol | Nə üçündür |
|---|---|
| superadmin | Hər şey (yeganə istifadəçi #1) |
| admin | Bütün CRM, texniki ayarlar istisna |
| Sales Manager | Lead-lər, müştərilər, bronlar, ödəniş qeydi |
| Content Manager | Turlar, səhifələr, kontent; bron və maliyyə yoxdur |
| Accountant | Ödənişlər, geri qaytarmalar, endirimlər, hesabatlar |
| Tour Leader | Yalnız My trips + check-in |
| editor, test | Köhnə rollar, istifadəçisi yoxdur |

### Texniki SEO (2026-11-17, production-da)

- **Branch:** `seo`, `phase-1-tz-fixes`-dən ayrılıb (modul 7–9 production-a getməsin deyə). Production-a fast-forward ilə çıxıb, `develop`-a merge olunub.
- **Kod:**
  - `App\Support\Seo`: canonical (APP_URL + path, query-siz) və JSON-LD. Sayt üzrə TravelAgency + WebSite; tur səhifəsində Product/TouristTrip (offers, aggregateRating), BreadcrumbList, FAQPage; Contact-da FAQPage.
  - Səhifə əlavə blokları `$seoSchema` ilə ötürür, `social_meta` hamısını çap edir.
  - `SitemapController`: `/sitemap.xml` və `/robots.txt` (production-dan başqa yerdə `Disallow: /`). `public/robots.txt` silinib.
  - `SocialImage::photo()`: turun öz şəkli 1200×630 kart olur. Xam yolu `getRawOriginal('main_image')` ilə ver, çünki accessor URL qaytarır.
  - `front.partials.data`: `gallery` göndərilmir, `galleryAlbums` yalnız Gallery səhifəsində göndərilir (~95 KB qənaət). Admin login `noindex`-dir. Testlər: `tests/Feature/SeoTest.php`.
- **nginx** (repoda deyil, backup: `/root/backups/nginx-*-before-seo-20261117-070629*`):
  - `snippets/dreamtour-performance.conf` (CSS/JS/JSON/SVG üçün gzip);
  - HSTS;
  - `/index.php` → təmiz URL;
  - statik fayllar 30 gün keşlənir, `/assets/` (admin) keşlənmir;
  - production-da `www` → `https://dreamtourpa.com` 301.

### Sayt taskları branch-ı `site-tasks` (2026-11-18; production-a çıxıb 2026-11-19, 7bfeaf2)

- Bu branch `phase-1-tz-fixes`-dən ayrılıb, `develop`-a merge olunur. Production-a `git push origin site-tasks:phase-1-tz-fixes` ilə çıxacaq.
- **Tur SEO** (f4a2a88), migrasiya `2026_11_18_000001` (əlavə edir):
  - `tour_translations.meta_title`, `meta_description`; `tour_slug_redirects` cədvəli.
  - Admin formada `admin/tours/_seo.blade.php` bloku var.
  - `TourTranslation::$slugLocked`: ad dəyişəndə slug dəyişmir.
  - Köhnə slug `TourSlugRedirect::redirectFor` ilə 301 verir (tur və book səhifələri).
  - `GeneratesSlug` trait-i əl ilə yazılmış slug-ı saxlayır (bütün 6 model üçün).
- **Tur formasının yeni dizaynı** (56bc6da):
  - İki sütun: solda bölmə kartları (`tf-section`), sağda yapışqan Publish, şəkil və bölmə menyusu.
  - Stil faylı `public/assets/css/admin-tour-form.css`-dir; `admin-crm.css`-ə toxunulmayıb, çünki develop-da da dəyişib.
  - Sahə adları dəyişməyib. Kruiz bölməsi switch-ə bağlıdır.

- **Production deploy (2026-11-19):**
  - Branch-da tur SEO, formanın yeni dizaynı, dublikat və siyahı filtrləri var.
  - Migrasiya `2026_11_18_000001` işlədilib.
  - Backup: `/root/backups/*before-site-tasks-20261119-160015*`.
- **Admin JS qeydi:** Bootstrap JS 5.0.2-dir (CDN), CSS isə 5.1.3. Bootstrap dropdown-un 5.1 imkanları işləmir. Tur siyahısının filtr menyuları öz toggle-ından istifadə edir.
- **SMTP vəziyyəti:**
  - Mail.ru (VK WorkSpace) pulsuz tarifdə xarici proqram parolu yaratmağa icazə vermir. Tarifi dəyişmək və hesaba telefon bağlamaq lazımdır.
  - Alternativ: Brevo və ya oxşar SMTP xidməti. Bunun üçün DNS-də SPF-ə `include` əlavə etmək və DKIM qeydi yaratmaq lazımdır.
  - İstifadəçi qərarı gözlənilir. Production hələ də `MAIL_MAILER=log` rejimindədir.

### Admin redizaynı, branch `admin-design` (2026-11-19, yalnız staging-də)

- **Dizayn dili:** Polaris-dən ilhamlanıb (Shopify admin), CSS tamamilə bizimdir.
  - Ümumi qat `public/assets/css/admin-ui.css` header-də sonuncu yüklənir.
  - Çərçivə: kömür rəngli menyu (#26282c), ağ üst panel.
  - Hər bölmənin öz CSS-i var: `admin-<area>.css`. Siyahı/forma nümunələri `admin-tour-form.css`-dədir (`tl-*`, `tf-*`).
- **Hazır olanlar:**
  - Tur siyahısı, tur redaktəsi (yapışqan bölmə zolağı və Save), menyu (yenidən qruplaşdırılıb), üst panel.
  - Qlobal axtarış: `admin.search`, `SearchController`.
  - Giriş səhifəsi: dəqiqədə 6 cəhd limiti, sessiya yenilənir, "remember me" yoxdur.
  - 7 paralel agentlə: Customers, Bookings, Leads, Payments, Komanda və tənzimləmələr, CMS, Kataloq və viza.
- **develop ilə merge:** Bookings, Leads və Customers səhifələrinə modul 7–9 əlavələri yeni markup-a köçürülüb (split düymələri, `capacity_override`, export, "New booking"). Menyudakı vehicles/waitlist bəndləri `Route::has` ilə yoxlanılır.
- **Ekran görüntüsü aləti:** `/opt/admin-shots` (`render.php` `APP_ROOT` qəbul edir; `shoot.py` seçimləri: `--url`, `--css2`, `--at`, `--clip`, `--click`).
- **Dashboard** (2026-11-20, `develop`-da, çünki modul 8-ə aiddir):
  - `resources/views/home.blade.php` yenidən quruldu, stil faylı `admin-dashboard.css`.
  - "Needs attention" siyahısı, neytral göstəricilər zolağı, yaxın səfərlər.
  - Doluluq oflayn saxlanmış yerlər daxil hesablanır.
  - Testlər: `DashboardTest`.
- **Faza 2 (2026-11-20), hamısı birləşdirilib.** Production xəttinə aid olanlar `admin-design`-da, modul 7–9-a aid olanlar isə yalnız `develop`-dadır.
  - **Yeni dizayn:** Roster və check-in (`admin-roster.css`, mobil, yapışqan sayğaclar), My trips (`admin-mytrips.css`), müştəri detal səhifəsinin UX-i (`admin-customerdetail.css`, "Needs attention", `Customer::leads()`), Vehicles və seating (`admin-vehicles.css`, `prompt`/`alert` əvəzinə modallar), New booking (depozit formulu `ManualBookingController::deposit()`-də), Waitlist, Alerts ("Mark all done" filtrə əməl edir).
  - **Bildiriş sistemi** (`includes/flash`, `validation_errors`, `footer`, `admin-ui.css`-in sonu):
    - uğur mesajı toast kimi çıxır, `window.dtToast()`;
    - `error`, `warning` və `info` banner kimi çıxır;
    - formada xəta olanda xülasə banneri sahələrə linklərlə göstərilir;
    - HTML atributlarındakı bütün `confirm()` çağırışları modal təsdiq pəncərəsi açır. Yeni kodda `data-confirm="Sual? Nəticə."` istifadə et, istəsən `data-confirm-button` və `data-confirm-tone` də əlavə et.
  - **Xəta səhifələri:** `resources/views/errors/*` (403, 404, 419, 429, 500, 503). Həm sayt, həm admin üçündür, heç bir include-dan asılı deyil.
  - **500 yoxlaması:**
    - Silinmiş tur və ya pickup nöqtəsi olan tarix və bronlar artıq açılır, "Deleted tour" nişanı göstərilir.
    - `Booking::tour()`/`pickupPoint()` və `BookingPassenger::pickupPoint()` artıq `withTrashed` istifadə edir.
    - Turun sətri bazadan tamamilə silinibsə, səhifə 404 qaytarır.
    - Testlər: `DeletedTourDepartureTest`, `RobustDeletedRecordsTest`, `AlertsCompleteAllTest`.
  - **Yoxlama:** staging-də 152 admin URL açıldı, 500 və PHP xətası yoxdur. Test dəstində yalnız 12 köhnə uğursuz test qalır.
- **Kiçik işlər bağlandı (2026-11-28, `develop`):**
  - skriptlərdəki `confirm()` əvəzinə `window.dtConfirm(message, onOk, {title, button, tone})` (maşın planı "Build", waitlist "Email the offer");
  - səhifələrin öz `session('message')` alert-ləri silindi, uğur mesajını yalnız footer toast-u göstərir; bron səhifəsi ortaq `validation_errors` bannerini işlədir;
  - `cms_ui/media_field`: seçilən fayl və ya yapışdırılan URL dərhal önizlənir (HEIC üçün "önizləmə saxlayandan sonra" qeydi); istifadə olunmayan `includes/media_field` silindi;
  - `capacity_override` switch görünüşündədir;
  - oturacaq CSS-i (`.seat-plan`, `.pax-chip`, `.seat-legend`, `.seat-toast`) `admin-vehicles.css`-ə köçdü, `.stop-dot` `admin-crm.css`-də qaldı (My trips da işlədir).
  - Yoxlama: testlər 12 köhnə uğursuz (yeni yox); brauzer yoxlaması `/opt/admin-shots/bin/check-tasks.py` (JS xətası yox, native dialog yox).
  - Saytın xəta səhifələri (2026-11-28): `errors/front.blade.php` saytın header/footer-i ilə; `errors/layout` admin olmayan ünvanlarda onu try/catch içində render edir, alınmasa müstəqil səhifəyə düşür. `FrontPageController::globals()` public oldu. Testlər: `FrontErrorPageTest`.
- **Production:** 2026-11-28 bir deploy ilə canlıya çıxdı (`94e71be`, backup `/root/backups/*before-full-release-20261128-091357*`). Production və `develop` yenidən eynidir; `admin-design`, `site-tasks`, `seo` kimi ayrıca xəttlərə artıq ehtiyac yoxdur.
- **Agentlər üçün qeyd:** worktree-də `vendor` staging-ə symlink olduğundan `render.php` `App\` siniflərini staging-dən yükləyir. PHP dəyişikliyini yoxlamaq üçün `/opt/admin-shots/bin/robust-render-app.php` kimi worktree autoload-u ilə işləyən skriptdən istifadə et.

### CRM Faza 2

- **Modul 2.1 Mesaj mərkəzi (§14)** production-dadır (2026-11-28, `03f85f2`, backup `*before-phase2-20261128-110615*`):
  - Cədvəllər: `message_templates` (+ `message_template_versions`, hər mətn dəyişikliyi yeni versiya), `messages` (hər cəhd: alıcı, bron, şablon versiyası, faktiki mətn, `queued/sent/delivered/read/failed/cancelled`, səbəb, `dedupe_key`, `resend_of`), `message_rules` (`payment_reminder`: 14/7/3/1 gün + son ödəniş günü, **default off**), `bookings/customers.messages_paused_at`. İcazələr: `list-messages`, `send-messages`, `edit-message-templates` (admin hamısı, Sales Manager ilk ikisi). 11 başlanğıc şablon.
  - `App\Support\Messages`: `{Customer Name}` tipli dəyişənlər (`VARIABLES`), `render`, `ineligible` (ləğv, email yox, pauza, ödəniş şablonları üçün tam ödənmiş/complimentary — AT-09), `queue`, `resend`, `dueForRule`/`runRule` (dedupe: qayda+bron+gün+səfər tarixi).
  - `App\Jobs\SendMessage`: 3 cəhd (60s, 300s), sonda `failed` + `email_failed` alert + activity. `mail.default=log` olanda status `sent`, amma "Logged only" qeydi ilə (yalan "çatdı" yoxdur).
  - `App\Listeners\LogSystemMail` (auto-discovery): avtomatik məktubları da jurnala yazır; `X-DreamTour-Message` başlığı olanları yox. **Diqqət:** `bootstrap/cache/events.php` köhnədirsə yeni listener görünmür — `event:clear` və ya `optimize`.
  - Admin: Messages › Sent messages (filtr, Details modal, Resend), Templates & reminders (qaydalar + şablon redaktoru, canlı önizləmə, versiyalar), `messages/compose?departure=` və `?bookings[]=` (roster-də "Message passengers", bron səhifəsində "Send message" + Messages kartı + Pause).
  - Əmr `messages:run-rules` (09:00 Toronto, `routes/console.php`) — scheduler cron qoşulmayınca işləmir.
  - Testlər: `MessageCentreTest` (12). Brauzer: `/opt/admin-shots/bin/check-messages.py`.

- **Modul 2.2 Qeydiyyat linkləri (§18)** production-dadır (2026-11-28, eyni deploy):
  - `registration_links` (token yalnız SHA-256 hash ilə axtarılır, `token_encrypted` aktiv linki yenidən kopyalamaq üçün), `bookings.registration_link_id`, tənzimləmələr `registration_link_minutes` (15) və `registration_link_grace_minutes` (30), icazə `manage-registration-links` (admin, Sales Manager).
  - **Qayda** (`App\Support\RegistrationLinks`): link ömrü ərzində **açılmalıdır**; açılandan sonra forma grace müddətində göndərilməlidir; göndərmədə yenidən yoxlanır (`claim()` linki kilidləyir). Single-use default. Müddəti bitən link yerləri azad etmir. Mesaj: "This registration link has expired. Request a new link."
  - İctimai: `GET /r/{token}` (throttle 20/dəq, naməlum token log-a IP ilə, token yox) → sessiyaya yazır → bron forması yalnız həmin tarixlə; özəl turlar yalnız linklə; eyni email + tarix ikinci bron yox; tanınan müştəri serverdən əvvəlcədən doldurulur (URL-də şəxsi məlumat yoxdur). Səhifə `front/pages/registration-link` (410/404).
  - Admin: Registration links (menyu + roster-də düymə): yarat, yeni link modalı (Copy, WhatsApp, geri sayım), Copy/Details/Revoke/New link, müddət tənzimləmələri (`edit-settings`).
  - Testlər: `RegistrationLinkTest` (9, AT-12 daxil).

- **Modul 2.3 Referral partnyorlar və komissiyalar (§17)** production-dadır (2026-11-28, eyni deploy; staging-də test partnyoru TESTAG10 var):
  - Cədvəllər: `partners` (kod → `/?ref=CODE`), `partner_commission_rules` (sərnişin başına sabit; partnyor/hamı × tur/qiymət diapazonu/istənilən; söndürülür, silinmir), `partner_commissions` (pending/eligible/approved/paid/reversed; `kind` commission|adjustment; `rule_snapshot`), `partner_payouts` (sübut `storage/app/private/payout-evidence`). `partner_id`: bookings, customers, leads, registration_links, users. Rol **Referral Partner** (`view-partner-portal`). İcazələr: `list-partners`, `edit-partners`, `approve-commissions`, `pay-commissions`, `assign-partners`. Default qayda: hamı üçün CA$5/sərnişin. Tənzimləmə `partner_referral_days` (30).
  - `App\Support\Commissions`: qazanılır = confirmed/completed + tam ödənib; complimentary sərnişin sayılmır; tarif ilk sətirdə kilidlənir. `sync()` hər `BookingMoney::sync()`-dan sonra işləyir: ödənilməmiş sətirlər hədəfə uyğunlaşır, ödənilmiş sətirlər heç vaxt dəyişmir — fərq `adjustment` sətiri (mənfi = claw back, avtomatik approved, növbəti payout-dan çıxılır). `pay()` sətirləri kilidləyir — ikiqat ödəniş mümkün deyil.
  - `App\Support\Partners`: `?ref=` cookie (30 gün), müştəri partnyorun olur və sonrakı bronları da ona gedir; admin "assign-partners" ilə səbəb yazaraq dəyişir (activity `partner_assigned`).
  - Admin: Partners (siyahı + default tariflər), partnyor səhifəsi (göstəricilər, referral link, login yaratma, Commissions/Bookings/Rates/Payouts, Pay modalı), Commissions (status üzrə, toplu təsdiq), bron səhifəsində Partner kartı. Portal `/admin/partner`: yalnız öz məlumatı, öz qeydiyyat linkləri; ana səhifə ora yönləndirir.
  - Testlər: `PartnerCommissionTest` (9, AT-13 daxil).

- **Modul 2.4 Səfər günü planı və xatırlatmalar (§13)** staging-də (2026-11-28), production-a çıxmayıb:
  - `departure_stops` (tarixin real planı; turun marşrutundan `TripDay::prepare()` ilə — gün + `arrival_time`, qayıdış = `departure_time` və ya `+duration_minutes`, Toronto vaxtı), `departure_stop_changes` (köhnə/yeni/kim/səbəb/neçə qonaq), `tour_departures.trip_alerts_on` (default off). Tənzimləmələr `trip_return_reminder_minutes` (30,15), `trip_departure_reminder_minutes` (120). İcazə `edit-trip-times` (admin, Sales Manager, Tour Leader — rəhbər yalnız öz tarixində). Şablonlar: `stop_timing` (v2, dayanacaq dəyişənləri), `return_reminder`, `departure_reminder`; `Messages::STOP_VARIABLES`/`variablesFor()`.
  - `App\Support\TripDay`: vaxt dəyişəndə növbədəki köhnə xatırlatmalar `cancelled` olur; xatırlatma dedupe açarına vaxtın özü daxildir; yalnız öz 5 dəqiqəlik pəncərəsində gedir (gecikmiş yox); dəyişiklik bildirişindən sonra 10 dəq susur (AT-11). `SendMessage` artıq `afterCommit` ilə göndərilir.
  - Əmr `trip:send-reminders` hər dəqiqə (`routes/console.php`) — cron lazımdır.
  - UI: `/admin/departures/{id}/plan` (ofis + rəhbər, mobil): Now / Next stop / bus countdown / Still missing, dayanacaqlar, Change time modalı (±dəq düymələri, səbəb, "Tell guests"), Details, Cancel stop, Trip alerts, Changes today. My trips-də "Day plan" kartı, roster-də düymə.
  - Testlər: `TripDayTest` (6); `StaffRolesTest` gözləntisi yeniləndi (Tour Leader + edit-trip-times).

- **Modul 2.5 Bələdçi kitabxanası** staging-də (2026-11-28), production-a çıxmayıb:
  - `guides` (staff | guests, `is_published`, istiqamət, soft delete), `guide_files` (private `storage/app/private/guides`, `guides.file` route-u giriş yoxlaması ilə), `guide_tour`. İcazələr `list/create/edit/delete-guides` (admin, Content Manager; Sales Manager yalnız list).
  - `App\Support\Guides`: tura aid = birbaşa bağlı və ya turun istiqaməti/üst istiqamətləri; `canSee` (ofis icazəsi, ya da həmin turun tarixinə təyin olunmuş işçi; dərc olunmuş qonaq bələdçisi hamıya); `clean()` HTML-dən script/on*/javascript: silir.
  - Admin: Guides (Tours qrupunda), forma (CKEditor `js-editor`, fayllar, auditoriya, istiqamət, turlar). My trips-də "Guides" kartı. Sayt: `/guides/{slug}` (sitemap-də). Mesaj dəyişəni `{Trip Guides}`.
  - Testlər: `GuideLibraryTest` (4). Staging-də test bələdçisi `staging-test-guide`.

### CRM Faza 3

- **Modul 3a Xərclər və tarix üzrə mənfəət (§21)** staging-də (2026-11-28), production-a çıxmayıb:
  - `expense_categories` (15 default, söndürülür), `expenses` (departure | shared | overhead; pending → approved / rejected; approved yalnız `void` olunur — silinmir, redaktə olunmur; qəbz `storage/app/private/expense-receipts`), `expense_allocations` (bölünən xərcin hissələri; `Finance::split` bərabər və ya sərnişinə görə, qəpik qalığı ilk tarixlərə — cəm həmişə dəqiq). İcazələr `list/create/approve-expenses`, `view-finance-dashboard`, `manage-expense-categories` (admin, Accountant). Sales/Content/Leader/Partner — 403.
  - `App\Support\Finance::forDepartures()`: booked (`total_amount − discount_amount`, ləğv yox), collected (`amount_paid`, ləğv olunmuş bronlarda saxlanan pul daxil), outstanding, approved xərclər (birbaşa + bölgü), komissiyalar (reversed xaric), projected = booked − xərc − komissiya, cash position = collected − xərc − komissiya; tarix keçibsə "profit". Hamısı SQL cəmləri + bcmath.
  - UI: Accounting › Expenses (filtrlər, filtrlənmiş cəmlər, toplu təsdiq, Details modal, rədd/void səbəb ilə, kateqoriyalar), `/admin/departures/{id}/finance` (§21 nümunəsi formatında cədvəl + əməliyyatlar), roster-də "Finance" düyməsi.
  - Testlər: `FinanceTest` (5) — spesifikasiyanın nümunəsi (2400/2000/400/1450/100 → 850/450) dəqiq alınır.
- **Modul 3b Maliyyə paneli (§21)** staging-də (2026-11-28), production-a çıxmayıb: `/admin/finance` (`FinanceController`, `Finance::dashboard()`).
  - İki baza qarışmır: **səfər** göstəriciləri dövrdə yola düşən tarixlərə görə (booked, outstanding, səfər xərcləri, komissiyalar, projected); **pul və overhead** ödəniş tarixinə görə (received, refunds, net collected, overhead, reklam = "Marketing / ads"). Realized = yola düşmüş səfərlərin cash position-u; **net profit = realized − overhead** (səhifədə yazılıb).
  - Filtrlər: This month / Last month / This year / Last 12 months / Custom, tur, istiqamət (və üst istiqamət), ödəniş növü, xərc kateqoriyası, təchizatçı. Hər rəqəm əməliyyatlara aparır (Payments, Expenses, Partners, səfər cədvəli → tarix maliyyəsi).
  - Qrafik: aylar üzrə "net cash received" və "approved expenses paid" (dataviz palitrası slot 1–2, tək ox, legend, hover tooltip, cədvəl görünüşü); kateqoriya üzrə üfüqi zolaqlar. Boş səfərlər cədvəldə default gizli.
  - Eksport: Excel / CSV / PDF (xülasə + səfər cədvəli), activity `finance_exported`.
  - Testlər: `FinanceDashboardTest` (3) — dekabr ssenarisi əl ilə hesablanıb (360/60/100/260; 390/40/350; 50/20; 100/50).

- **Modul 3c Marketinq razılığı və seqmentlər (§19, §24 / CASL)** staging-də (2026-11-28), production-a çıxmayıb:
  - `customers.sms_opt_in`, `whatsapp_opt_in` (e-poçt = mövcud `marketing_opt_in`), `marketing_consents` (hər dəyişiklik: kanal, granted/withdrawn, mənbə, IP, kim; mövcud razılıqlar köçürüldü), `marketing_suppressions` (do-not-contact, email/rəqəm), `segments` (ad, AND/OR, qaydalar JSON). İcazələr `list-segments`, `edit-segments`, `manage-suppressions`.
  - `App\Support\Consent`: yeganə yazma yolu `set()` (sayt bronu, import, admin formu, unsubscribe hamısı buradan); `blocked()` — status `blocks_marketing`, opt-in yox, ünvan yox, do-not-contact, pauza; imzalı `unsubscribeUrl()`. Bron tək başına opt-in etmir.
  - `App\Support\Segments`: 16 sahə (qeydiyyat tarixi, yeni müştəri, doğum ayı, şəhər, dil, status, teq, heç bron etməyib, səfər sayı, ödəniş cəmi, son tur, tur, kateqoriya, son səfər tarixi, partnyor, mənbə), hamısı SQL; `audience()` = seqmentdə / qəbul edə bilər; `eligibleQuery()` kanal üzrə.
  - Sayt: `/unsubscribe/{customer}` (signed, GET + one-click POST, CSRF istisnası `bootstrap/app.php`), "hamısından çıx" seçimi.
  - Admin: Marketing › Segments (qurucu + canlı auditoriya + ilk 25 nəfər), Do not contact; müştəri səhifəsində kanal üzrə vəziyyət, tarixçə, "Record consent" (necə alındığı məcburi).
  - Testlər: `MarketingSegmentTest` (5). Növbəti: 3d kampaniyalar (seqment → e-poçt, CASL footer + List-Unsubscribe, göndərmə limiti, panel).

- **Modul 3d Kampaniyalar (§19)** staging-də (2026-11-28), production-a çıxmayıb:
  - `campaigns` (draft → scheduled → sending → sent | cancelled; `segment_snapshot`, `audience_count`, `rate_per_minute`), hər alıcı `messages`-də `campaign:{id}` (dedupe `campaign:{id}:{customer}`), testlər `campaign_test:{id}`. İcazələr `list/edit-campaigns` (Sales Manager), `send-campaigns` (admin). Tənzimləmə `campaign_rate_per_minute` (60).
  - `App\Support\Campaigns`: auditoriya = `Segments::eligibleQuery` (başlayan anda), dəyişənlər `{First Name}`, `{Upcoming Tours}` (hər göndərişdə yenidən hesablanır) və s.; CASL footer (göndərən + şəxsi unsubscribe) avtomatik və redaktə olunmur; gecikmə `intdiv(n, rate)*60`; `stats()` — status sayları + alıcıların 30 gün ərzində bronları/gəliri ("possible result"); açılma/klik izlənmir.
  - `SendMessage`: kampaniya məktubu göndərilməzdən əvvəl `Consent::blocked()` yenidən yoxlanır → `cancelled`. `TemplatedMessage`: `List-Unsubscribe` + `List-Unsubscribe-Post`. `Messages::queueTo()` (bronsuz göndəriş). Əmr `campaigns:dispatch-due` hər dəqiqə.
  - UI: Marketing › Campaigns (siyahı, redaktor: seqment, mövzu, mətn, dəyişənlər, canlı auditoriya + önizləmə, Send test, Send now / Schedule; hesabat: alıcılar, göndərilən, gözləyən, göndərilməyən/uğursuz, 30 günlük bronlar, Stop sending). Sent messages-də "Campaigns" filtri.
  - Testlər: `CampaignTest` (4). `docs/EMAIL_TEST_CHECKLIST.md` §9.

- **Modul 3e Kampaniya landing səhifələri (§20)** staging-də (2026-11-28), production-a çıxmayıb:
  - `landing_pages` (slug, kind single | multi | promo, status draft | published | archived, tur / turlar / seçilmiş tarix, hero desktop + mobil şəkil, `promo_price` + `promo_label`, `sections` JSON, kampaniya adı, default UTM, leads üçün satış əməkdaşı, Google Ads konversiyası `AW-…/…`, SEO, `noindex` default), `leads.landing_page_id`, `leads.campaign_name`. İcazələr `list/edit/publish-landing-pages` (admin, Content Manager; Sales Manager yalnız list).
  - `App\Support\LandingPages`: 11 bölmə növü (advantages, dates, tours, itinerary, inclusions, gallery, reviews, faq, text, form, contact); canlı tur məlumatı; boş bölmə göstərilmir; **promo qiymət yalnız göstərilir** — bron forması tarixin real qiymətini alır, səhifə bunu qiymətin altında yazır; `request()` → lead (səhifə, kampaniya, UTM: ziyarətçinin öz teqləri, yoxdursa səhifənin defaultları; tur/tarix; satış əməkdaşına təyin; müştəri; razılıq yalnız qutu işarələnəndə); `copy()`.
  - Sayt: `/lp/{slug}` (+ POST, throttle 6/dəq, honeypot `website`, şifrələnmiş başlama vaxtı ≥3 san, yalnız səhifənin tarixləri), mobil sticky Book/Ask/Call, konversiya yalnız marketinq cookie razılığı ilə (`gtag` conversion, `fbq Lead`).
  - Admin: Marketing › Landing pages (siyahı, lead sayı → `leads.index?landing=`), redaktor (hero, qiymət, bölmələr: əlavə/yuxarı/aşağı/sil, tur & tarixlər, kampaniya & leads, SEO), Preview (qaralama da), Publish / Unpublish / Archive / Clone.
  - Testlər: `LandingPageTest` (5). Staging-də nümunə: `/lp/staging-test-offer`.

- **Qonaq səfər səhifəsi (§13, Ssenari D)** staging-də (2026-11-28): `/trip/{id}?v=…&signature=…` (`GuestTripController`, `App\Support\GuestTrip`). İmza əvvəl yoxlanır, bron sonra axtarılır (ID-ləri yoxlamaq mümkün deyil); `bookings.trip_link_version` — bron səhifəsində "New link" köhnəni söndürür; səfərdən 14 gün sonra bağlanır. Göstərir: sərnişinlər, pickup + xəritə, oturacaq (yalnız plan dərc olunubsa), günlük plan + "Updated … was …", rəhbər, ofis, qalıq, qonaq bələdçiləri; staff qeydləri yox; səfər günü 5 dəqiqədən bir yenilənir. Mesaj dəyişəni `{Trip Page Link}` (stop_timing v3, trip_reminder v2, departure_reminder v2-yə avtomatik əlavə — redaktə olunmayıbsa). Testlər `GuestTripTest` (4).
- **VAXT QAYDASI — `App\Support\TripTime` (2026-11-28 düzəliş):** `tour_departures.departs_at` Toronto divar saatıdır (UTC sütununda, çevrilmədən). **Göstərmək üçün heç vaxt `->timezone()` etmə**; real anla müqayisə üçün `TripTime::instant()`. Sistem vaxtları (created_at, stop vaxtları, mesajlar) real UTC-dir və Torontoya çevrilir. Əvvəlki səhv: yeni modullar (mesaj dəyişənləri, qeydiyyat linkləri, partnyorlar, maliyyə, səfər planı) və köhnə `payments/index` gediş vaxtını 5 saat geri göstərirdi; balans xatırlatmaları və maliyyə dövr sərhədləri sürüşə bilərdi. Reqressiya: `TripTimeTest` (3). **Production-da da mesaj dəyişənləri, qeydiyyat linkləri, partnyor səhifələri və ödənişlər siyahısı təsirlənib — növbəti deploy-da düzəlir.** Davamı (eyni gün): `App\\Casts\\TripWallClock` — `departs_at`/`returns_at` Toronto Carbon kimi oxunur (divar saatı dəyişmir, yazılarkən çevrilmir), ona görə PHP-dəki bütün `isFuture/isPast/isToday/lt(now())` müqayisələri düzgündür; SQL-də `TripTime::now()` / `TripTime::today()` (≈20 yer, o cümlədən `TourDeparture::scopeUpcoming`, Alerts, Dashboard, SendSeatNotices). Əvvəl tur real gedişdən ~5 saat əvvəl "keçmiş" sayılıb bron bağlanırdı. Testlərdə `departs_at` Toronto vaxtı ilə yaradılmalıdır (`now('America/Toronto')…` və ya sətir).

### Sprint 1–2 (2026-12-08) — müştəri rəyləri, `docs/Sprint-1-and-2-changes.md`

Commit-lər: 8f476e2 (sayt), booking form, a64af1e (müştəri/partnyor), 97ddf37 (əməliyyat), beebc27 (bonuslar), 4a23078 (təhlükəsizlik), 5de3cc9 (hesabat). Testlər: `tests/Feature/Sprint*Test.php`.

- **Sayt (1, 3, 4, 7, 32–33):** `tours.auto_draft` + `tours:auto-draft` (gündə 00:15); rəylərdə "Read more"; brend sosial ikonları (`front/partials/social_icon`); şəkil adları SEO-dostu (`ImageUploadService::seoName`); telefonda 16px input, `overflow-x:clip`; köhnə qiymət üstündən xətt; newsletter (`/subscribe`, `NewsletterController`).
- **Booking forması (8–14, 13/17):** depozit/tam ödəniş seçimi (`bookings.payment_choice`; balans müddətinə daxil olanda yalnız tam); uşaq tək gedə bilməz; təcili əlaqə öz nömrən ola bilməz; sərnişin telefonu; natamam qeydiyyat → 30 dəq sonra `incomplete` lead + alert (`booking_attempts`, `BookingAttempts`).
- **Müştəri/partnyor (11, 12, 16, 28, 30, 36, 37, 40):** `leads.duplicate_of_id` / `returning_customer` nişanları; eyni e-poçt + başqa ad = yeni müştəri + "Possible same person" banneri; vCard/Word import (`ContactFileConverter`); admin axtarışında partnyorlar; `ScopeToPartner` (partnyor yalnız öz lead/müştəri/bron/linklərini görür; başqasının qeydi 404); `bookings.sold_by/approved_by/approved_at`.
- **Əməliyyat (25, 32, 33):** Admin › **Seat holds** (`seat_holds`, `SeatHolds`): son tarixli yer saxlama, müştəriyə məktub + imzalı səhifə (`/hold/{ref}`) ödəniş skrinşotu üçün, skrinşot yoxdursa son tarixdə avtomatik bitir (scheduler + alert sweep), "Create the booking…" yerləri brona köçürür. İkinci avtobus "Open its seats for booking" ilə tutumu artırır, saytda hər avtobusun boş yeri görünür (`TourDeparture::busAvailability`). Gün planı dəyişəndə leader + superadmin-ə məktub və alert (`TripDay::tellTeam`).
- **Partnyor bonusları (35):** konkret səfər tarixi üçün rate; **booster** (bir tarixdə N sərnişindən sonra hər sərnişinə +X, ən yüksək pillə; `partner_commissions.kind = bonus`, claw back qaydaları eyni); qaydanı kopyala/sil; partnyor promo kodları (`partner_promo_codes`) bronu partnyora bağlayır (qiyməti dəyişmir).
- **Təhlükəsizlik (43–47):** `FormGuard` (ictimai formalarda vaxt tələsi `meta form-ts` → `_ft`/`X-Form-Ts`, 2 san.-dən tez = bot; 2 dəq ərzində eyni göndəriş = dublikat; bloklanmış IP; honeypot və rate-limit loqu) → Admin › **Spam protection** (`abuse_events`, IP blokla). Admin › **Recently deleted** (`restore-deleted` icazəsi). **Regional Manager** rolu + istifadəçidə "Regions & tours" (`user_destinations`, `user_tours`, `ScopeToRegion`). Backup komandası var; cron lazımdır.
- **Hesabat (27, 28, 53):** kampaniya nəticələrində Delivered/Opened provayder hesabat verənə qədər "Not available", unsubscribes, konversiya, uğursuzluq səbəbləri; Admin › **Charts** (göstərici/dövr/qruplaşma, CSV); dashboard-da həftəlik bron qrafiki və lead mənbələri.
- **Gözləyir (istifadəçi):** 21 faktura nümunəsi; 29 §21 metrikaları; 51/52 WhatsApp/SMS hesabları; booster qaydalarının dəqiq təsdiqi (hazırda: bir tarix üzrə, pillə çatanda bütün sərnişinlərə); balans xatırlatma qaydası (14/7/3/1) staging-də söndürülüb — aktivləşdirmə qərarı; cron.

## 5. UI qaydaları (ortaq CSS)

- **Fayl:** `public/assets/css/admin-crm.css`. `admin/includes/header` vasitəsilə bütün admin səhifələrinə yüklənir.
- **Class-lar:**
  - `crm-tile`: cəm kartı, rəngli üst xətlə: `style="border-top:3px solid var(--bs-success)"`;
  - `crm-filters`: filtr kartı, etiketlər qalın;
  - `crm-table`: cədvəl, `.sub` boz ikinci sətir, `.amount` sağa düzülü qalın məbləğ;
  - `crm-group`, `crm-empty`.
- Bu fayl həm də bütün admin üçün kiçik mətn və `-sm` inputlara minimal ölçü təyin edir.
- **Temada olmayan class-lar:** `btn-soft-*`, `*-subtle`, `nav-tabs-custom`. Əvəzinə `btn-outline-*` və `bg-x bg-opacity-10 text-x` işlət.
- **Blade tələsi:** eyni faylda `@php(...)` inline forması ilə `@php … @endphp` blokunu qarışdırma, kompilyasiya pozulur.

## 6. Testlər

- **İşlətmək:**
  ```bash
  cd /var/www/staging.dreamtourpa
  sudo -u www-data php artisan config:clear && sudo -u www-data php artisan test
  ```
- **Əvvəldən uğursuz olan 12 köhnə test** (2026-12-28-də dəyişikliksiz kodla müqayisə edilib; meyar: "yeni uğursuz test olmasın"), o cümlədən:
  - `booking rejects more seats than available`;
  - `tour detail exposes booking anchor and posts its form`;
  - `departure and itinerary nested cruds validate relations`.
- **CRM testləri:** `ActivityLogTest`, `CustomerTest`, `CustomerImportMergeTest`, `LeadTest`, `PaymentLedgerTest`, `PaymentReportTest`, `StaffRolesTest`, `DepartureStaffTest`, `AttendanceTest`.
- Testlərdən sonra staging-də yenidən `config:cache` və `route:cache` et.

## 7. Açıq məsələlər və növbəti addımlar

- **Modul 7, 8, 9 və waitlist production-dadır** (2026-11-28; migration-lar `2026_11_16_000001`…`000006`).
- **Laravel scheduler heç yerdə işləmir** (cron yoxdur): `bookings:send-seat-notices` (hər gün 09:00) heç vaxt işə düşmür. Qoşmaq üçün istifadəçinin razılığı lazımdır (`* * * * * www-data php artisan schedule:run`), çünki qonaqlara e-poçt göndərməyə başlayacaq.
- **Modul 8:** dashboard (yalnız sayların olduğu köhnə `PageController::home`), export-lar, admin bildirişləri (§15).
- **Check-in oflayn rejimi** (§11) production-dadır (2026-11-28, `4e23f49`, backup `*before-offline-checkin-20261128-100618*`; saytın xəta səhifələri və sənəd linkləri də bu deploy-da):
  - `Attendance::apply()`: `client_id` (təkrar göndəriş bir dəfə sayılır), `client_at` (toxunma vaxtı, 3 gündən köhnə və ya gələcək vaxt qəbul edilmir), `base` (telefonun gördüyü status). Başqası oflayn toxunmadan **sonra** dəyişibsə, onun işarəsi qalır, cavab `conflict` olur. Öz undo pəncərəsi toxunma vaxtlarına görə hesablanır.
  - Endpoint JSON qaytarır (`_mark` yenidən render olunur). Səhifədə sayğaclar `#rs-roster-data` və `data-sum` atributları ilə canlı yenilənir.
  - `public/assets/js/admin-checkin.js`: localStorage növbəsi istifadəçiyə görə (`dt-checkin-queue-<user>`), aşağıda sinxron zolağı, 20 saniyədən bir və `online` hadisəsində göndərir.
  - `public/my-trips-sw.js`: yalnız `/admin/my-trips…` səhifələri və onların CSS/JS/CDN faylları, network-first. Login səhifəsi keşi və worker-i silir.
  - Migration `2026_11_28_000001` (əlavə edir). Testlər: `OfflineCheckInTest`. Brauzer: `/opt/admin-shots/bin/check-offline.py`, `check-sw.py` (`PW_EXPERIMENTAL_SERVICE_WORKER_NETWORK_EVENTS=1`).
- **Referral Partner rolu** Faza 2-yə (partnyor portalı) aiddir.
- **Köhnə domen `tours.microcode.az` (2026-11-28):** bu serverdə ona heç bir keçid qalmayıb (baza hər iki mühitdə tam skan, kod, `storage/app`, canlı sitemap-dəki 38 səhifə). Düzəlişlər: rəy 3 → `reviews/review-1.jpg` (eyni fayl artıq var idi), rəy 59 (silinmiş test spamı, şəkli heç yerdə yox) → `NULL`, pickup 3 xəritəsi → Google Maps axtarışı (270 Wilson Ave), təlimat/hesabat linkləri → dreamtourpa.com. Backup: `/root/backups/*before-domain-fix-20261128-094526*`. Köhnə domen başqa serverdədir (38.242.194.203), bu serverdən oraya giriş yoxdur; bağlamaq (tövsiyə: 301 → dreamtourpa.com) istifadəçi/hostinq tərəfindən edilməlidir.
- **SMTP:** `noreply@dreamtourpa.com` məlumatları gözlənilir. Production-da `MAIL_MAILER=log`-dur, e-poçtlar `storage/logs/mail-*.log`-a yazılır.
- **DNS:** `_dmarc` TXT qeydi yoxdur.

### §24a — İki faktorlu giriş (MFA) — staging (2026-11-28)
- Migration `2026_11_28_000012`: `users.two_factor_secret` (şifrəli), `two_factor_recovery_codes` (yalnız SHA-256 hash), `two_factor_confirmed_at`, `two_factor_last_step`; setting `mfa_required_roles` = `superadmin,admin,Accountant`.
- `App\Support\TwoFactor` — TOTP (RFC 6238, 6 rəqəm/30 san., ±1 addım), kod iki dəfə işləmir, 8 bərpa kodu (bir dəfəlik), 5 səhvdən sonra 5 dəq. kilid.
- `EnsureTwoFactor` middleware (`two-factor`) bütün admin qrupunda; `/admin/two-factor` (kod), `/admin/two-factor/setup` (QR — qrcodejs cdnjs, SRI yoxlanılıb), `/admin/security` (idarə, superadmin üçün rol seçimi), istifadəçi redaktəsində "Reset two-factor" (yalnız superadmin, activity log-da).
- Login yeni sessiyada kodu tələb edir; logout sessiyanı tam bitirir.
- Testlərdə `TWO_FACTOR_ENFORCED=false` (phpunit.xml); `TwoFactorTest` (6) özü açır. Konsol alətləri (render.php) yoxlanılmır.
- **DEPLOY QEYDİ:** prod-a çıxan kimi superadmin/admin/Accountant istifadəçiləri növbəti səhifədə QR quraşdırmalıdır (telefonda authenticator tətbiqi lazımdır). Telefon itərsə superadmin reset edir; superadmin özü itirərsə — bərpa kodları, yoxsa serverdə `users.two_factor_*` sahələrini NULL etmək.

### §24b — Şəxsi məlumat müraciətləri — staging (2026-11-28)
- Migration `2026_11_28_000013`: `privacy_requests`, `customers.anonymized_at`, icazə `manage-privacy-requests` (admin).
- İctimai forma `/privacy-request` (honeypot, throttle 3/dəq, Privacy Policy səhifəsindən link), ofisə alert `privacy_request`, müraciətçiyə təsdiq məktubu (EMAIL_TEST_CHECKLIST §11).
- Admin `/admin/privacy-requests`: siyahı + Details modal; müştərini bağla → şəxsiyyəti yoxla (qeyd məcburi) → giriş: JSON eksport / düzəliş: redaktə / silmə: `App\\Support\\Privacy::anonymize` ("DELETE" yazmaqla). 30 gün müddət, gecikənlər qırmızı.
- Silmə = anonimləşdirmə: ad, əlaqə, doğum tarixi, qeydlər, sərnişin detalları, mesaj mətnləri, activity log-dakı şəxsi dəyərlər. Məbləğlər, ödənişlər, referenslər qalır. Gələcək səfər və ya borc varsa bloklanır.
- `docs/PRIVACY_AND_DATA.md`: təchizatçılar, saxlama cədvəli (avtomatik silmə yoxdur), hüquqi yoxlama üçün açıq suallar.
- Testlər: `PrivacyRequestTest` (5).

### §25 — Eksportlar və etibarlılıq — staging (2026-11-28)
- Eksport: xərclər (`/admin/expenses?export=xlsx|csv`, filtrə uyğun) və partnyor komissiyaları (tab və ya `status=all`). Qalıq borclar və ödəniş ledger CSV artıq var idi (Payments).
- Migration `2026_11_28_000014`: `system_errors`, `system_heartbeats`, icazə `view-system-health`.
- `App\\Support\\SystemHealth` + `/admin/system-health` (Team & access): scheduler, hər planlı iş (ScheduledTaskFinished/Failed listener), queue ping (`health:tick` hər dəqiqə, 5 dəqiqədən bir `QueuePing`), failed jobs, mail rejimi, xətalar (qruplaşdırılmış, "Mark fixed", yeni xəta → alert `system_error`), backup, bərpa testi, disk, debug.
- `backup:database` — gündəlik 03:30 Toronto, `storage/app/backups`, 14 nüsxə. `scripts/restore-test.sh` (root, aylıq) — staging-də ilk test OK.
- Düzəliş: `bookings:send-seat-notices` UTC 09:00 (Toronto 04:00) işləyirdi → indi Toronto 09:00.
- `docs/DISASTER_RECOVERY.md`. **Cron hələ quraşdırılmayıb** — sağlamlıq səhifəsi bunu "Problem" kimi göstərir.


## 8. Qalan işlər (2026-11-28 vəziyyəti) — sonra baxılacaq

**Kənar hesab / istifadəçi qərarı gözləyir:**
1. SMTP — **staging-də qoşulub (2026-12-04)**: Purelymail `smtp.purelymail.com:465` (smtps), `noreply@dreamtourpa.com`, SMTP-only App Password; `MAIL_REDIRECT_TO=rashidliseymur@gmail.com` (bütün staging məktubları yalnız ora). DNS (MX, SPF, DKIM x3, DMARC p=reject) hazırdır. Növbəti: `docs/EMAIL_TEST_CHECKLIST.md` üzrə test, sonra App Password-u yeniləyib production.
2. WhatsApp Business inteqrasiyası (Faza 2) — Meta Business hesabı + təsdiqli şablonlar lazımdır.
3. SMS (Faza 3, istəyə bağlı) — provayder seçilməlidir (məs. Twilio).
4. Onlayn ödəniş (Faza 4) — depozit/balans kartla, ödəniş linkləri, webhook uzlaşdırma, refund/chargeback. Tövsiyə: Stripe.

**Əməliyyat:**
5. Cron quraşdırılmayıb (`* * * * * php artisan schedule:run`, www-data) — xatırlatmalar, kampaniyalar, oturacaq bildirişləri, `backup:database` işləmir. Staging-də quraşdırmaq təklif olunub, cavab gözlənilir.
6. Staging-dəki modullar (2.4, 2.5, 3a–3e, qonaq səhifəsi, TripTime/TripWallClock vaxt düzəlişi, MFA, məlumat müraciətləri, eksportlar, sistem sağlamlığı) istifadəçi testini və "deploy et"-i gözləyir. Vaxt düzəlişi production-da da lazımdır.
7. DMARC DNS qeydi; hüquqi yoxlama (`docs/PRIVACY_AND_DATA.md` §6).

**Spesifikasiya auditi (deploy-dan əvvəl tövsiyə olunur):**
8. Spesifikasiyadakı 18 qəbul testini (AT-1…AT-18, §27) və §29 admin tənzimləmələri siyahısını sətir-sətir yoxlamaq → "var / yoxdur / qismən" cədvəli, kiçik boşluqları düzəltmək. Şübhəli nümunə: mesajlar üçün "quiet hours" ayarı.

## 9. Tur parametrləri və qeydiyyat (brief, 2026-12-15) — PRODUCTION-DA (6c483f6, 2026-12-15)

Brief: "Tour settings and website registration" (7 kateqoriya, otellər, otaq tutumu, uçuşlar, kruiz + kabinlər, instalment + email).
İstifadəçi qərarları: depozit **nəfər başına**; instalment **aylıq**; ilk ödəniş **qeydiyyatdan 1 ay sonra**; heç bir ödəniş son tarixə sığmırsa instalment **göstərilmir**.

- Migration `2026_12_15_000001_…` (yalnız əlavə): `tours.hotels/flights/room_options` (json), `tours.instalments_enabled`; `cruise_details` yeni sahələr (ship_name, ship_photos, embark_at, arrival_port, disembark_at, cruise_nights, sea_days, ports, amenities, dining, itinerary); `bookings.payment_plan` (json), `payment_plan_sent_at`; kateqoriyalar `vacation-package`, `all-inclusive` (saytda gizli).
- Kateqoriyalar sahəsi 7 trip type-ı brief-dəki adlarla göstərir (`TourCategory::TRIP_TYPES`); saytda kateqoriyanın öz adı qalır. Cruise seçmək `is_cruise`-u açır. Cruise söndürüləndə kruiz məlumatı **silinmir** (əvvəl silinirdi).
- Otaq/kabin kodları `App\Support\RoomOptions`: single/double/triple/quad, `room_N` (xüsusi tutum), `cabin_b_N` / `cabin_n_N`. Qiymətlər əvvəlki kimi hər tarixdə nəfər başına. `TourDeparture::fares()` turun söndürdüyü otaq/kabin qiymətlərini gizlədir (`fares(false)` hamısı — BookingSplit). Heç nə seçilməyibsə köhnə qayda: tarixdəki bütün otaq qiymətləri.
- Instalment: `App\Support\InstalmentPlan` (server) = `app.js instalmentPlan` (brauzer), eyni hesab; submit-də imza (`payment_plan_seen`) yoxlanır. `payment_choice` = `instalment`. Plan emaili `App\Mail\InstalmentPlan`, `BookingMail::confirmed()` → bir dəfə. Email preview: `instalment-plan`.
- Tur səhifəsi: "Your cruise" və "Hotels & flights" bölmələri (`front.partials.tour-stay-and-travel`).
- Testlər: `tests/Feature/TourSettingsBriefTest.php` (brief-in qəbul yoxlamaları), tam dəst 12 baseline uğursuzluq (yeni yox).

## 10. Fərdiləşdirilən dashboard (sənədlər 2026-12-22) — Faza 1–4 + dizayn STAGING-də (production-a getməyib)

Sahibkarın iki dizayn sənədi: `docs/Customizable-Dashboard-Implementation-Guide.md` (əsas mənbə: 8 tablı Settings Studio, 96 widget, layout, 17 alert qaydası, 18 quick action, 12 qrafik şablonu, 9 hazır dashboard, 5 rol × 10 sahə icazə matrisi) və `docs/Customizable-Dashboard-Starter-Code.md` (yalnız nümunə kod; Node/React/PostgreSQL üçündür, bizim Laravel/MySQL/Blade-ə köçürülmür, yenidən yazılır). Hər iki faylın əvvəlində developer qeydləri var: starter kodda xətalar, iki sənəd arasındakı ziddiyyətlər (guide üstündür), sahibkara suallar. Google Sites-dakı interaktiv nümunə `docs/dashboard-prototype/` qovluğunda (HTML + skrinşotlar). İstifadəçi 2026-12-22-də stagingdə başlamağı dedi.

### Faza 1 — staging-də hazırdır (2026-12-22)
- `/admin/home` artıq yeni dashboard-dur; köhnə sabit dashboard `/admin/home/classic` (route `home.classic`), "Classic view" düyməsi ilə açılır. Partnyor portalı və "My trips" yönləndirmələri qalır.
- Cədvəllər (migration `2026_12_22_000001_create_dashboard_studio`): dashboards, dashboard_sections, dashboard_widgets, dashboard_quick_actions, dashboard_charts, dashboard_alert_rules, dashboard_alert_events, dashboard_role_access, dashboard_user_prefs + icazə `manage-dashboards` (admin roluna verildi). Son üç cədvəl Faza 2/4 üçündür.
- Kod: `app/Support/DashboardStudio/` (Catalog — 96 widget; Metrics — hər widget üçün hesablama, Eloquent ilə, partner/region scope-ları işləyir; Access — rol × sahə matrisi + mövcud icazələr; Context — tarix aralığı/müqayisə, Toronto vaxtı; Studio — presetlər, saxlama, sorğu, valyuta), `DashboardStudioController`, view `admin/dashboard-studio/show`, `public/assets/js/admin-dashboard-studio.js` (Alpine), `public/assets/css/admin-dashboard-studio.css`.
- İş prinsipi: bütün widget-lər bir POST `/admin/dashboards/query` sorğusu ilə hesablanır (45 san. keş, istifadəçiyə görə). İcazəsi olmayan sahənin rəqəmi serverdə heç hesablanmır (`restricted`). Panel dəyişiklikləri dərhal önizlənir, "Save changes" ilə bir PUT-da saxlanır. Widget/dashboard silmək yalnız dashboard sətirlərini silir, CRM məlumatına toxunmur.
- 9 hazır dashboard ilk açılışda avtomatik yaranır (Owner — default, Daily operations, Sales, Financial, Marketing, Payment collection, Tour performance, Partner, Custom). Şəxsi dashboard, klon, default etmək, reset, rollara paylaşmaq var.
- Studio tabları: General (ad, default filtrlər, müqayisə, avtomatik yeniləmə, valyuta məzənnələri, görünüş, kompakt, məbləğləri gizlət, sıfırları göstər, boş bölmələr, filtrləri yadda saxla, paylaşma), Widgets (axtarış + modul filtrləri, eyni widget bir neçə dəfə), Layout (bölmələr, sıra, en, mobil sıra/gizlətmə, layout kilidi), Saved. Widget ayarları pəncərəsi: başlıq, görünüş növü, en, tarix aralığı, kateqoriya, günlər/hədd filtrləri, müqayisə, rəng, klik linki (yalnız saytın daxili linki), rollar, mobil.
- Valyuta: məbləğlər CAD-dır; USD/EUR/GBP yalnız admin məzənnəni daxil etdikdən sonra seçilir (setting `dashboard_fx_rates`, tarixi ilə). Sabit məzənnə yoxdur.
- Hələ işləməyən widget-lər (aydın mesajla göstərilir): gələn mesajlar (WhatsApp/inbox yoxdur), sənədlər (pasport/viza qeydi yoxdur), planlı nəşr, sayt ziyarətçiləri (Analytics qoşulmayıb). "Below minimum passengers" widget-i minimum sayı filtrdə istəyir.
- Testlər: `tests/Feature/DashboardStudioTest.php` (9 test). Köhnə dashboard testləri `home.classic`-ə yönləndi. Tam dəst: 12 köhnə məlum xəta, yeni xəta yoxdur.
- Brauzer yoxlaması: `/opt/admin-shots/bin/dash-check.py` + `dash-bridge.php` (staging, superadmin; yalnız `/admin/dashboards*`).

### Faza 2 — xəbərdarlıqlar, staging-də hazırdır (2026-12-22)
- `app/Support/DashboardStudio/AlertEngine.php`: 17 standart qayda (guide), hər biri bir "subyekt"ə baxır (Upcoming departures / Bookings with a balance / Leads not yet contacted / Active seat holds / Emails not delivered) və şərtlər (sahə + müqayisə + dəyər, AND/OR) ilə uyğun qeydləri tapır. Qayda uyğun gələndə bir qeyd üçün bir event açılır (`dashboard_alert_events.open_key` unikal), uyğunluq bitəndə növbəti yoxlamada özü `resolved` olur. Qiymətləndirmə şirkət üzrədir (global scope-lar söndürülür); kim nə görür — oxuyanda yoxlanır (rolun sahə icazəsi + partner/region scope).
- Hələ işləməyən 3 qayda söndürülüb və yandırıla bilmir: unread message (inbox yoxdur), travel docs (pasport/viza qeydi yoxdur), high expenses (turda büdcə sahəsi yoxdur). "Below minimum passengers" söndürülüb: turlarda minimum yoxdur, sahibkar "Seats taken is less than X" dəyərini qoyub yandırmalıdır.
- Yoxlama: `php artisan dashboard:alerts` (scheduler-də hər 5 dəq., `routes/console.php`); staging-də ayrıca cron yalnız bu əmri işlədir (`/etc/cron.d/dreamtour-staging-dashboard-alerts`, `schedule:run` DEYİL); dashboard açılanda da ən çoxu 5 dəqiqədə bir işləyir. Qayda dəyişəndə dərhal yoxlanır (email-siz).
- UI: dashboard-un üstündə "Needs attention" zolağı (qayda üzrə qruplar, prioritet ikon + yazı, hər element linkli, "×" — vəziyyət dəyişənə qədər gizlət; telefonda default yığılmış), menyuda "Dashboard" yanında qırmızı say, Studio-da "Alerts" tabı (yandır/söndür, prioritet, şərt qurucusu, kateqoriya, rəng, zolaq/nişan/email, alıcı rollar, təkrar; yeni qayda, "Check now"). Qaydaları yalnız `manage-dashboards` icazəsi olanlar dəyişir; 17 standart qayda silinmir.
- Email: `DashboardAlertsDigest` (default söndürülüb) — `docs/EMAIL_TEST_CHECKLIST.md` §13.
- Testlər: `tests/Feature/DashboardAlertsTest.php` (7 test, guide QA addımı 5 daxil). Tam dəst: 12 köhnə xəta, yeni yoxdur.

### Faza 3 — qrafiklər və sürətli düymələr, staging-də hazırdır (2026-12-22)
- `app/Support/DashboardStudio/ChartStudio.php`: qrafik = `custom_chart` widget-i, ayarı `filters.chart`-da (source, 1–3 ölçü — hamısı eyni vahiddə, bir ox; group; type; limit; target line; forecast günləri; status; values/percent/legend). 8 mənbə (bookings, payments, leads, occupancy, expenses, trip finance, forecast, marketing), 14 qruplaşma (gün/həftə/ay, kateqoriya, istiqamət, tur, işçi, partner, status, ödəniş üsulu, lead mənbəyi, reys, xərc kateqoriyası, cəmi), 7 tip (bar, stacked, horizontal, line, area, pie, donut). 12 hazır şablon (guide-dakı tövsiyələr). İki ox (dual-axis) qəsdən yoxdur — fərqli vahidlər bir qrafikdə qarışmır.
- Qrafiklər öz SVG renderimizlə çəkilir (Chart.js yoxdur: CDN asılılığı olmur, admin-in mövcud qrafikləri ilə eyni üslub, hover tooltip, telefonda kartın enində yenidən çəkilir, privacy mode-da oxun rəqəmləri də gizlənir). "Table" görünüşü də var.
- Pul ölçüləri `Access` ilə yoxlanır: maliyyə icazəsi olmayan rol pul qrafikini nə şablonlarda görür, nə də sorğuda alır (`restricted`); kopyalanan dashboard-a da düşmür.
- `QuickActions.php`: 18 düymə (8-i default açıq), dashboard üzrə saxlanır (`dashboard_quick_actions`): aç/bağla, ad, rəng, sıra. Hər kəs yalnız öz rolunun edə bildiyi düymələri görür. Studio-da "Charts" və "Actions" tabları; General-da "Show quick actions".
- Testlər: `tests/Feature/DashboardChartsActionsTest.php` (7 test).
- Qalan: guide-dakı "calendar view" ayrıca qrafik tipi kimi edilmədi (Upcoming departures cədvəli və "Departure schedule" widget-i var) — sahibkar istəsə Faza 4-də.

### Faza 4 — Roles & Visibility, staging-də hazırdır (2026-12-22)
- Matris artıq qüvvədədir: bazada sətir yoxdursa, guide-ın tövsiyə etdiyi default tətbiq olunur (əvvəl default-lar heç işləmirdi). Rol adları böyük/kiçik hərfə həssas deyil (production-da "Admin", "Regianal Manager" də tanınır). Guide-da olmayan rol öz icazələrinə tabedir.
- Studio-da "Roles" tabı yalnız sahibkara (superadmin) görünür: rol seçilir, 11 sahə üçün səviyyə (Allow / Optional / Limited / Assigned only / Personal only / Hidden — hər sahəyə uyğun olanlar), icazəsi olmayan sahə kilidli göstərilir, "Compare all roles" cədvəli, rol və ya hamısı üçün "Reset". Saxlama `PUT admin/dashboards/access`, hər dəyişiklik Activity history-yə yazılır, keşlər təmizlənir.
- "Preview as role" (`/admin/home?as_role=…`): sahibkar dashboard-u o rolun gözü ilə görür — dashboard-lar, rəqəmlər, alert-lər, quick actions; yalnız oxuma (heç nə saxlanmır, hər sorğu önizləməsiz başlayır). Sidebar-ın altında "Active role view" seçicisi də bunu açır.
- Şirkət dashboard-unu rollarla yanaşı konkret işçilərlə paylaşmaq (General tabı, axtarışla).
- Bütün widget-ləri gizli olan bölmə görünmür (guide §7).
- Testlər: `tests/Feature/DashboardRolesTest.php` (4 test).

### Dizayn — sahibkarın Google Sites prototipinə uyğunlaşdırıldı (2026-12-22)
- Bütün admin üçün sidebar: obsidian `#14161B`, slate yazılar, aktiv bənd çəhrayı gradient + sol xətt, DreamTour loqosu (`public/assets/images/brand/dreamtour-logo-light.png`, prototipdən). `admin-ui.css` sonunda.
- Dashboard: ağ başlıq zolağı (BÖYÜK HƏRFLƏ ad, Export CSV), filtrlərin altında "QUICK ACTIONS" kartı (rəngli "+ Booking / + Tour / + Payment / + Expense / + Customer / + Lead"), bölmə başlıqları, kart rəngləri və faiz rəngi prototipdəki kimi, "Needs your attention" sətir siyahısı (prioritet, şərt mətni, "View … →"), Trip profitability cədvəli (Profit per trip → table), Payment collection zolağı (Outstanding balances → collection bar: overdue / today / 7 gün / 8–30 / 30+), qrafik palitrası çəhrayı · qara · yaşıl · bənövşəyi · göy · kəhrəba, hamar xətlər, legend yuxarıda, Recent activity ikonlarla.
- Owner dashboard şablonu prototipin bölmələrinə keçirildi (8 bölmə + Needs attention, 6 qrafik). Widget sayı 96 qalır.
- Fərq: qlobal üst zolaq (axtarış, bildirişlər, istifadəçi menyusu) saxlanılıb — prototipdə yoxdur.

### Növbəti fazalar
### Faza 5 — QA (guide Step 8), staging-də keçdi (2026-12-22)
1. Maliyyə uzlaşması: Total sales = Payments received + Outstanding (testdə 1449.99 = 583.33 + 866.66, staging-in real məlumatında 1068 = 110 + 958); qeyri-bərabər instalment-lər qəpik itkisi olmadan bölünür, Payment collection zolağı qalığa bərabərdir.
2. Eyni widget-in 3 nüsxəsi öz dövrü/filtri ilə ayrı rəqəm və ayrı ledger linki verir.
3. Widget/bölmə/dashboard silmək CRM qeydlərinə toxunmur (DashboardStudioTest).
4. Sales rolu 96 widget-in heç birindən pul məbləği almır (cavabda məbləğ ümumiyyətlə yoxdur), maliyyə qrafikləri `restricted`, payments səhifəsi və matris API-si 403. Qeyd: bir batch endpoint olduğu üçün qadağan widget 403 yox, `{restricted:true}` qaytarır — məlumat eyni dərəcədə gizlidir.
5. "No tour leader" alert-i açılır, sidebar sayğacı artır, rəhbər təyin olunanda özü bağlanır (DashboardAlertsTest).
6. 1440 / 1280 / 768 / 390 px, açıq və qaranlıq rejim, Compact, Hide financial amounts (••••) — brauzerdə yoxlandı.
7. Bütün rəqəmlər bir sorğuda (POST query); 45 san keş; staging-də Owner dashboard (22 widget) keşsiz 175 ms, keşdən 1 ms. Uğursuz rəqəm keşlənmir.
8. Settings açıq ikən ad yazılanda fokus itmir və başlıq canlı dəyişir, Compact/Mask dərhal tətbiq olunur, Compact↔Wide panel qrafikləri yenidən ölçür.
- Testlər: `DashboardQaTest` (4). `--filter=Dashboard` — 36 test keçir; tam dəst: köhnə 12 xəta, yenisi yoxdur.
- Production üçün: 2 miqrasiya (`2026_12_22_000001_create_dashboard_studio` və `000002_create_dashboard_versions`, yalnız 10 yeni cədvəl + `manage-dashboards` icazəsi Admin roluna), cron lazım deyil (alert-lər dashboard açılanda yoxlanır, ən çoxu 5 dəqiqədə bir); alert email-ləri default sönülüdür. Sidebar dizaynı bütün admin səhifələrində dəyişəcək.
- Növbəti: production deploy — yalnız sahibkarın "deploy" icazəsi ilə.

### QA raundu 1 — brauzer extension hesabatı (64 yoxlama, 14 səhv), düzəlişlər (2026-12-22)
Hesabat: `/root/uploads/qa-report.pdf`.
- Kritik 1: alertlər rola görə süzülür — lead alertləri "marketing" sahəsinə bağlandı (Accountant / Tour Leader görmür); "Assigned only" səviyyəsində yalnız işçinin öz səfərlərinin alertləri görünür (önizləmədə heç biri).
- Kritik 2: "Hide financial amounts" yandırılanda rəqəmlər yenidən sorğulanır; cədvəl (Trip profitability), qeydlər ("overhead $…"), CSV export da ••••.
- Net profit trip category / departure point filtrinə tabedir (filtrdə: həmin səfərlərin nəticəsi, ofis xərci daxil deyil — qeyddə yazılır).
- Müqayisə: bütöv aylar eyni sayda əvvəlki aylarla (This year → keçən il, This quarter → keçən rüb); ayar adı "Previous period" / "Same period last year". Dövr siyahısına "Last month".
- Undo (panel və alət zolağında, Ctrl+Z; tez yazmaq bir addım sayılır) və **versiya tarixçəsi**: hər save / reset / restore-dan əvvəl layout saxlanır (son 30), Saved tabında "Show earlier versions" → Restore. Yeni cədvəl `dashboard_versions` (miqrasiya `2026_12_22_000002`, yalnız əlavə). Klassik görünüş ikonu saat yox, layout ikonudur.
- Qaranlıq rejim üst zolağı və səhifə fonunu da tünd edir.
- Önizləmədə Edit layout, kart dişliləri, alert × gizlənir; nişan "View only".
- Recent activity: "Super Admin updated Low occupancy alert rule", "hid alert …", "updated dashboard QA test".
- Yanlış Custom range: başa düşülən mesaj, köhnə rəqəmlər qalır.
- Roles tabında Save paneli aşağıya bitişik.
- Linklər filtrli: New customers (qeydiyyat dövrü), Returning (2+ səfər), alertlər: "View trips" (bu gündən N günə), "View overdue payments" (overdue=1), "View payments due".
- Pie/donut bir göstərici saxlayır (seçim əvəz olunur, server də kəsir).
- Mətnlər: "$" hər yerdə eyni, "1 payment", "for Sales roles", "60%", quick actions "under the filters"; alert izahı adı təkrarlamır.
- Dizayn: qaranlıqda qrafik palitrası çəhrayı qalır, Low nişanı yaşıl, köməkçi yazıların kontrastı ≥4.5:1, sidebar 256px (masaüstü), başlıq sürüşəndə yuxarıda qalır, "+ Add chart" linki, böyük donut, cədvəl başlıqları dəyərlərlə bir xətdə, Payment collection boşluğu, Sales & marketing-də New leads çəhrayı, kartlarda yüngül kölgə, Booking growth qrafikində "This year / Last year" (yeni qrafik seçimi "Compare with last year").
- Qalan (bilərəkdən): Upcoming departures-da sort düyməsi yoxdur; "+ Payment" bron seçmək üçün Outstanding siyahısını açır (ödəniş həmişə bronun üzərində yazılır); Sales Manager-də Revenue gizlənəndə Payments ayrıca sahədir; "Needs your attention" yeri sabitdir (2-ci bölmədən sonra); siçanla sürükləməni əl ilə yoxlamaq lazımdır.
- Testlər: `DashboardQaTest` 8 test.

### QA raundu 2 (`/root/uploads/qa-report-2.pdf`): 12 düzəlib, 2 qismən, 5 açıq → düzəldildi (2026-12-22)
- Departure point filtri: səfər o nöqtədə dayanırsa VƏ YA oradan bron varsa daxildir (satış bronun minik nöqtəsinə görə süzülür, səfər rəqəmləri də ona uyğun). Mississauga + This year: Net profit $100, Trip profitability 2 səfər.
- Studio altlığı dar ekranda sətrə keçir, "Done" kəsilmir.
- Payments › Outstanding › "Overdue only" gecikmiş hissəli ödənişi olan bronları da göstərir (Instalment overdue linki DT-Q9VKEZD7-ni açır); xülasədə "past a due date (balance or instalment)".
- Customers siyahısına "First booking" filtri (`first_booking_from/to`); New customers kartı ona keçir — kart və siyahı eyni sayı göstərir.
- Sidebar altındakı "Active role view" bloku 256px.
- Sahibkarın qərarı (2026-12-22): Accountant ödəniş alertlərində müştəri adlarını görür — kimin borcu olduğunu bilməlidir (Payments "Allow" Customers "Limited"-dən üstündür bu yerdə). Dəyişiklik yoxdur.


### Bütün admin panel üçün qaranlıq rejim, staging-də hazırdır (2026-12-22)
- **Seçim hər işçinin özünə aiddir.** `users.admin_theme` sütunu saxlayır: light, dark və ya system (cihaz necədirsə). Migrasiya: `2026_12_22_000003`, əlavə sütundur, heç nə silmir. Seçmək üçün yuxarı zolaqdakı ay/günəş düyməsinə basın: Light / Dark / Same as this device. Saxlanma `POST admin/appearance` (`admin.appearance`) ilə olur. Səhifə serverdən artıq düzgün rənglə gəlir, ağ "yanıb-sönmə" olmur.
- **Dashboard da eyni seçimə tabedir.** General tabındakı "Appearance" artıq dashboard-un yox, şəxsi seçimin ayarıdır. Köhnə `settings.appearance` dəyəri istifadə olunmur.
- **Fayllar.** Rəngləri `tools/admin-dark/build.py` generatoru yaradır:
  - `admin-dark-bootstrap.css` və `admin-dark-app.css`: şablonun qaranlıq faylları, DreamTour neytral tünd rənglərinə çevrilib.
  - `admin-dark.css`: bütün `admin-*.css` modul fayllarının qaranlıq qarşılığı (`html.admin-dark` altında), sonunda isə əl ilə yazılmış `tools/admin-dark/base.css`.
  - **Hər hansı `admin-*.css` dəyişəndə `python3 -I tools/admin-dark/build.py` yenidən işlədilməlidir.**
- **Brauzerdə yoxlanılıb.** Qaranlıq rejimdə: Bookings, booking detalı, New booking, Customers, müştəri detalı, Leads, lid detalı, Payments, Finance, Tours, tur forması, Messages, Settings, Vehicles, Passengers, Dashboard; mobil 390px. Rejimi işıqlıya qaytaranda heç nə dəyişmir.
- **Testlər.** `AdminAppearanceTest` (3 test). Tam dəst: 375 keçdi, 12 köhnə uğursuz test olduğu kimi qalır.
- **Production üçün.** 1 yeni migrasiya, cron lazım deyil.

### Qaranlıq rejim QA raundu 1 (`/root/uploads/qa-dark.pdf`): 15 problem → hamısı düzəldildi (2026-12-22)
- **Generator genişləndi.**
  - Artıq admin Blade şablonlarındakı `<style>` bloklarını da oxuyur (bildiriş menyusu, seqment forması, landing forması, settings, footer).
  - Orta boz çərçivələri tündləşdirir.
  - Əsas (ink) fonda ağ yazını avtomatik tünd edir.
- **Inline rənglər CSS siniflərinə köçürüldü.**
  - Dəyişiklik tarixçəsi: `.log-field/.log-before/.log-after/.log-arrow`.
  - SEO önizləməsi: `.seo-preview-title`.
  - Kredit sətri: `.bk-sum-credit`.
  - Bildiriş ikonları: CSS dəyişənləri `--al-ic-bg/--al-ic-fg`.
  - İşıqlı rejimdə rənglər eyni qalır.
- **Əl ilə düzəldilənlər (`base.css`).**
  - Açılan menyular qaldırılmış səthdə, çərçivə və kölgə ilə göstərilir.
  - Nişanlar düzəldi: `bg-dark`, `bg-warning`, `bg-opacity-10`.
  - Modalın × düyməsi görünür.
  - `btn-outline-danger` açıq qırmızı oldu.
  - Dashboard-da söndürülmüş switch-lər tünd oldu.
- **Sidebar.** Seçili bəndin sarı sayğacında rəqəm tünd qalır (işıqlı rejimdə də düzəldi).
- **Qaranlıq rejimdən kənar düzəlişlər.**
  - Booking ödəniş başlığı dar ekranda alt sətrə keçir.
  - "Save day" bölünmür.
  - Mesaj detalında ardıcıl boş sətirlər birə endirilir. Bu yalnız göstərişə aiddir, saxlanan məlumat dəyişmir.
- **Alerts-dəki "Website error"-lar köhnədir.** Bunlar ya test skriptlərindən qalıb, ya da artıq düzəldilib (instalment email `6c483f6`-da, waiver səhifələri 200 qaytarır). Siyahıdan "Mark done" ilə bağlana bilər.
- **Testlər.** Tam dəst: 375 keçdi, 12 köhnə uğursuz test.

### Dashboard sənədlərlə tutuşdurma QA-sı (brauzer extension): 7 səhv → düzəldildi (2026-12-22)
- **Sahibkarın qərarı:** Net profit yalnız baş tutmuş turlar üzrə hesablanır ("qərar baş tutmuş turlar olsun ancaq"). Kartda "Only trips already run (N) · less overhead" yazılır, Gross profit-də isə "incl. upcoming".
- **Received vs outstanding:** "Total" qruplaşmasında pie/donut hər metrikanı ayrıca dilim kimi göstərir.
- **Lock layout:** bütün yerləşdirmə əməliyyatlarını bağlayır (ox, en, bölmə, Disable, Remove, Duplicate, əlavə). Kartda "Layout locked" yazılır.
- **Kartın keçidi filtrləri saxlayır.** Yeni `App\Support\ListScope` köməkçisi əlavə olundu. Bookings və Payments siyahıları `category[]` və `departure_point` filtrlərini qəbul edir və onları chip kimi göstərir. Dashboard bu filtrləri keçidə özü əlavə edir. Tours üçün `category_id[]`, Finance üçün tək `category` ötürülür.
- **Payments → "Of which overdue":** yalnız vaxtı keçmiş hissəni göstərir (dashboard ilə eyni), ümumi qalıq altda ayrıca yazılır.
- **Faizin rəngi:** yaxşı/pis dəyişikliyə bağlıdır, kartın rənginə yox.
- **Switch-lər:** "Show comparison" switch-i düzəldi. Qaranlıq rejimin switch qaydası artıq yanılı vəziyyəti üstələmir.
- **Əlavə düzəlişlər:**
  - Seat hold və Registration link sürətli düymələri standart olaraq aktivdir. Staging-də Owner dashboard (id 1) da yeniləndi.
  - Automatic refresh-də "Custom…" seçimi var (1–240 dəqiqə).
  - Compact mode-da kartın boşluğu 8px oldu.
  - Studio tabı URL-də (`?tab=`) saxlanır, hər tab yuxarıdan açılır.
- **Hələ edilməyib (sənəddə var):**
  - Line görünüşü adi widget-lərdə (Chart widget-də var);
  - 7 sənəd kateqoriyası (açıq sual: Ski & Winter və City Break yaradılsınmı).
- **Testlər.** `DashboardQaRound3Test` (2 test). Tam dəst: 377 keçdi, 12 köhnə uğursuz test.

### Məzənnələr, widget filtrləri və Calendar görünüşü (2026-12-22, staging)
- **Məzənnələr: CBAR-ın rəsmi məzənnəsi.**
  - Yeni `exchange_rates` cədvəli: tarix, valyuta, `per_cad` (1 CAD = ?), mənbə (cbar / valyuta / manual), kim daxil edib.
  - `App\Support\ExchangeRates` əsas mənbə kimi `cbar.az/currencies/DD.MM.YYYY.xml` faylını oxuyur. CBAR hər valyutanı AZN ilə verir, ona görə çarpaz məzənnə hesablanır: 1 CAD in USD = CAD/AZN ÷ USD/AZN.
  - Ehtiyat mənbə valyuta.com calculator-udur, yalnız X/AZN cütləri və yalnız `source=cbar` qəbul olunur. Onun CAD çarpaz cütləri `afor` mənbəlidir və işlədilmir.
  - Cron yoxdur: məzənnə gündə bir dəfə, ilk ehtiyac olanda çəkilir. Uğursuz cəhddən sonra 1 saat gözlənilir.
  - Əl ilə yazılan məzənnə həmin gün üçün CBAR-dan üstündür. Məzənnə 2 gündən köhnədirsə, qırmızı xəbərdarlıq çıxır.
  - Köhnə `dashboard_fx_rates` dəyəri migrasiyada `manual` sətrinə köçürülür.
  - Testlərdə avtomatik çəkmə söndürülüb: `EXCHANGE_RATES_AUTO=false` (`config/services.php` → `exchange_rates.auto`).
- **Widget filtrləri (Widget settings → More filters).** Konkret turlar (axtarışla), istiqamətlər (`tours.destination_id`), ödəniş statusu (Sales/Finance/Chart widget-ləri) və widget-in öz valyutası. Filtrlər `Metrics::tourIds`, `bookings()` və `payments()` vasitəsilə tətbiq olunur.
- **Calendar görünüşü.** Upcoming departures, Expected payments və Upcoming instalments widget-lərində var.
  - Ay şəbəkəsi göstərilir: günə hover edəndə detallar çıxır, kliklə səyahətçi siyahısı və ya həmin günün ödənişləri açılır.
  - Ay keçidi: 1 ay geri, 12 ay irəli. Şəbəkənin altında həmin ayın siyahısı var.
  - Hadisələrdəki məbləğlər də seçilmiş valyutaya çevrilir.
- **Testlər.** `DashboardRatesFiltersCalendarTest` (6 test).


### Maliyyə əlaqələrinin tutuşdurulması (2026-12-24, staging)
- **Test:** `tests/Feature/MoneyReconciliationTest.php` (19 test). Bir müştərinin yolu (sifariş → depozit → endirim → sərnişinin ləğvi → artıq ödəniş → refund → komissiya → xərc → səfər bitdi) hər addımda sifariş, müştəri, Payments, səfər maliyyəsi, Finance və dashboard-da eyni rəqəmi verməlidir. Eyni yol Chrome-da test bazası ilə də keçildi.
- **Düzəldilənlər:**
  - Finance: istiqamət filtri daxil olan pula da tətbiq olunur; həcm bonusları səfərin xərcinə daxildir. Dashboard: tur filtri ilə komissiyalar itmir.
  - Taksit planı: qiymət dəyişəndə fərq son ödənişlərə düşür (`InstalmentPlan::current/fit`), qəbul edilmiş plan bazada dəyişmir. Tarix dəyişəndə plan yeni tarixə görə qurulur (`forNewDate`).
  - Sərnişin ayrılanda / tarix dəyişəndə: depozit turun qaydası ilə hesablanır (əl ilə qoyulan saxlanır), sərnişinin öz güzəşti, partnyor və satıcı onunla gedir, balans tarixi yeni səfərdən sayılır, köhnə tarixin bonusu geri alınır.
  - Endirim qiymətdən çox ola bilməz (satış mənfi çıxmır). Sərnişin silinəndə komissiya dərhal yenilənir.
  - Ödəniş/refund tarixi, qəbz ili və "overdue" Toronto gününə görədir. Səfər tarixi filtrləri (Payments, Leads) divar saatı ilə işləyir.
  - Pul qeydi olan sifariş silinmir, izah göstərilir. Eyni ödəniş iki dəfə təsdiqlənə bilməz.
- **Brauzer hesabatı (`/root/uploads/odenis-testi-hesabati.pdf`, 5 xəta) düzəldildi:**
  - Dashboard: sifariş, ödəniş, komissiya və ya xərc dəyişəndə 45 saniyəlik cache dərhal köhnəlir (`Studio::dataChanged()`).
  - Müştəri səhifəsi: artıq ödəniş / ləğv edilmiş sifarişdəki pul "Credit" kimi görünür (`BookingMoney::credit()`).
  - Finance: mobil tarix xanaları sığır. Admin səhifələrində sistem saatları Toronto vaxtı ilədir. "1 passenger" yazılışı düzəldi.
  - Booking tarixçəsində ödəniş, refund və endirimlər də var (yalnız `view-financial-info` icazəsi ilə).
  - Açıq sual: "New bookings" sayı ayrılan (split) sifarişləri də sayır.

## 11. Abunə düzəlişləri, yarımçıq işlər və cron (2026-12-27)

- **Abunədən çıxmaq möhkəmləndirildi.** `Consent::stop()` bütün ünvanı dayandırır (eyni email-li bütün müştərilər + birləşdirilmiş qeyd). Birləşdirmədə son cavab üstündür: "unsubscribe" itmir. Import "yes" ilə çıxmış şəxsi qaytarmır (`Consent::withdrewEmail`). Arxivlənmiş müştərinin köhnə unsubscribe linki işləyir (`withTrashed`).
- **Abunə təsdiqi (double opt-in):** forma yalnız məktub göndərir, razılıq məktubdakı düymədən sonra yazılır (`front.newsletter.confirm`, imzalı, 7 gün).
- **Gediş/qayıdış vaxtı dəyişəndə** tour leader + superadmin məktub və alert alır (`TourDepartureController@update`).
- **Line chart görünüşü** dövr üzrə hesablanan bütün tək rəqəmli widget-lərdə (`Metrics::trend`): hər nöqtə widget-in öz hesabıdır, cəmi yuxarıdakı rəqəmə bərabərdir. 31 günə qədər gün, 6 aya qədər həftə, sonra ay; ən çoxu son 24 ay.
- **Hər tarix üçün ayrıca auto-draft edilmədi:** keçmiş tarix onsuz da saytda görünmür və satılmır (`TourDeparture::scopeVisible`), yəni nəticə eynidir. Tur səviyyəsindəki açar qalır.
- Testlər: `CustomerImportMergeTest`, `SprintSiteTest`, `TripDayTest`, `DashboardRatesFiltersCalendarTest`.
- **Diqqət:** staging-də `artisan optimize`-dən sonra test işlətmək üçün əvvəl `config:clear` (testlər staging bazasında başlamaqdan özləri imtina edir).

## 12. İstifadəçinin qərarları və faktura (2026-12-28)

**Qərarlar:**
- Yer saxlama: skrinşot göndərilibsə, yer admin özü boşaldana qədər dolu qalır. Kod artıq belədir (`SeatHolds::expireDue` skrinşotu olan hold-a toxunmur; sayt bronları avtomatik ləğv olunmur).
- Booster qaydası indiki kimi qalır. "New bookings" split bronları da sayır (indiki kimi). Ski & Winter / City Break lazım deyil.
- Sorğu bildirişləri: production `notification_email` = jenn@ + istifadəçinin verdiyi ikinci ünvan.
- Hüquqi sənədləri hüquqşünaslar yoxlayıb; e-poçt testləri edilib (istifadəçinin sözü).
- Gözləyir: ümumi waiver mətni (production-da hələ "final wording is being prepared"; 4 turda nümunə mətn), WhatsApp nömrəsi, §21 metrikaları, ödəniş provayderi, marketinq detalları.

**Faktura (PRODUCTION-DA, e4fcf55, migration `2026_12_28_000001`, backup `*before-invoices-20261228-114923*`):**
- Bron səhifəsi › Payment ledger › "Create invoice": kimə, ünvan, tarix, son tarix, qeyd, istəyə görə e-poçt. Məbləğlər `BookingMoney`-dən gəlir, əllə yazılmır. Nömrə `INV-2026-00001`.
- `App\Support\Invoices`; çap olunan hər şey `invoices.snapshot`-da dondurulur, şablon və ya bron dəyişəndə köhnə faktura dəyişmir. Səhv faktura silinmir, səbəblə "void" edilir. Fakturası olan bron silinmir.
- Şablon: Global settings › Invoice (`invoice_*`). GST/HST nömrəsi və ünvan sahibkardan gözlənilir.
- E-poçt `Messages::queueTo` ilə gedir (`source = invoice:ID`), PDF `TemplatedMessage::attachments()`-də əlavə olunur (resend də daxil).
- İcazələr: baxmaq `view-financial-info`, yaratmaq/göndərmək/void `record-payments`. Testlər: `InvoiceTest`.

**Balans xatırlatması düzəlişləri (PRODUCTION-DA, 506de47; backup `*before-reminders-20261228-115703*`; qayda production-da 2026-12-28-də istifadəçinin razılığı ilə QOŞULUB, staging-də sönülüdür):**
- Təsdiq gözləyən ödənişi (skrinşot) olan brona qayda məktub göndərmir; ödəniş rədd edilsə, yenidən gedir.
- Son ödəniş günü "7 gün qalmış" ilə eyni günə düşəndə bir məktub gedir.
- Hissəli ödənişdə yalnız vaxtı çatmış məbləğ istənilir (`Messages::nextPayment`, hesab `Metrics::schedule`-dandır), hər hissənin öz günündə, yeni "Instalment reminder" şablonu ilə. Bütün qalıq vaxtı çatanda adi şablon gedir.
- Yeni dəyişənlər: `{Instalment Amount}`, `{Instalment Due Date}`. Testlər: `MessageCentreTest`.
- Deploy qeydi: `migrate --pretend` filtri `on delete set null`-a da ilişir, bu təhlükəsizdir; yoxlamanı `artisan down`-dan əvvəl et.

## 13. Tarixin statusu: bağlamaq, ləğv etmək (2026-12-29, PRODUCTION-DA)

- **Səbəb:** admin tarixin statusunu dəyişib turun ümumi "Save changes" düyməsini basırdı, tarixin öz "Save date" düyməsi basılmadığı üçün dəyişiklik itirdi.
- Tur formasında hər gələcək tarixdə bir kliklə **Close bookings / Reopen bookings** (`tour-departures.status`, icazə `edit-tour-departures`; ləğv edilmiş və gizli tarixə toxunmur).
- Turun "Save changes" düyməsi dəyişdirilmiş tarixləri də saxlayır (əvvəl tarix arxa planda JSON ilə, sonra tur). Tarixdə səhv varsa, tur göndərilmir və səbəb göstərilir. Saxlanmamış tarixdə "Not saved yet" yazısı var.
- "Add dates" forması bağlı durur ("Add new dates" düyməsi açır), içindəki sahə "Status of new dates" adlanır: açıq olanda mövcud tarixin statusu ilə səhv salınırdı.
- "Cancelled" seçiləndə aktiv sifarişlər varsa, əvvəl təsdiq soruşulur, sonra xəbərdarlıq çıxır və tarixdə sifarişlərə keçid qalır. Sifarişlər avtomatik ləğv olunmur, müştəriyə məktub getmir.
- Ləğv edilmiş tarixə ödəniş xatırlatması getmir (`Messages::dueForRule`, `Messages::ineligible`); adi mesajlar göndərilə bilər.
- Testlər: `DepartureStatusTest`.
- **2FA istisnası:** `.env` `TWO_FACTOR_EXEMPT_EMAILS` (vergüllə) yalnız həmin hesabları rol tələbindən azad edir (`TwoFactor::exempt`).
