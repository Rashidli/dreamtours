# E-poçt test siyahısı (SMTP qoşulanda)

Saytda məktub göndərən **bütün** yerlərin siyahısı. Hazırda SMTP qoşulmayıb (production-da `MAIL_MAILER=log`): məktublar `storage/logs/mail-*.log`-a yazılır və **Messages › Sent messages**-də "Logged only" kimi görünür. SMTP qoşulandan sonra bu siyahını sətir-sətir yoxlayırıq.

> **Qayda:** yeni bir funksiya məktub göndərirsə, onu bu fayla əlavə et (bölmə, kimə gedir, necə yoxlanır).

Son yenilənmə: 4 dekabr 2026.

### Vəziyyət (4 dekabr 2026)

- **Staging SMTP işləyir** (Purelymail, `noreply@dreamtourpa.com`); staging-dəki bütün məktublar `MAIL_REDIRECT_TO` ilə istifadəçinin Gmail-inə gedir.
- **Yeni dizayn** (sayta uyğun): `emails/layout.blade.php` — tünd başlıq + loqo (`public/assets/email/logo.png`), çəhrayı düymələr, boz kartlar, kömək bloku, sayt footer-i (şüar, sosial linklər). Mesaj mərkəzi şablonları adi mətn kimi qalır; `App\Support\EmailBody` onları kart / düymə / siyahı / imzaya çevirir ("Ad: dəyər" sətirləri → kart, "Mətn: https://…" → düymə, "- " → siyahı, "Thank you," → imza). Testlər: `EmailBodyTest`, `EmailDesignTest`.
- **Bölmələrin hamısı avtomatik testlə yoxlanılıb** (məktub göndərmədən): 2.x, 3.x, 4.x, 5.x, 7.x, 8, 9.x, 11.1 — `ChangeRequestTest`, `BookingControlTest`, `SeatingTest`, `WaitlistTest`, `MessageCentreTest`, `TripDayTest`, `GuideLibraryTest`, `CampaignTest`, `MarketingSegmentTest`, `AlertsTest`, `PrivacyRequestTest`, `EmailDesignTest`.
- **Real göndərilib (staging, yeni dizaynla):** 2.1 (DT-H6SUDNZV), 2.2, 2.3 (VE-4SBDZQZJ), 11.1 (PR-EDVEXT), trip_reminder şablonu. Qalanları istifadəçi ilə **bir-bir** yoxlanacaq — hər göndərişdən əvvəl xəbər verilir.
- Staging-də **scheduler cron qoşulmayıb** — 4.x, 7.2–7.4 və 9.5 üçün test zamanı (razılıqla) qoşulacaq və ya əmr əl ilə işə salınacaq.


---

## 0. Qoşulma addımları (bir dəfə)

- [ ] SMTP xidməti seçildi (Resend / Mail.ru ödənişli / başqa) və hesab açıldı.
- [ ] DNS: SPF, DKIM (xidmətin verdiyi qeydlər) və **DMARC** (`_dmarc` TXT, hələ yoxdur) əlavə olundu.
- [ ] `.env` (əvvəl staging, sonra production): `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` / API açarı, `MAIL_FROM_ADDRESS=noreply@dreamtourpa.com`, `MAIL_FROM_NAME=DreamTour`. Sonra `php artisan optimize` və növbə xidmətini restart.
- [ ] Staging-də `MAIL_REDIRECT_TO` öz test ünvanımıza qalır (staging müştəriyə heç vaxt yazmır).
- [ ] **Office ünvanı:** Settings-də `notification_email` (vergüllə bir neçə ünvan olar), yoxdursa `email`. Visa üçün `visa_email`. Jenn-in ünvanı burada olmalıdır.
- [ ] Scheduler cron (istifadəçinin razılığı ilə): `* * * * * www-data php /var/www/dreamtourpa/artisan schedule:run` — bunsuz 4.2 və 6.2 işləmir.

## 1. Ümumi yoxlamalar (hər məktubda)

- [ ] Kimdən: `DreamTour <noreply@dreamtourpa.com>`; "Reply" ofisin ünvanına gedir.
- [ ] Gmail, Outlook və telefonda görünüş səliqəlidir (layout `resources/views/emails/layout.blade.php`), linklər işləyir.
- [ ] Spam qovluğuna düşmür; Gmail-də "Show original" → SPF/DKIM/DMARC = PASS.
- [ ] **Messages › Sent messages**-də sətir yaranır, status `Sent` olur, "Logged only" yazısı **yoxdur**.
- [ ] Bronla bağlı məktub bron səhifəsinin **Messages** kartında və **Activity history**-də görünür.
- [ ] Yanlış ünvan (məs. mövcud olmayan domen): status `Failed`, səbəb yazılır, **Alerts**-də "Message not delivered: …" çıxır, "Resend" işləyir.

