<?php

use App\Http\Controllers\Admin\AboutController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\ContactController;
use App\Http\Controllers\Admin\ContactItemController;
use App\Http\Controllers\Admin\FaqController;
use App\Http\Controllers\Admin\PageController;
use App\Http\Controllers\Admin\PermissionController;
use App\Http\Controllers\Admin\ReviewController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\SocialController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\WordController;
use App\Http\Controllers\Admin\CmsPageController;
use App\Http\Controllers\Admin\PageSectionController;
use App\Http\Controllers\Admin\NavigationItemController;
use App\Http\Controllers\Admin\TourCatalogueController;
use App\Http\Controllers\Admin\TourController;
use App\Http\Controllers\Admin\TourStructureController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\FrontPageController;
use App\Http\Controllers\BookingController as FrontBookingController;
use App\Http\Controllers\TourPageController;
use App\Http\Controllers\BookingPageController;
use App\Http\Controllers\ReviewController as FrontReviewController;
use App\Http\Controllers\Admin\BookingController as AdminBookingController;
use App\Http\Controllers\Admin\DomainContentController;
use App\Http\Controllers\Admin\CompanyContentController;

$frontPages = [
    '/' => 'home',
    'about' => 'about',
    'contact' => 'contact',
    'cruises' => 'cruises',
    'favorites' => 'favorites',
    'gallery' => 'gallery',
    'international-tours' => 'international-tours',
    'multi-day-tours' => 'multi-day-tours',
    'one-day-tours' => 'one-day-tours',
    'private-tours' => 'private-tours',
    'visa-support' => 'visa-support',
    'privacy-policy' => 'privacy-policy',
    'terms-and-conditions' => 'terms-and-conditions',
    'refund-policy' => 'refund-policy',
    'waiver' => 'waiver',
];

foreach ($frontPages as $uri => $view) {
    Route::get($uri, [FrontPageController::class, 'show'])
        ->defaults('pageKey', $view)
        ->middleware('frontend.copy')
        ->name("front.{$view}");
}
Route::get('sitemap.xml', [\App\Http\Controllers\SitemapController::class, 'sitemap'])->name('sitemap');
Route::get('robots.txt', [\App\Http\Controllers\SitemapController::class, 'robots'])->name('robots');
Route::post('booking-requests', [FrontBookingController::class,'store'])->middleware(['throttle:10,1', 'form.guard'])->name('front.bookings.store');
// Project reports kept in docs/ (Markdown), shown in the browser as plain UTF-8 text.
Route::get('docs/{name}.md', function (string $name) {
    $path = base_path('docs/'.$name.'.md');
    abort_unless(preg_match('/^[A-Za-z0-9-]+$/', $name) && is_file($path), 404);
    return response()->file($path, ['Content-Type' => 'text/plain; charset=utf-8', 'X-Robots-Tag' => 'noindex']);
})->name('docs.markdown');
Route::post('visa-enquiries', [\App\Http\Controllers\VisaEnquiryController::class, 'store'])->middleware(['throttle:10,1', 'form.guard'])->name('front.visa-enquiries.store');
Route::get('tours/{slug}', [TourPageController::class,'show'])->middleware('frontend.copy')->name('front.tours.show');
Route::get('tours/{slug}/book', [BookingPageController::class, 'create'])->middleware('frontend.copy')->name('front.tours.book');
Route::get('tours/{slug}/waiver', [BookingPageController::class, 'waiver'])->middleware('frontend.copy')->name('front.tours.waiver');
Route::get('tours/{slug}/waitlist', [\App\Http\Controllers\WaitlistPageController::class, 'create'])->middleware('frontend.copy')->name('front.waitlist.create');
Route::post('tours/{slug}/waitlist', [\App\Http\Controllers\WaitlistPageController::class, 'store'])->middleware(['throttle:6,1', 'form.guard'])->name('front.waitlist.store');
// The guest's own trip page (signed link per booking, CRM §13).
Route::get('trip/{id}', [\App\Http\Controllers\GuestTripController::class, 'show'])->whereNumber('id')->middleware(['signed', 'throttle:60,1'])->name('front.trip');
// Campaign landing pages (CRM §20).
Route::get('lp/{slug}', [\App\Http\Controllers\LandingPageController::class, 'show'])->name('front.landing.show');
Route::post('lp/{slug}', [\App\Http\Controllers\LandingPageController::class, 'request'])->middleware(['throttle:6,1', 'form.guard'])->name('front.landing.request');
// Unsubscribe from promotions (signed link in every marketing email). Links of merged (archived) customers keep working.
Route::get('unsubscribe/{customer}', [\App\Http\Controllers\UnsubscribeController::class, 'show'])->middleware(['signed', 'throttle:30,1'])->name('front.unsubscribe')->withTrashed();
Route::post('unsubscribe/{customer}', [\App\Http\Controllers\UnsubscribeController::class, 'store'])->middleware(['signed', 'throttle:30,1'])->name('front.unsubscribe.store')->withTrashed();
// Personal-data requests: copy / correction / deletion (CRM §24).
Route::post('subscribe', [\App\Http\Controllers\NewsletterController::class, 'store'])->middleware(['throttle:5,1', 'form.guard'])->name('front.newsletter.store');
Route::get('subscribe/confirm/{customer}', [\App\Http\Controllers\NewsletterController::class, 'confirm'])->middleware(['signed', 'throttle:30,1'])->name('front.newsletter.confirm');
Route::get('hold/{hold}', [\App\Http\Controllers\SeatHoldPageController::class, 'show'])->middleware(['signed', 'throttle:30,1'])->name('front.hold');
Route::post('hold/{hold}', [\App\Http\Controllers\SeatHoldPageController::class, 'proof'])->middleware(['signed', 'throttle:10,1'])->name('front.hold.proof');
Route::get('privacy-request', [\App\Http\Controllers\PrivacyRequestController::class, 'show'])->middleware('frontend.copy')->name('front.privacy-request');
Route::post('privacy-request', [\App\Http\Controllers\PrivacyRequestController::class, 'store'])->middleware(['throttle:3,1', 'form.guard'])->name('front.privacy-request.store');
// Published guest guides (destination guide library) and their files.
Route::get('guides/{slug}', [\App\Http\Controllers\GuidePageController::class, 'show'])->middleware('frontend.copy')->name('front.guides.show');
Route::get('guides/files/{file}', [\App\Http\Controllers\Admin\GuideController::class, 'file'])->middleware('throttle:60,1')->name('guides.file');
// Private 15-minute registration links (CRM §18): rate-limited against guessing.
Route::get('r/{token}', [\App\Http\Controllers\RegistrationLinkController::class, 'show'])->middleware('throttle:20,1')->name('front.registration-link');
Route::post('tours/{slug}/book/progress', [BookingPageController::class, 'progress'])->middleware('throttle:30,1')->name('front.tours.book.progress');
Route::post('tours/{slug}/book', [BookingPageController::class, 'store'])->middleware(['throttle:10,1', 'form.guard:noduplicate'])->name('front.tours.book.store');
Route::get('booking/{booking}', [BookingPageController::class, 'thankYou'])->middleware(['signed', 'frontend.copy'])->name('front.bookings.thank-you');
Route::post('tours/{slug}/reviews', [FrontReviewController::class, 'store'])->middleware(['throttle:5,1', 'form.guard'])->name('front.reviews.store');

Route::prefix('admin')->group(function () {
    // Someone already signed in goes straight to the dashboard (redirectUsersTo in bootstrap/app.php).
    Route::get('/', [PageController::class, 'login'])->middleware('guest')->name('login');
    // At most 6 attempts a minute per visitor, so passwords cannot be guessed at speed.
    Route::post('/login', [AuthController::class, 'login_submit'])->middleware(['guest', 'throttle:6,1'])->name('login_submit');

    // Two-factor screens: signed in with a password, before the code (CRM §24).
    Route::middleware('auth')->prefix('two-factor')->name('two-factor.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\TwoFactorController::class, 'challenge'])->name('challenge');
        Route::post('/', [\App\Http\Controllers\Admin\TwoFactorController::class, 'verify'])->middleware('throttle:10,1')->name('verify');
        Route::get('setup', [\App\Http\Controllers\Admin\TwoFactorController::class, 'setup'])->name('setup');
        Route::post('setup', [\App\Http\Controllers\Admin\TwoFactorController::class, 'confirm'])->middleware('throttle:10,1')->name('confirm');
    });

    Route::middleware(['auth', 'two-factor', 'partner.scope', 'region.scope'])->group(function () {
        Route::get('/home', [\App\Http\Controllers\Admin\DashboardStudioController::class, 'show'])->name('home');
        // The earlier fixed dashboard, kept while the customizable one is reviewed on staging.
        Route::get('/home/classic', [PageController::class, 'home'])->name('home.classic');
        Route::prefix('dashboards')->name('dashboard-studio.')->controller(\App\Http\Controllers\Admin\DashboardStudioController::class)->group(function () {
            Route::post('query', 'query')->middleware('throttle:120,1')->name('query');
            Route::post('prefs', 'prefs')->name('prefs');
            Route::post('rates', 'rates')->name('rates');
            Route::get('alerts', 'alerts')->middleware('throttle:60,1')->name('alerts');
            Route::post('alerts/{event}/dismiss', 'dismissAlert')->whereNumber('event')->name('alerts.dismiss');
            Route::post('alert-rules', 'storeRule')->name('alert-rules.store');
            Route::put('alert-rules/{rule}', 'updateRule')->whereNumber('rule')->name('alert-rules.update');
            Route::put('access', 'updateAccess')->name('access.update');
            Route::post('access/reset', 'resetAccess')->name('access.reset');
            Route::delete('alert-rules/{rule}', 'destroyRule')->whereNumber('rule')->name('alert-rules.destroy');
            Route::post('/', 'store')->name('store');
            Route::get('{dashboard}', 'data')->whereNumber('dashboard')->name('data');
            Route::put('{dashboard}', 'update')->whereNumber('dashboard')->name('update');
            Route::delete('{dashboard}', 'destroy')->whereNumber('dashboard')->name('destroy');
            Route::post('{dashboard}/reset', 'reset')->whereNumber('dashboard')->name('reset');
            Route::get('{dashboard}/versions', 'versions')->whereNumber('dashboard')->name('versions');
            Route::post('{dashboard}/versions/{version}/restore', 'restoreVersion')->whereNumber(['dashboard', 'version'])->name('versions.restore');
        });
        Route::post('appearance', [\App\Http\Controllers\Admin\AppearanceController::class, 'update'])->middleware('throttle:30,1')->name('admin.appearance');
        Route::get('security', [\App\Http\Controllers\Admin\TwoFactorController::class, 'manage'])->name('security.manage');
        Route::post('security/recovery-codes', [\App\Http\Controllers\Admin\TwoFactorController::class, 'newCodes'])->name('security.codes');
        Route::post('security/disable', [\App\Http\Controllers\Admin\TwoFactorController::class, 'disable'])->name('security.disable');
        Route::post('security/roles', [\App\Http\Controllers\Admin\TwoFactorController::class, 'roles'])->name('security.roles');
        Route::post('users/{user}/two-factor-reset', [\App\Http\Controllers\Admin\TwoFactorController::class, 'reset'])->name('security.reset');
        Route::get('search', [\App\Http\Controllers\Admin\SearchController::class, 'index'])->name('admin.search');
        Route::get('/logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('activity-history', [\App\Http\Controllers\Admin\ActivityLogController::class, 'index'])->name('activity-log.index');
        Route::get('recently-deleted', [\App\Http\Controllers\Admin\TrashController::class, 'index'])->name('trash.index');
        Route::post('recently-deleted/{type}/{id}/restore', [\App\Http\Controllers\Admin\TrashController::class, 'restore'])->whereNumber('id')->name('trash.restore');

        Route::resources([
            'users' => UserController::class,
            'roles' => RoleController::class,
            'permissions' => PermissionController::class,
            'faqs' => FaqController::class,
            'reviews' => ReviewController::class,
            'abouts' => AboutController::class,
            'contact_items' => ContactItemController::class,
            'socials' => SocialController::class,
        ]);
        // Copy rows are generated from the templates by UiCopySeeder; only the wording is editable.
        Route::resource('words', WordController::class)->only(['index', 'edit', 'update']);

        // Pages are bound to the front-end routes and blade templates, so only their content is editable.
        Route::resource('cms-pages', CmsPageController::class)->only(['index', 'edit', 'update']);
        Route::resource('page-sections', PageSectionController::class)->only(['index', 'edit', 'update']);
        Route::resource('navigation-items', NavigationItemController::class)->except('show');
        Route::resource('tours', TourController::class)->except('show');
        Route::post('tours/{tour}/duplicate', [\App\Http\Controllers\Admin\TourDuplicateController::class, 'store'])->name('tours.duplicate');
        Route::get('tour-filters', [\App\Http\Controllers\Admin\TourFilterController::class, 'index'])->name('tour-filters.index');
        Route::resource('inclusions', \App\Http\Controllers\Admin\InclusionController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::post('tour-filters', [\App\Http\Controllers\Admin\TourFilterController::class, 'store'])->name('tour-filters.store');
        Route::put('tour-filters/{tour_filter}', [\App\Http\Controllers\Admin\TourFilterController::class, 'update'])->name('tour-filters.update');
        Route::delete('tour-filters/{tour_filter}', [\App\Http\Controllers\Admin\TourFilterController::class, 'destroy'])->name('tour-filters.destroy');
        Route::post('tour-filters/{tour_filter}/options', [\App\Http\Controllers\Admin\TourFilterController::class, 'storeOption'])->name('tour-filter-options.store');
        Route::put('tour-filter-options/{option}', [\App\Http\Controllers\Admin\TourFilterController::class, 'updateOption'])->name('tour-filter-options.update');
        Route::delete('tour-filter-options/{option}', [\App\Http\Controllers\Admin\TourFilterController::class, 'destroyOption'])->name('tour-filter-options.destroy');
        // Staff-made bookings (CRM §6); registered before the resource so "new" is not read as a booking id.
        Route::get('bookings/new', [\App\Http\Controllers\Admin\ManualBookingController::class, 'create'])->name('bookings.create');
        Route::post('bookings', [\App\Http\Controllers\Admin\ManualBookingController::class, 'store'])->name('bookings.store');
        Route::post('bookings/{booking}/passengers/{passenger}/move', [\App\Http\Controllers\Admin\ManualBookingController::class, 'movePassenger'])->name('booking-passengers.move');
        Route::post('bookings/{booking}/passengers/{passenger}/cancel', [\App\Http\Controllers\Admin\ManualBookingController::class, 'cancelPassenger'])->name('booking-passengers.cancel');
        Route::get('bookings/customer-lookup', [\App\Http\Controllers\Admin\ManualBookingController::class, 'customers'])->name('bookings.customer-lookup');
        Route::resource('bookings', AdminBookingController::class)->only(['index','show','update','destroy']);
        Route::get('payments', [\App\Http\Controllers\Admin\PaymentReportController::class, 'index'])->name('payments.index');
        Route::get('bookings/{booking}/statement', [\App\Http\Controllers\Admin\ReceiptController::class, 'statement'])->name('receipts.statement');
        Route::get('bookings/{booking}/payments/{payment}/receipt', [\App\Http\Controllers\Admin\ReceiptController::class, 'payment'])->name('receipts.payment');
        Route::post('bookings/{booking}/invoices', [\App\Http\Controllers\Admin\InvoiceController::class, 'store'])->name('invoices.store');
        Route::get('bookings/{booking}/invoices/{invoice}', [\App\Http\Controllers\Admin\InvoiceController::class, 'show'])->name('invoices.show');
        Route::post('bookings/{booking}/invoices/{invoice}/email', [\App\Http\Controllers\Admin\InvoiceController::class, 'email'])->name('invoices.email');
        Route::post('bookings/{booking}/invoices/{invoice}/void', [\App\Http\Controllers\Admin\InvoiceController::class, 'void'])->name('invoices.void');
        Route::post('bookings/{booking}/payments', [\App\Http\Controllers\Admin\BookingPaymentController::class, 'store'])->name('booking-payments.store');
        Route::post('bookings/{booking}/payments/{payment}/confirm', [\App\Http\Controllers\Admin\BookingPaymentController::class, 'confirm'])->name('booking-payments.confirm');
        Route::post('bookings/{booking}/payments/{payment}/reject', [\App\Http\Controllers\Admin\BookingPaymentController::class, 'reject'])->name('booking-payments.reject');
        Route::post('bookings/{booking}/payments/{payment}/refund', [\App\Http\Controllers\Admin\BookingPaymentController::class, 'refund'])->name('booking-payments.refund');
        Route::post('bookings/{booking}/payments/{payment}/void', [\App\Http\Controllers\Admin\BookingPaymentController::class, 'void'])->name('booking-payments.void');
        Route::get('bookings/{booking}/payments/{payment}/proof', [\App\Http\Controllers\Admin\BookingPaymentController::class, 'proof'])->name('booking-payments.proof');
        Route::post('bookings/{booking}/adjustments', [\App\Http\Controllers\Admin\BookingPaymentController::class, 'adjust'])->name('booking-adjustments.store');
        Route::post('bookings/{booking}/adjustments/{adjustment}/void', [\App\Http\Controllers\Admin\BookingPaymentController::class, 'voidAdjustment'])->name('booking-adjustments.void');
        Route::put('bookings/{booking}/payment-terms', [\App\Http\Controllers\Admin\BookingPaymentController::class, 'terms'])->name('booking-payments.terms');
        Route::get('customers/labels', [\App\Http\Controllers\Admin\CustomerLabelController::class, 'index'])->name('customer-labels.index');
        Route::post('customers/labels/{kind}', [\App\Http\Controllers\Admin\CustomerLabelController::class, 'store'])->name('customer-labels.store');
        Route::put('customers/labels/{kind}/{id}', [\App\Http\Controllers\Admin\CustomerLabelController::class, 'update'])->name('customer-labels.update');
        Route::post('customers/labels/{kind}/{id}/archive', [\App\Http\Controllers\Admin\CustomerLabelController::class, 'archive'])->name('customer-labels.archive');
        Route::delete('customers/labels/{kind}/{id}', [\App\Http\Controllers\Admin\CustomerLabelController::class, 'destroy'])->name('customer-labels.destroy');
        Route::get('leads/stages', [\App\Http\Controllers\Admin\LeadStageController::class, 'index'])->name('lead-stages.index');
        Route::post('leads/stages', [\App\Http\Controllers\Admin\LeadStageController::class, 'store'])->name('lead-stages.store');
        Route::put('leads/stages/{stage}', [\App\Http\Controllers\Admin\LeadStageController::class, 'update'])->name('lead-stages.update');
        Route::post('leads/stages/{stage}/move', [\App\Http\Controllers\Admin\LeadStageController::class, 'move'])->name('lead-stages.move');
        Route::post('leads/stages/{stage}/archive', [\App\Http\Controllers\Admin\LeadStageController::class, 'archive'])->name('lead-stages.archive');
        Route::delete('leads/stages/{stage}', [\App\Http\Controllers\Admin\LeadStageController::class, 'destroy'])->name('lead-stages.destroy');
        Route::patch('leads/{lead}/stage', [\App\Http\Controllers\Admin\LeadController::class, 'stage'])->name('leads.stage');
        Route::patch('leads/{lead}/assign', [\App\Http\Controllers\Admin\LeadController::class, 'assign'])->name('leads.assign');
        Route::patch('leads/{lead}/follow-up', [\App\Http\Controllers\Admin\LeadController::class, 'followUp'])->name('leads.follow-up');
        Route::post('leads/{lead}/notes', [\App\Http\Controllers\Admin\LeadController::class, 'note'])->name('leads.note');
        Route::post('leads/{lead}/convert', [\App\Http\Controllers\Admin\LeadController::class, 'convert'])->name('leads.convert');
        Route::put('leads/{lead}/tags', [\App\Http\Controllers\Admin\LeadController::class, 'tags'])->name('leads.tags');
        Route::resource('leads', \App\Http\Controllers\Admin\LeadController::class)->except(['edit']);
        Route::get('customers/import', [\App\Http\Controllers\Admin\CustomerImportController::class, 'create'])->name('customer-imports.create');
        Route::post('customers/import', [\App\Http\Controllers\Admin\CustomerImportController::class, 'store'])->name('customer-imports.store');
        Route::get('customers/import/{import}', [\App\Http\Controllers\Admin\CustomerImportController::class, 'show'])->name('customer-imports.show');
        Route::get('customers/import/{import}/map', [\App\Http\Controllers\Admin\CustomerImportController::class, 'edit'])->name('customer-imports.edit');
        Route::put('customers/import/{import}/map', [\App\Http\Controllers\Admin\CustomerImportController::class, 'update'])->name('customer-imports.update');
        Route::post('customers/import/{import}/commit', [\App\Http\Controllers\Admin\CustomerImportController::class, 'commit'])->name('customer-imports.commit');
        Route::get('customers/import/{import}/problems', [\App\Http\Controllers\Admin\CustomerImportController::class, 'problems'])->name('customer-imports.problems');
        Route::get('customers/duplicates', [\App\Http\Controllers\Admin\CustomerMergeController::class, 'index'])->name('customer-merge.index');
        Route::post('customers/duplicates/dismiss', [\App\Http\Controllers\Admin\CustomerMergeController::class, 'dismiss'])->name('customer-merge.dismiss');
        Route::get('customers/merge', [\App\Http\Controllers\Admin\CustomerMergeController::class, 'compare'])->name('customer-merge.compare');
        Route::post('customers/merge', [\App\Http\Controllers\Admin\CustomerMergeController::class, 'merge'])->name('customer-merge.merge');
        Route::post('customers/{customer}/restore', [\App\Http\Controllers\Admin\CustomerController::class, 'restore'])->name('customers.restore');
        Route::resource('customers', \App\Http\Controllers\Admin\CustomerController::class)->withTrashed(['show']);
        Route::get('email-previews', [\App\Http\Controllers\Admin\EmailPreviewController::class, 'index'])->name('email-previews.index');
        Route::get('email-previews/{key}', [\App\Http\Controllers\Admin\EmailPreviewController::class, 'show'])->name('email-previews.show');
        Route::resource('visa-enquiries', \App\Http\Controllers\Admin\VisaEnquiryController::class)->only(['index', 'show', 'update', 'destroy']);
        Route::get('legal-documents', [\App\Http\Controllers\Admin\LegalDocumentController::class, 'index'])->name('legal-documents.index');
        Route::get('legal-documents/{legal_document}/edit', [\App\Http\Controllers\Admin\LegalDocumentController::class, 'edit'])->name('legal-documents.edit');
        Route::put('legal-documents/{legal_document}', [\App\Http\Controllers\Admin\LegalDocumentController::class, 'update'])->name('legal-documents.update');
        Route::get('legal-document-versions/{version}', [\App\Http\Controllers\Admin\LegalDocumentController::class, 'version'])->name('legal-documents.version');
        Route::put('bookings/{booking}/details', [AdminBookingController::class, 'updateDetails'])->name('bookings.details');
        Route::put('bookings/{booking}/seats', [AdminBookingController::class, 'updateSeats'])->name('bookings.seats');
        Route::post('bookings/{booking}/seat-notice', [AdminBookingController::class, 'sendSeatNotice'])->name('bookings.seat-notice');
        Route::get('bookings/{booking}/payment-proof', [AdminBookingController::class, 'paymentProof'])->name('bookings.payment-proof');
        Route::put('reviews/{review}/moderate', [ReviewController::class, 'moderate'])->name('reviews.moderate');
        Route::post('departures/{departure}/prices', [TourStructureController::class, 'storePrice'])->name('tour-departure-prices.store');
        Route::delete('departures/{departure}/prices/{price}', [TourStructureController::class, 'destroyPrice'])->name('tour-departure-prices.destroy');
        Route::resource('vehicle-layouts', \App\Http\Controllers\Admin\VehicleLayoutController::class)->except('show');
        Route::resource('company-content', CompanyContentController::class)->except('show');
        Route::prefix('content/{resource}')->group(function(){Route::get('/',[DomainContentController::class,'index'])->name('domain-content.index');Route::get('create',[DomainContentController::class,'create'])->name('domain-content.create');Route::post('/',[DomainContentController::class,'store'])->name('domain-content.store');Route::get('{item}/edit',[DomainContentController::class,'edit'])->name('domain-content.edit');Route::put('{item}',[DomainContentController::class,'update'])->name('domain-content.update');Route::delete('{item}',[DomainContentController::class,'destroy'])->name('domain-content.destroy');});
        Route::post('gallery-albums/{album}/media',[DomainContentController::class,'storeMedia'])->name('gallery-media.store');
        Route::get('gallery-albums/{album}/media',[DomainContentController::class,'indexMedia'])->name('gallery-media.index');
        Route::get('gallery-albums/{album}/media/{medium}/edit',[DomainContentController::class,'editMedia'])->name('gallery-media.edit');
        Route::put('gallery-albums/{album}/media/{medium}',[DomainContentController::class,'updateMedia'])->name('gallery-media.update');
        Route::delete('gallery-albums/{album}/media/{medium}',[DomainContentController::class,'destroyMedia'])->name('gallery-media.destroy');
        Route::post('tours/{tour}/departures', [\App\Http\Controllers\Admin\TourDepartureController::class,'store'])->name('tour-departures.store');
        Route::get('tours/{tour}/structure/{section}', [TourStructureController::class,'index'])->name('tour-structure.index');
        Route::put('tours/{tour}/departures/{departure}', [\App\Http\Controllers\Admin\TourDepartureController::class,'update'])->name('tour-departures.update');
        Route::patch('tours/{tour}/departures/{departure}/status', [\App\Http\Controllers\Admin\TourDepartureController::class,'status'])->name('tour-departures.status');
        Route::get('departures/{departure}/passengers', [\App\Http\Controllers\Admin\RosterController::class, 'index'])->name('tour-departures.passengers');
        Route::post('departures/{departure}/passengers/{passenger}/attendance', [\App\Http\Controllers\Admin\RosterController::class, 'attendance'])->middleware('throttle:120,1')->name('passenger-attendance.update');
        Route::post('departures/{departure}/staff', [\App\Http\Controllers\Admin\DepartureStaffController::class, 'store'])->name('departure-staff.store');
        Route::delete('departures/{departure}/staff/{assignment}', [\App\Http\Controllers\Admin\DepartureStaffController::class, 'destroy'])->name('departure-staff.destroy');
        Route::get('departures/{departure}/seating', [\App\Http\Controllers\Admin\SeatingController::class, 'show'])->name('seating.show');
        Route::middleware('throttle:240,1')->group(function () {
            Route::post('departures/{departure}/seating/place', [\App\Http\Controllers\Admin\SeatingController::class, 'place'])->name('seating.place');
            Route::post('departures/{departure}/seating/block', [\App\Http\Controllers\Admin\SeatingController::class, 'block'])->name('seating.block');
            Route::post('departures/{departure}/seating/autofill', [\App\Http\Controllers\Admin\SeatingController::class, 'autofill'])->name('seating.autofill');
        });
        Route::post('departures/{departure}/seating/publish', [\App\Http\Controllers\Admin\SeatingController::class, 'publish'])->name('seating.publish');
        Route::get('departures/{departure}/seating/export/{format}', [\App\Http\Controllers\Admin\SeatingController::class, 'export'])->name('seating.export');
        Route::post('departures/{departure}/vehicles', [\App\Http\Controllers\Admin\SeatingController::class, 'storeVehicle'])->name('departure-vehicles.store');
        Route::put('departures/{departure}/vehicles/{vehicle}', [\App\Http\Controllers\Admin\SeatingController::class, 'updateVehicle'])->name('departure-vehicles.update');
        Route::delete('departures/{departure}/vehicles/{vehicle}', [\App\Http\Controllers\Admin\SeatingController::class, 'destroyVehicle'])->name('departure-vehicles.destroy');
        Route::get('seat-holds', [\App\Http\Controllers\Admin\SeatHoldController::class, 'index'])->name('seat-holds.index');
        Route::post('seat-holds', [\App\Http\Controllers\Admin\SeatHoldController::class, 'store'])->name('seat-holds.store');
        Route::post('seat-holds/{hold}/release', [\App\Http\Controllers\Admin\SeatHoldController::class, 'release'])->name('seat-holds.release');
        Route::post('seat-holds/{hold}/book', [\App\Http\Controllers\Admin\SeatHoldController::class, 'book'])->name('seat-holds.book');
        Route::post('seat-holds/{hold}/verify', [\App\Http\Controllers\Admin\SeatHoldController::class, 'verify'])->name('seat-holds.verify');
        Route::post('seat-holds/{hold}/extend', [\App\Http\Controllers\Admin\SeatHoldController::class, 'extend'])->name('seat-holds.extend');
        Route::get('seat-holds/{hold}/proof', [\App\Http\Controllers\Admin\SeatHoldController::class, 'proof'])->name('seat-holds.proof');
        Route::get('waitlist', [\App\Http\Controllers\Admin\WaitlistController::class, 'index'])->name('waitlist.index');
        Route::post('waitlist', [\App\Http\Controllers\Admin\WaitlistController::class, 'store'])->name('waitlist.store');
        Route::post('waitlist/{entry}/offer', [\App\Http\Controllers\Admin\WaitlistController::class, 'offer'])->name('waitlist.offer');
        Route::post('waitlist/{entry}/remove', [\App\Http\Controllers\Admin\WaitlistController::class, 'remove'])->name('waitlist.remove');
        Route::post('waitlist/{entry}/move', [\App\Http\Controllers\Admin\WaitlistController::class, 'move'])->name('waitlist.move');
        Route::get('alerts', [\App\Http\Controllers\Admin\AlertController::class, 'index'])->name('alerts.index');
        Route::get('alerts/dropdown', [\App\Http\Controllers\Admin\AlertController::class, 'dropdown'])->name('alerts.dropdown');
        Route::post('alerts/done', [\App\Http\Controllers\Admin\AlertController::class, 'completeAll'])->name('alerts.complete-all');
        Route::post('alerts/settings', [\App\Http\Controllers\Admin\AlertController::class, 'settings'])->name('alerts.settings');
        Route::post('alerts/{alert}/done', [\App\Http\Controllers\Admin\AlertController::class, 'complete'])->name('alerts.complete');
        // Marketing audiences and consent (CRM §19, §24)
        Route::get('segments', [\App\Http\Controllers\Admin\SegmentController::class, 'index'])->name('segments.index');
        Route::get('segments/create', [\App\Http\Controllers\Admin\SegmentController::class, 'create'])->name('segments.create');
        Route::post('segments', [\App\Http\Controllers\Admin\SegmentController::class, 'store'])->name('segments.store');
        Route::post('segments/preview', [\App\Http\Controllers\Admin\SegmentController::class, 'preview'])->name('segments.preview');
        Route::get('segments/{segment}/edit', [\App\Http\Controllers\Admin\SegmentController::class, 'edit'])->name('segments.edit');
        Route::put('segments/{segment}', [\App\Http\Controllers\Admin\SegmentController::class, 'update'])->name('segments.update');
        Route::post('bookings/{booking}/trip-link', function (\App\Models\Booking $booking) {
            abort_unless(auth()->user()->can('edit-bookings'), 403);
            \App\Support\GuestTrip::renew($booking);

            return back()->with('message', 'New trip page link made — the old one no longer works.');
        })->name('bookings.trip-link');
        Route::post('customers/{customer}/consent', [\App\Http\Controllers\Admin\MarketingConsentController::class, 'update'])->name('customers.consent');
        Route::get('system-health', [\App\Http\Controllers\Admin\SystemHealthController::class, 'index'])->name('system-health.index');
        Route::get('spam-protection', [\App\Http\Controllers\Admin\AbuseController::class, 'index'])->name('abuse.index');
        Route::post('spam-protection/block', [\App\Http\Controllers\Admin\AbuseController::class, 'block'])->name('abuse.block');
        Route::post('system-health/errors/{error}/resolve', [\App\Http\Controllers\Admin\SystemHealthController::class, 'resolve'])->whereNumber('error')->name('system-health.resolve');
        Route::get('privacy-requests', [\App\Http\Controllers\Admin\PrivacyRequestController::class, 'index'])->name('privacy-requests.index');
        Route::post('privacy-requests', [\App\Http\Controllers\Admin\PrivacyRequestController::class, 'store'])->name('privacy-requests.store');
        Route::post('privacy-requests/{privacyRequest}/link', [\App\Http\Controllers\Admin\PrivacyRequestController::class, 'link'])->name('privacy-requests.link');
        Route::post('privacy-requests/{privacyRequest}/verify', [\App\Http\Controllers\Admin\PrivacyRequestController::class, 'verify'])->name('privacy-requests.verify');
        Route::get('privacy-requests/{privacyRequest}/export', [\App\Http\Controllers\Admin\PrivacyRequestController::class, 'export'])->name('privacy-requests.export');
        Route::post('privacy-requests/{privacyRequest}/erase', [\App\Http\Controllers\Admin\PrivacyRequestController::class, 'erase'])->name('privacy-requests.erase');
        Route::post('privacy-requests/{privacyRequest}/close', [\App\Http\Controllers\Admin\PrivacyRequestController::class, 'close'])->name('privacy-requests.close');
        Route::get('do-not-contact', [\App\Http\Controllers\Admin\MarketingConsentController::class, 'suppressions'])->name('suppressions.index');
        Route::post('do-not-contact', [\App\Http\Controllers\Admin\MarketingConsentController::class, 'suppress'])->name('suppressions.store');
        Route::delete('do-not-contact/{suppression}', [\App\Http\Controllers\Admin\MarketingConsentController::class, 'unsuppress'])->name('suppressions.destroy');
        Route::get('landing-pages', [\App\Http\Controllers\Admin\LandingPageController::class, 'index'])->name('landing-pages.index');
        Route::post('landing-pages', [\App\Http\Controllers\Admin\LandingPageController::class, 'store'])->name('landing-pages.store');
        Route::get('landing-pages/{page}/edit', [\App\Http\Controllers\Admin\LandingPageController::class, 'edit'])->name('landing-pages.edit');
        Route::put('landing-pages/{page}', [\App\Http\Controllers\Admin\LandingPageController::class, 'update'])->name('landing-pages.update');
        Route::post('landing-pages/{page}/status', [\App\Http\Controllers\Admin\LandingPageController::class, 'status'])->name('landing-pages.status');
        Route::post('landing-pages/{page}/copy', [\App\Http\Controllers\Admin\LandingPageController::class, 'copy'])->name('landing-pages.copy');
        Route::get('landing-pages/{page}/preview', [\App\Http\Controllers\Admin\LandingPageController::class, 'preview'])->name('landing-pages.preview');
        Route::get('campaigns', [\App\Http\Controllers\Admin\CampaignController::class, 'index'])->name('campaigns.index');
        Route::get('campaigns/create', [\App\Http\Controllers\Admin\CampaignController::class, 'create'])->name('campaigns.create');
        Route::post('campaigns', [\App\Http\Controllers\Admin\CampaignController::class, 'store'])->name('campaigns.store');
        Route::post('campaigns/preview', [\App\Http\Controllers\Admin\CampaignController::class, 'preview'])->name('campaigns.preview');
        Route::get('campaigns/{campaign}', [\App\Http\Controllers\Admin\CampaignController::class, 'show'])->name('campaigns.show');
        Route::put('campaigns/{campaign}', [\App\Http\Controllers\Admin\CampaignController::class, 'update'])->name('campaigns.update');
        Route::post('campaigns/{campaign}/test', [\App\Http\Controllers\Admin\CampaignController::class, 'test'])->middleware('throttle:10,1')->name('campaigns.test');
        Route::post('campaigns/{campaign}/send', [\App\Http\Controllers\Admin\CampaignController::class, 'send'])->name('campaigns.send');
        Route::post('campaigns/{campaign}/cancel', [\App\Http\Controllers\Admin\CampaignController::class, 'cancel'])->name('campaigns.cancel');
        // Accounting (CRM §21)
        Route::get('expenses', [\App\Http\Controllers\Admin\ExpenseController::class, 'index'])->name('expenses.index');
        Route::get('expenses/create', [\App\Http\Controllers\Admin\ExpenseController::class, 'create'])->name('expenses.create');
        Route::post('expenses', [\App\Http\Controllers\Admin\ExpenseController::class, 'store'])->name('expenses.store');
        Route::post('expenses/approve', [\App\Http\Controllers\Admin\ExpenseController::class, 'approve'])->name('expenses.approve');
        Route::post('expense-categories', [\App\Http\Controllers\Admin\ExpenseController::class, 'storeCategory'])->name('expense-categories.store');
        Route::put('expense-categories/{category}', [\App\Http\Controllers\Admin\ExpenseController::class, 'updateCategory'])->name('expense-categories.update');
        Route::get('expenses/{expense}/edit', [\App\Http\Controllers\Admin\ExpenseController::class, 'edit'])->name('expenses.edit');
        Route::put('expenses/{expense}', [\App\Http\Controllers\Admin\ExpenseController::class, 'update'])->name('expenses.update');
        Route::post('expenses/{expense}/reject', [\App\Http\Controllers\Admin\ExpenseController::class, 'reject'])->name('expenses.reject');
        Route::post('expenses/{expense}/void', [\App\Http\Controllers\Admin\ExpenseController::class, 'void'])->name('expenses.void');
        Route::get('expenses/{expense}/receipt', [\App\Http\Controllers\Admin\ExpenseController::class, 'receipt'])->name('expenses.receipt');
        Route::get('finance', [\App\Http\Controllers\Admin\FinanceController::class, 'index'])->name('finance.index');
        Route::get('charts', [\App\Http\Controllers\Admin\ChartController::class, 'index'])->name('charts.index');
        Route::get('departures/{departure}/finance', [\App\Http\Controllers\Admin\DepartureFinanceController::class, 'show'])->name('departures.finance');
        // Destination guide library
        Route::get('guides', [\App\Http\Controllers\Admin\GuideController::class, 'index'])->name('guides.index');
        Route::get('guides/create', [\App\Http\Controllers\Admin\GuideController::class, 'create'])->name('guides.create');
        Route::post('guides', [\App\Http\Controllers\Admin\GuideController::class, 'store'])->name('guides.store');
        Route::get('guides/{guide}/edit', [\App\Http\Controllers\Admin\GuideController::class, 'edit'])->name('guides.edit');
        Route::put('guides/{guide}', [\App\Http\Controllers\Admin\GuideController::class, 'update'])->name('guides.update');
        Route::delete('guides/{guide}', [\App\Http\Controllers\Admin\GuideController::class, 'destroy'])->name('guides.destroy');
        Route::delete('guides/{guide}/files/{file}', [\App\Http\Controllers\Admin\GuideController::class, 'deleteFile'])->name('guides.files.destroy');
        // Tour-day plan, time changes and trip alerts (CRM §13)
        Route::get('departures/{departure}/plan', [\App\Http\Controllers\Admin\TripPlanController::class, 'show'])->name('trip-plan.show');
        Route::post('departures/{departure}/plan/prepare', [\App\Http\Controllers\Admin\TripPlanController::class, 'prepare'])->name('trip-plan.prepare');
        Route::post('departures/{departure}/plan/stops', [\App\Http\Controllers\Admin\TripPlanController::class, 'saveStop'])->name('trip-plan.stops.store');
        Route::put('departures/{departure}/plan/stops/{stop}', [\App\Http\Controllers\Admin\TripPlanController::class, 'saveStop'])->name('trip-plan.stops.update');
        Route::post('departures/{departure}/plan/stops/{stop}/time', [\App\Http\Controllers\Admin\TripPlanController::class, 'changeTime'])->middleware('throttle:60,1')->name('trip-plan.stops.time');
        Route::post('departures/{departure}/plan/stops/{stop}/cancel', [\App\Http\Controllers\Admin\TripPlanController::class, 'cancelStop'])->name('trip-plan.stops.cancel');
        Route::post('departures/{departure}/plan/alerts', [\App\Http\Controllers\Admin\TripPlanController::class, 'alerts'])->name('trip-plan.alerts');
        Route::post('trip-plan/settings', [\App\Http\Controllers\Admin\TripPlanController::class, 'settings'])->name('trip-plan.settings');
        // Referral partners and commissions (CRM §17)
        Route::get('partners', [\App\Http\Controllers\Admin\PartnerController::class, 'index'])->name('partners.index');
        Route::post('partners', [\App\Http\Controllers\Admin\PartnerController::class, 'store'])->name('partners.store');
        Route::get('partners/commissions', [\App\Http\Controllers\Admin\PartnerController::class, 'commissions'])->name('partners.commissions');
        Route::post('partners/commissions/approve', [\App\Http\Controllers\Admin\PartnerController::class, 'approve'])->name('partners.approve');
        Route::post('partners/rules', [\App\Http\Controllers\Admin\PartnerController::class, 'storeRule'])->name('partners.rules.store');
        Route::post('partners/rules/{rule}/toggle', [\App\Http\Controllers\Admin\PartnerController::class, 'toggleRule'])->name('partners.rules.toggle');
        Route::post('partners/rules/{rule}/copy', [\App\Http\Controllers\Admin\PartnerController::class, 'copyRule'])->name('partners.rules.copy');
        Route::delete('partners/rules/{rule}', [\App\Http\Controllers\Admin\PartnerController::class, 'destroyRule'])->name('partners.rules.destroy');
        Route::post('partners/{partner}/promo-codes', [\App\Http\Controllers\Admin\PartnerController::class, 'storePromo'])->name('partners.promo.store');
        Route::post('partners/{partner}/promo-codes/{promo}/toggle', [\App\Http\Controllers\Admin\PartnerController::class, 'togglePromo'])->name('partners.promo.toggle');
        Route::get('partners/payouts/{payout}/evidence', [\App\Http\Controllers\Admin\PartnerController::class, 'evidence'])->name('partners.payouts.evidence');
        Route::get('partners/{partner}', [\App\Http\Controllers\Admin\PartnerController::class, 'show'])->name('partners.show');
        Route::put('partners/{partner}', [\App\Http\Controllers\Admin\PartnerController::class, 'update'])->name('partners.update');
        Route::post('partners/{partner}/pay', [\App\Http\Controllers\Admin\PartnerController::class, 'pay'])->name('partners.pay');
        Route::post('partners/{partner}/portal-user', [\App\Http\Controllers\Admin\PartnerController::class, 'portalUser'])->name('partners.portal-user');
        Route::post('bookings/{booking}/partner', [\App\Http\Controllers\Admin\PartnerController::class, 'assign'])->name('bookings.partner');
        Route::get('partner', [\App\Http\Controllers\Admin\PartnerPortalController::class, 'index'])->name('partner-portal.index');
        Route::post('partner/links', [\App\Http\Controllers\Admin\PartnerPortalController::class, 'link'])->middleware('throttle:20,1')->name('partner-portal.link');
        // Private registration links (CRM §18)
        Route::get('registration-links', [\App\Http\Controllers\Admin\RegistrationLinkController::class, 'index'])->name('registration-links.index');
        Route::post('registration-links', [\App\Http\Controllers\Admin\RegistrationLinkController::class, 'store'])->middleware('throttle:30,1')->name('registration-links.store');
        Route::post('registration-links/settings', [\App\Http\Controllers\Admin\RegistrationLinkController::class, 'settings'])->name('registration-links.settings');
        Route::post('registration-links/{link}/revoke', [\App\Http\Controllers\Admin\RegistrationLinkController::class, 'revoke'])->name('registration-links.revoke');
        Route::post('registration-links/{link}/regenerate', [\App\Http\Controllers\Admin\RegistrationLinkController::class, 'regenerate'])->name('registration-links.regenerate');
        // Message centre (CRM §14)
        Route::get('messages', [\App\Http\Controllers\Admin\MessageController::class, 'index'])->name('messages.index');
        Route::get('messages/compose', [\App\Http\Controllers\Admin\MessageController::class, 'compose'])->name('messages.compose');
        Route::post('messages/preview', [\App\Http\Controllers\Admin\MessageController::class, 'preview'])->name('messages.preview');
        Route::post('messages/send', [\App\Http\Controllers\Admin\MessageController::class, 'send'])->middleware('throttle:20,1')->name('messages.send');
        Route::post('messages/{message}/resend', [\App\Http\Controllers\Admin\MessageController::class, 'resend'])->name('messages.resend');
        Route::post('bookings/{booking}/messages-pause', [\App\Http\Controllers\Admin\MessageController::class, 'pause'])->name('bookings.messages-pause');
        Route::get('message-templates', [\App\Http\Controllers\Admin\MessageTemplateController::class, 'index'])->name('message-templates.index');
        Route::post('message-templates/preview', [\App\Http\Controllers\Admin\MessageTemplateController::class, 'preview'])->name('message-templates.preview');
        Route::get('message-templates/{template}/edit', [\App\Http\Controllers\Admin\MessageTemplateController::class, 'edit'])->name('message-templates.edit');
        Route::put('message-templates/{template}', [\App\Http\Controllers\Admin\MessageTemplateController::class, 'update'])->name('message-templates.update');
        Route::put('message-rules/{rule}', [\App\Http\Controllers\Admin\MessageTemplateController::class, 'updateRule'])->name('message-rules.update');
        Route::post('message-rules/{rule}/run', [\App\Http\Controllers\Admin\MessageTemplateController::class, 'runRule'])->name('message-rules.run');
        Route::get('my-trips', [\App\Http\Controllers\Admin\MyTripsController::class, 'index'])->name('my-trips.index');
        Route::get('my-trips/{departure}', [\App\Http\Controllers\Admin\MyTripsController::class, 'show'])->name('my-trips.show');
        Route::delete('tours/{tour}/departures/{departure}', [\App\Http\Controllers\Admin\TourDepartureController::class,'destroy'])->name('tour-departures.destroy');
        Route::post('tours/{tour}/itinerary-days', [TourStructureController::class,'storeDay'])->name('tour-itinerary-days.store');
        Route::put('tours/{tour}/itinerary-days/{day}', [TourStructureController::class,'updateDay'])->name('tour-itinerary-days.update');
        Route::delete('tours/{tour}/itinerary-days/{day}', [TourStructureController::class,'destroyDay'])->name('tour-itinerary-days.destroy');
        Route::post('itinerary-days/{day}/items', [TourStructureController::class,'storeItem'])->name('tour-itinerary-items.store');
        Route::put('itinerary-days/{day}/items/{item}', [TourStructureController::class,'updateItem'])->name('tour-itinerary-items.update');
        Route::delete('itinerary-days/{day}/items/{item}', [TourStructureController::class,'destroyItem'])->name('tour-itinerary-items.destroy');
        Route::post('tours/{tour}/content-items', [TourStructureController::class,'storeContent'])->name('tour-content-items.store');
        Route::put('tours/{tour}/content-items/{content}', [TourStructureController::class,'updateContent'])->name('tour-content-items.update');
        Route::delete('tours/{tour}/content-items/{content}', [TourStructureController::class,'destroyContent'])->name('tour-content-items.destroy');
        Route::prefix('tour-catalogue/{resource}')->group(function () {
            Route::get('/', [TourCatalogueController::class, 'index'])->name('tour-catalogue.index');
            Route::get('/create', [TourCatalogueController::class, 'create'])->name('tour-catalogue.create');
            Route::post('/', [TourCatalogueController::class, 'store'])->name('tour-catalogue.store');
            Route::get('/{item}/edit', [TourCatalogueController::class, 'edit'])->name('tour-catalogue.edit');
            Route::put('/{item}', [TourCatalogueController::class, 'update'])->name('tour-catalogue.update');
            Route::delete('/{item}', [TourCatalogueController::class, 'destroy'])->name('tour-catalogue.destroy');
        });

        Route::resource('contacts', ContactController::class)->only(['index', 'show', 'destroy']);
        Route::get('settings', [SettingController::class, 'index'])->name('settings.index');
        Route::put('settings', [SettingController::class, 'update'])->name('settings.update');
    });
});