---

## 2. Saytdan gələn müraciətlər (avtomatik)

| # | Nə vaxt | Kimə | Mailable / kod | Necə test edək | Gözlənilən |
|---|---|---|---|---|---|
| 2.1 | Sayt üzərindən **tur bronu** (tarixli) göndəriləndə | Müştəri + ofis | `BookingReceived` (müştəri və `forAdmin`) — `BookingMail::submitted()`; `BookingPageController@store`, `BookingController@store` | Saytda bir tura bron et | Müştəriyə "bronunuz alındı", ofisə ayrıca bildiriş; bron səhifəsində "Confirmation email sent" vaxtı |
| 2.2 | **Əlaqə / zəng / private tur / sürətli sorğu** formu | Müştəri + ofis | `EnquiryReceived` — `BookingMail::enquiry()`; `BookingController@store` (tarixsiz) | Contact və Private tours formlarını göndər | Müştəriyə təşəkkür, ofisə sorğu mətni |
| 2.3 | **Viza sorğusu** | Yalnız ofis (`visa_email`, yoxdursa `email`) | `VisaEnquiryReceived` — `VisaEnquiryController@store` | Visa Support səhifəsindən sorğu göndər | Ofisə sorğu; müştəriyə məktub **getmir** (qərar lazımdırsa qeyd et) |

## 3. Admin əməliyyatları (avtomatik)

| # | Nə vaxt | Kimə | Mailable / kod | Necə test edək | Gözlənilən |
|---|---|---|---|---|---|
| 3.1 | Bron statusu **Confirmed** edilir | Müştəri (bir dəfə) | `BookingConfirmed` — `BookingMail::confirmed()`; `Admin\BookingController` (status) | Bronu Confirmed et, sonra başqa statusa keçirib yenə Confirmed et | Bir dəfə gedir (`confirmed_notice_sent_at`), ikinci dəfə getmir |
| 3.2 | **Admin paneldən yeni bron** (New booking) — status Confirmed və "Send confirmation" seçimi açıq | Müştəri | `BookingConfirmed` — `ManualBookingController@store` | Admin › New booking, e-poçt seçimi açıq | Təsdiq məktubu |
| 3.3 | Instalment ilə bron **Confirmed** edilir (turda "Offer instalments" açıq, müştəri "Deposit + monthly instalments" seçib) | Müştəri (bir dəfə) | `InstalmentPlan` — `BookingMail::instalmentPlan()` (`BookingMail::confirmed()`-dən) | Instalment-li bron et, Confirmed et; sonra başqa statusa keçirib yenə Confirmed et | Qeydiyyatda göstərilən planla eyni məbləğlər və tarixlər; bir dəfə gedir (`payment_plan_sent_at`); instalment-siz bronda getmir |
| 3.3 | Bron səhifəsində **"Send seat numbers"** | Müştəri | `SeatAssignment` — `SeatNotices::send()`; `Admin\BookingController` | Oturacaqları təyin et, düyməni bas | Oturacaq nömrələri; dəyişməyibsə təkrar getmir |
| 3.4 | Oturacaq planında **Publish** + "email guests" seçimi | Oturacaq dəyişən bütün müştərilər | `SeatAssignment` — `Seating::publish()` | Vehicles & seating › tarix › Publish (email açıq) | Yalnız oturacağı dəyişənlərə gedir |
| 3.5 | Waitlist-də **"Email the offer"** | Gözləmə siyahısındakı şəxs | `WaitlistSeatAvailable` — `Waitlist::offer()` | Waitlist › ⋯ › Email the offer | "Yer boşaldı" məktubu |

## 4. Planlı (scheduler cron lazımdır)

| # | Nə vaxt | Kimə | Kod | Necə test edək | Gözlənilən |
|---|---|---|---|---|---|
| 4.1 | Hər gün 09:00 — səfərə 2 gün qalmış **oturacaq nömrələri** | Oturacağı təyin olunmuş müştərilər | `bookings:send-seat-notices --days=2` → `SeatAssignment` | `php artisan bookings:send-seat-notices --days=2` əl ilə | Yalnız dəyişən/hələ bildirilməyənlərə |
| 4.2 | Hər gün 09:00 (Toronto) — **balans xatırlatmaları** (14/7/3/1 gün + son ödəniş günü) | Borcu olan müştərilər | `messages:run-rules` → `Messages::runRule()` → `SendMessage` | Templates & reminders › qaydanı aç › **Run now** | Tam ödənmiş, ləğv, pulsuz, pauzada olanlara **getmir** (AT-09); təkrar işə salanda ikinci dəfə getmir |

## 5. Mesaj mərkəzi (əl ilə, CRM §14)

| # | Nə vaxt | Kimə | Kod | Necə test edək | Gözlənilən |
|---|---|---|---|---|---|
| 5.1 | Roster-də **"Message passengers"** / bron səhifəsində **"Send message"** | Seçilən bronlar | `MessageController@send` → `Messages::queue()` → `SendMessage` + `TemplatedMessage` | Bir tarixə 2–3 test bronu ilə şablon göndər | Hər kəsə öz dəyişənləri ilə; ləğv olunmuşlar siyahıdan səbəbi ilə çıxır |
| 5.2 | Sent messages-də **Resend** | Eyni alıcı | `Messages::resend()` | Bir mesajı yenidən göndər | Yeni sətir "Resent by …", eyni mətn |
| 5.3 | **11 şablonun** hər biri | — | `message_templates` | Hər şablonu özünə göndər (General, Balance reminder, Deposit received, Fully paid, Booking confirmation, Itinerary, Seats ready, Pickup changed, Trip reminder, Trip-day time update, Trip changed) | Dəyişənlər dolu, boş "{…}" qalmır |
| 5.4 | Bron üçün **Pause messages** | — | `MessageController@pause` | Pauza et, sonra 5.1 və 4.2-ni yoxla | Pauzadakı bron hər ikisindən çıxır |

## 6. Gələcək modullar (əlavə olunduqca)

- [x] 15 dəqiqəlik qeydiyyat linkləri (§18) — **məktub göndərmir**: link admin-dən kopyalanır və ya WhatsApp ilə paylaşılır. Linklə edilən bron adi bron kimi 2.1-dəki məktubları göndərir (müştəri + ofis) — SMTP qoşulanda linklə bir bron edib 2.1-i yoxla.
- [x] Referral partnyorlar (§17) — **məktub göndərmir** (partnyor login-i admin tərəfindən parol ilə yaradılır, ödəniş bildirişi yoxdur). Partnyor linki ilə edilən bron 2.1-dəki adi məktubları göndərir.
- [x] Səfər günü (§13) — aşağıdakı 7-ci bölməyə bax.
- [ ] WhatsApp (Meta hesabı ilə)

## 7. Səfər günü (CRM §13)

| # | Nə vaxt | Kimə | Kod | Necə test edək | Gözlənilən |
|---|---|---|---|---|---|
| 7.1 | Day plan-da **"Change time"** + "Tell the guests now" | Tarixin bütün aktiv bronları (ləğv, pauza, hamısı no-show olanlar xaric) | `TripPlanController@changeTime` → `TripDay::changeTime()` → şablon **Trip-day time update** (`stop_timing`) | Test tarixində dayanacaq vaxtını dəyiş | Köhnə və yeni vaxt, görüş yeri, qonaq qeydi məktubda; Day plan-da "N guests told — N sent" |
| 7.2 | **Avtobusa qayıdışdan** 30 və 15 dəq əvvəl (tənzimlənir) | Eyni | `trip:send-reminders` (hər dəqiqə, cron lazımdır) → şablon **Back-to-bus reminder** | Tarixdə "Switch alerts on", dayanacağın "bus leaves" vaxtını 31 dəq sonraya qoy, 1–2 dəq gözlə | Bir dəfə gəlir; vaxt dəyişsə köhnə xatırlatma getmir (AT-11) |
| 7.3 | **Gedişdən** 120 dəq əvvəl (tənzimlənir) | Eyni | `trip:send-reminders` → şablon **Departure reminder** | Alerts açıq, gediş vaxtı 2 saat sonra olan test tarixi | Bir dəfə gəlir, pickup və oturacaq məlumatı ilə |
| 7.4 | Vaxt dəyişikliyindən sonrakı 10 dəq | — | `TripDay::sendDue()` | 7.1-dən dərhal sonra 7.2 pəncərəsinə düşən vaxt | Qonaq ikinci (təkrar) məktub **almır** |

## 8. Bələdçilər

- [ ] `{Trip Guides}` dəyişəni: dərc olunmuş qonaq bələdçisi olan tur üçün **Itinerary available** şablonuna `{Trip Guides}` əlavə et, özünə göndər — link işləyir, bələdçi səhifəsi açılır. Bələdçi modulu özü məktub göndərmir.

## 9. Marketinq kampaniyaları (CRM §19, CASL)

| # | Nə vaxt | Kimə | Kod | Necə test edək | Gözlənilən |
|---|---|---|---|---|---|
| 9.1 | Kampaniyada **Send test** | Yazılan işçi ünvanı | `Campaigns::sendTest()` (source `campaign_test:`) | Özünə test göndər | Mövzu "[Test] …", nəticələrdə sayılmır |
| 9.2 | **Send now** | Seqmentdə e-poçt razılığı olan, ünvanı düzgün, do-not-contact və bloklayan statusu olmayanlar | `Campaigns::start()` → `SendMessage` (dəqiqədə `campaign_rate_per_minute`) | 2–3 test müştərisi ilə seqment (biri razılıqsız, biri do-not-contact) | Yalnız razılığı olan alır; sonunda göndərən məlumatı və **şəxsi Unsubscribe linki** |
| 9.3 | Gmail-də "Unsubscribe" düyməsi | — | `List-Unsubscribe` + `List-Unsubscribe-Post` başlıqları, `/unsubscribe/{id}` | 9.2 məktubunda Gmail-in yuxarıdakı "Unsubscribe" düyməsini bas | Müştərinin e-poçt razılığı geri götürülür, tarixçədə "Unsubscribe link" |
| 9.4 | Məktubdakı Unsubscribe linki | — | `UnsubscribeController` | Linki aç → "Unsubscribe" / "email, SMS and WhatsApp" | Təsdiq səhifəsi; sonrakı kampaniya bu şəxsə getmir, bron məktubları getməyə davam edir |
| 9.5 | **Schedule** | Eyni | `campaigns:dispatch-due` (hər dəqiqə, cron lazımdır) | 5 dəq sonraya planla | Vaxtında başlayır |
| 9.6 | Göndərmə zamanı abunədən çıxan | — | `SendMessage` göndərmədən əvvəl `Consent::blocked()` | Böyük seqmentdə göndərmə gedərkən bir alıcını unsubscribe et | Ona getmir: "Not sent: No Email opt-in at the time of sending" |

## 10. Landing səhifələri (CRM §20)

- [ ] Landing səhifəsinin forması **məktub göndərmir** — müraciət lead olur. Formadakı "Send me news" qutusu işarələnibsə müştəri e-poçt marketinqinə yazılır (9-cu bölmədəki kampaniyalar ona gedə bilər). Lazım olsa, ofisə "yeni lead" bildirişi gələcəkdə əlavə edilə bilər.

## 11. Şəxsi məlumat müraciətləri (CRM §24)

| # | Nə vaxt | Kimə | Kod | Necə test edək | Gözlənilən |
|---|---|---|---|---|---|
| 11.1 | `/privacy-request` formasından müraciət | Formada yazılan e-poçt | `PrivacyRequestController::store` → `Messages::queueTo` (source `privacy_request`) | Öz ünvanınla "Copy of my data" göndər | "We received your privacy request PR-…" məktubu, istinad nömrəsi və 30 gün qeydi ilə |
| 11.2 | Giriş müraciətinin cavabı | — | Avtomatik məktub YOXDUR | Admin JSON faylı yükləyir və özü göndərir | Faylı müştərinin qeydiyyatdakı ünvanına əl ilə göndərmək |

## 12. Sprint 1–2 (8 dekabr 2026)

| # | Nə vaxt | Kimə | Kod | Necə test edək | Gözlənilən |
|---|---|---|---|---|---|
| 12.1 | Admin › **Seat holds** › "Hold seats" (+ "Email the deadline…" işarəli) | Yer saxlanılan şəxsin e-poçtu | `SeatHolds::create()` → `SeatHolds::notify()` → `Messages::queueTo` (source `seat_hold`) | Öz ünvanınla 1 yer saxla | Mövzu "Your seats are held until …"; son tarix (Toronto), referans, ödəniş ekran görüntüsü linki; link açılır və şəkil yükləmək olur |
| 12.2 | Səfər günü planında **vaxt dəyişikliyi / dayanacaq ləğvi / yeni dayanacaq / dayanacaq məlumatı** dəyişəndə | Tarixin **tour leader**-i və bütün **superadmin**-lər (dəyişikliyi edən xaric) | `TripDay::tellTeam()` → `Messages::queueTo` (source `trip_plan_team`) | Test tarixinə özünü leader təyin et, başqa hesabla vaxtı dəyiş | Mövzu "Day plan changed — …"; dəyişiklik, kim etdi, plan linki. Bitmiş tarixlər üçün göndərilmir |
| 12.3 | Natamam qeydiyyat (30 dəq sonra) | — | `BookingAttempts::followUp()` | Formanı 3-cü addımda yarımçıq burax | Məktub **getmir** — lead + staff alert yaranır |
| 12.4 | Yer saxlaması → ödəniş ekran görüntüsü | — | `SeatHolds::submitProof()` | 12.1 linkindən şəkil yüklə | Məktub getmir — "Payment to verify" alert-i yaranır |

| 12.5 | Tur tarixinin **gediş və ya qayıdış vaxtı** dəyişəndə (tur forması › Dates) | Tarixin tour leader-i və superadmin-lər (dəyişikliyi edən xaric) | `TourDepartureController@update` → `TripDay::tellTeam()` (source `trip_plan_team`) | Test tarixinə leader təyin et, vaxtı dəyiş | Mövzu "Trip time changed — …"; köhnə → yeni vaxt. Vaxt dəyişmədən saxlayanda məktub getmir |
| 12.6 | Saytda **abunə forması** (ana səhifə, About us, Visa) | Yazılan ünvan | `NewsletterController@store` → `Messages::queueTo` (source `newsletter_confirm`) | Öz ünvanını yaz, məktubdakı düyməni bas | "Please confirm your DreamTour subscription"; düyməyə basana qədər abunə yazılmır; link 7 gün işləyir; eyni ünvana 10 dəqiqədə ən çoxu bir məktub |

## 13. Dashboard xəbərdarlıqları (fərdiləşdirilən dashboard, Faza 2 — 22 dekabr 2026)

İşçilərə gedir, müştəriyə yox. Default olaraq **hamısı söndürülüb**: Dashboard Settings › Alerts › qaydanı aç › "Email notification" yandırılmalıdır.

- [ ] 13.1 **Xəbərdarlıq xülasəsi** (`App\Mail\DashboardAlertsDigest`, view `emails/dashboard-alerts`). Kimə: qaydada seçilmiş rolların istifadəçiləri (default: superadmin), yalnız bu növ rəqəmi görməyə icazəsi olanlar. Nə vaxt: `php artisan dashboard:alerts` (scheduler hər 5 dəqiqə — **cron lazımdır**) və ya cron olmadan dashboard açılanda (ən çoxu 5 dəqiqədə bir). Bir yoxlamada bir nəfərə bir məktub; "Daily/Weekly" seçiləndə açıq xəbərdarlıq gündə/həftədə bir təkrarlanır, "Once" — yalnız ilk dəfə. Yoxlama: "No tour leader" qaydasında email-i yandır → rəhbəri olmayan 5 gün içində gedən tur → məktubda tur adı, link işləyir, "Open the dashboard" düyməsi. Test: `DashboardAlertsTest::test_email_digest_goes_to_recipients_with_access_once_per_repeat`.

## 14. Faktura (28 dekabr 2026)

- [ ] 14.1 **Faktura məktubu** (source `invoice:ID`, `Invoices::email()`). Kimə: bronun e-poçtu. Nə vaxt: bron › "Create invoice" + "Also email the PDF", və ya faktura sətrindəki göndər düyməsi. Gözlənilən: mövzu "Invoice INV-… — tur adı", məbləğ və balans, əlavədə açılan PDF; Messages › Resend də PDF-i əlavə edir. Test: `InvoiceTest`.

## 15. Hissəli ödəniş xatırlatması (28 dekabr 2026)

- [ ] 15.1 **Instalment reminder** (şablon `instalment_due`, source `rule:payment_reminder:instalment-TARİX`). Kimə: hissəli ödəniş planı olan və həmin gün hissəsinin vaxtı çatan bronun e-poçtu. Nə vaxt: "Balance reminders" qaydası yanılıdırsa, hər gün 09:00 (Toronto). Gözlənilən: yalnız vaxtı çatmış məbləğ; təsdiq gözləyən ödəniş varsa məktub getmir. Test: `MessageCentreTest`.
