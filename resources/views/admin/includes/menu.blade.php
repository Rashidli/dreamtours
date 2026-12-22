{{-- Admin side menu, grouped by job: daily work first, then tours, the website and settings.
     Long lists (website content, catalogue setup, access) fold into sub-menus. Items of modules that
     are not deployed everywhere yet (vehicles, waitlist) only show when their route exists. --}}
<ul class="metismenu list-unstyled" id="side-menu">
    @if(auth()->user()->can('view-partner-portal') && !auth()->user()->can('list-bookings'))
      <li><a href="{{ route('partner-portal.index') }}"><i class="ri-hand-heart-line"></i><span>My partner page</span></a></li>
    @else
    @php($dashAlerts = auth()->check() ? rescue(fn () => \App\Support\DashboardStudio\AlertEngine::badgeCount(auth()->user()), 0, false) : 0)
    <li><a href="{{route('home')}}"><i class="ri-home-5-line"></i>@if($dashAlerts)<span class="badge rounded-pill bg-danger float-end" title="Dashboard alerts that need attention">{{ $dashAlerts }}</span>@endif<span>Dashboard</span></a></li>
    @endif
    @php($upcomingTrips = auth()->user()->tripAssignments()->whereHas('departure', fn ($q) => $q->where('departs_at', '>=', \App\Support\TripTime::today().' 00:00:00'))->distinct()->count('tour_departure_id'))
    @if($upcomingTrips || auth()->user()->can('list-assigned-departures'))
      <li><a href="{{route('my-trips.index')}}"><i class="ri-map-2-line"></i>@if($upcomingTrips)<span class="badge rounded-pill bg-primary float-end" title="Upcoming trips assigned to you">{{ $upcomingTrips }}</span>@endif<span>My trips</span></a></li>
    @endif

    @canany(['list-leads', 'list-bookings', 'list-customers', 'list-payments', 'list-messages', 'manage-registration-links', 'list-partners', 'list-visa-enquiries', 'list-contacts'])<li class="menu-title">Sales</li>@endcanany
    @can('list-leads')
      {{-- New leads and overdue reminders, so nothing waits unnoticed. --}}
      @php($leadsWaiting = \App\Models\Lead::whereHas('stage', fn ($q) => $q->where('key', 'new'))->count() + \App\Models\Lead::followUpDue()->count())
      <li><a href="{{route('leads.index')}}"><i class="ri-user-star-line"></i>@if($leadsWaiting)<span class="badge rounded-pill bg-danger float-end" title="New leads and follow-ups due">{{ $leadsWaiting }}</span>@endif<span>Leads</span></a></li>
    @endcan
    @can('list-bookings')<li><a href="{{route('bookings.index')}}"><i class="ri-calendar-check-line"></i><span>Bookings & enquiries</span></a></li>@endcan
    @if(Route::has('waitlist.index') && class_exists(\App\Models\WaitlistEntry::class))
      @can('list-bookings')
        @php($waiting = \App\Models\WaitlistEntry::where('status', 'waiting')->whereHas('departure', fn ($q) => $q->where('departs_at', '>=', \App\Support\TripTime::now()))->count())
        <li><a href="{{route('waitlist.index')}}"><i class="ri-list-ordered"></i>@if($waiting)<span class="badge rounded-pill bg-secondary float-end" title="People waiting for a seat">{{ $waiting }}</span>@endif<span>Waitlist</span></a></li>
      @endcan
    @endif
    @if(Route::has('seat-holds.index'))
      @can('list-bookings')
        @php($holdsActive = \App\Models\SeatHold::where('status', 'active')->count())
        <li><a href="{{route('seat-holds.index')}}"><i class="ri-timer-line"></i>@if($holdsActive)<span class="badge rounded-pill bg-warning float-end" title="Seats held with a deadline">{{ $holdsActive }}</span>@endif<span>Seat holds</span></a></li>
      @endcan
    @endif
    @can('list-customers')<li><a href="{{route('customers.index')}}"><i class="ri-contacts-book-line"></i><span>Customers</span></a></li>@endcan
    @can('list-payments')
      @php($paymentsWaiting = \App\Models\BookingPayment::where('status', 'pending')->count())
      <li><a href="{{route('payments.index')}}"><i class="ri-money-dollar-circle-line"></i>@if($paymentsWaiting)<span class="badge rounded-pill bg-warning float-end" title="Payments waiting for verification">{{ $paymentsWaiting }}</span>@endif<span>Payments & balances</span></a></li>
    @endcan
    @can('list-partners')
      @php($commissionsToApprove = \App\Models\PartnerCommission::where('status', 'eligible')->count())
      <li><a href="{{ route('partners.index') }}"><i class="ri-hand-heart-line"></i>@if($commissionsToApprove)<span class="badge rounded-pill bg-info float-end" title="Commissions waiting for approval">{{ $commissionsToApprove }}</span>@endif<span>Partners</span></a></li>
    @endcan
    @can('manage-registration-links')<li><a href="{{ route('registration-links.index') }}"><i class="ri-link-m"></i><span>Registration links</span></a></li>@endcan
    @can('list-messages')
      @php($messagesFailed = \App\Models\Message::where('status', 'failed')->where('created_at', '>=', now()->subDays(7))->count())
      <li><a href="javascript:void(0)" class="has-arrow"><i class="ri-mail-send-line"></i>@if($messagesFailed)<span class="badge rounded-pill bg-danger float-end me-3" title="Messages that failed in the last 7 days">{{ $messagesFailed }}</span>@endif<span>Messages</span></a><ul class="sub-menu">
        <li><a href="{{ route('messages.index') }}">Sent messages</a></li>
        <li><a href="{{ route('message-templates.index') }}">Templates & reminders</a></li>
      </ul></li>
    @endcan
    @can('list-visa-enquiries')<li><a href="{{route('visa-enquiries.index')}}"><i class="ri-question-answer-line"></i><span>Visa enquiries</span></a></li>@endcan
    @can('list-contacts')<li><a href="{{route('contacts.index')}}"><i class="ri-mail-line"></i><span>Contact requests</span></a></li>@endcan

    @canany(['list-campaigns', 'list-landing-pages', 'list-segments', 'manage-suppressions'])<li class="menu-title">Marketing</li>@endcanany
    @can('list-landing-pages')<li><a href="{{ route('landing-pages.index') }}"><i class="ri-pages-line"></i><span>Landing pages</span></a></li>@endcan
    @can('list-campaigns')<li><a href="{{ route('campaigns.index') }}"><i class="ri-mail-volume-line"></i><span>Campaigns</span></a></li>@endcan
    @can('list-segments')<li><a href="{{ route('segments.index') }}"><i class="ri-group-2-line"></i><span>Segments</span></a></li>@endcan
    @can('manage-suppressions')<li><a href="{{ route('suppressions.index') }}"><i class="ri-forbid-line"></i><span>Do not contact</span></a></li>@endcan
    @can('manage-privacy-requests')@php($privacyOpen = \App\Models\PrivacyRequest::whereIn('status', ['new', 'verified'])->count())<li><a href="{{ route('privacy-requests.index') }}"><i class="ri-shield-user-line"></i>@if($privacyOpen)<span class="badge rounded-pill bg-warning float-end" title="Open privacy requests">{{ $privacyOpen }}</span>@endif<span>Privacy requests</span></a></li>@endcan

    @canany(['list-expenses', 'view-finance-dashboard'])<li class="menu-title">Accounting</li>@endcanany
    @can('view-finance-dashboard')<li><a href="{{ route('finance.index') }}"><i class="ri-funds-line"></i><span>Finance</span></a></li>@endcan
    @canany(['list-bookings', 'list-leads', 'list-customers'])<li><a href="{{ route('charts.index') }}"><i class="ri-bar-chart-2-line"></i><span>Charts</span></a></li>@endcanany
    @can('list-expenses')
      @php($expensesWaiting = \App\Models\Expense::where('status', 'pending')->count())
      <li><a href="{{ route('expenses.index') }}"><i class="ri-bill-line"></i>@if($expensesWaiting)<span class="badge rounded-pill bg-warning float-end" title="Expenses waiting for approval">{{ $expensesWaiting }}</span>@endif<span>Expenses</span></a></li>
    @endcan

    @canany(['list-tours', 'list-guides', 'list-tour-categories', 'list-tour-filters', 'list-inclusions', 'list-destinations', 'list-transportations', 'list-pickup-points', 'list-visa-services'])<li class="menu-title">Tours</li>@endcanany
    @can('list-tours')<li><a href="{{route('tours.index')}}"><i class="ri-suitcase-line"></i><span>Tours & cruises</span></a></li>@endcan
    @if(Route::has('vehicle-layouts.index'))
      @can('list-vehicle-layouts')<li><a href="{{route('vehicle-layouts.index')}}"><i class="ri-bus-2-line"></i><span>Vehicles & seating</span></a></li>@endcan
    @endif
    @can('list-destinations')<li><a href="{{route('tour-catalogue.index','destinations')}}"><i class="ri-map-pin-line"></i><span>Destinations</span></a></li>@endcan
    @canany(['list-tour-categories', 'list-tour-filters', 'list-inclusions', 'list-transportations', 'list-pickup-points'])
    <li><a href="javascript:void(0)" class="has-arrow"><i class="ri-list-settings-line"></i><span>Tour setup</span></a><ul class="sub-menu">
        @can('list-tour-categories')<li><a href="{{route('tour-catalogue.index','categories')}}">Categories</a></li>@endcan
        @can('list-tour-filters')<li><a href="{{route('tour-filters.index')}}">Listing filters</a></li>@endcan
        @can('list-inclusions')<li><a href="{{route('inclusions.index')}}">Inclusions</a></li>@endcan
        @can('list-transportations')<li><a href="{{route('tour-catalogue.index','transportations')}}">Transportation</a></li>@endcan
        @can('list-pickup-points')<li><a href="{{route('tour-catalogue.index','pickup-points')}}">Pickup points</a></li>@endcan
    </ul></li>
    @endcanany
    @can('list-guides')<li><a href="{{ route('guides.index') }}"><i class="ri-book-open-line"></i><span>Guides</span></a></li>@endcan
    @can('list-visa-services')<li><a href="{{route('domain-content.index','visa-services')}}"><i class="ri-passport-line"></i><span>Visa support pricing</span></a></li>@endcan

    @canany(['list-pages', 'list-page-sections', 'list-navigation', 'list-legal-documents', 'list-company-content', 'list-abouts', 'list-reviews', 'list-faqs', 'list-gallery-albums', 'list-gallery-categories', 'list-contact_items', 'list-socials', 'list-words'])<li class="menu-title">Website</li>@endcanany
    @can('list-pages')<li><a href="{{route('cms-pages.index')}}"><i class="ri-pages-line"></i><span>Pages & SEO</span></a></li>@endcan
    @canany(['list-page-sections', 'list-company-content', 'list-abouts', 'list-reviews', 'list-faqs', 'list-contact_items', 'list-socials'])
    <li><a href="javascript:void(0)" class="has-arrow"><i class="ri-layout-masonry-line"></i><span>Content</span></a><ul class="sub-menu">
        @can('list-page-sections')<li><a href="{{route('page-sections.index')}}">Page sections</a></li>@endcan
        @can('list-company-content')<li><a href="{{route('company-content.index',['type'=>'hero_slide'])}}">Homepage carousel</a></li>@endcan
        @can('list-company-content')<li><a href="{{route('company-content.index',['type'=>'team'])}}">Team members</a></li>@endcan
        @can('list-company-content')<li><a href="{{route('company-content.index',['type'=>'private_place'])}}">Private tour places</a></li>@endcan
        @can('list-company-content')<li><a href="{{route('company-content.index')}}">Partners, stats & steps</a></li>@endcan
        @can('list-abouts')<li><a href="{{route('abouts.index')}}">About content</a></li>@endcan
        @can('list-reviews')<li><a href="{{route('reviews.index')}}">Reviews</a></li>@endcan
        @can('list-faqs')<li><a href="{{route('faqs.index')}}">FAQs</a></li>@endcan
        @can('list-contact_items')<li><a href="{{route('contact_items.index')}}">Contact information</a></li>@endcan
        @can('list-socials')<li><a href="{{route('socials.index')}}">Social links</a></li>@endcan
    </ul></li>
    @endcanany
    @canany(['list-gallery-albums', 'list-gallery-categories'])
    <li><a href="javascript:void(0)" class="has-arrow"><i class="ri-gallery-line"></i><span>Gallery</span></a><ul class="sub-menu">
        @can('list-gallery-albums')<li><a href="{{route('domain-content.index','gallery-albums')}}">Albums</a></li>@endcan
        @can('list-gallery-categories')<li><a href="{{route('domain-content.index','gallery-categories')}}">Categories</a></li>@endcan
    </ul></li>
    @endcanany
    @can('list-navigation')<li><a href="{{route('navigation-items.index')}}"><i class="ri-menu-line"></i><span>Navigation & footer</span></a></li>@endcan
    @can('list-legal-documents')<li><a href="{{route('legal-documents.index')}}"><i class="ri-file-shield-2-line"></i><span>Legal documents</span></a></li>@endcan

    @canany(['list-settings', 'manage-dashboards', 'list-words', 'list-bookings', 'list-users', 'list-roles', 'list-permissions', 'list-activity-log', 'view-system-health', 'restore-deleted'])<li class="menu-title">Settings</li>@endcanany
    @can('list-settings')<li><a href="{{route('settings.index')}}"><i class="ri-settings-3-line"></i><span>General settings</span></a></li>@endcan
    @can('manage-dashboards')<li><a href="{{ route('home', ['tab' => 'general']) }}"><i class="ri-dashboard-3-line"></i><span>Dashboard settings</span></a></li>@endcan
    @canany(['list-users','list-roles','list-permissions','list-activity-log','view-system-health','restore-deleted'])
    <li><a href="javascript:void(0)" class="has-arrow"><i class="ri-shield-user-line"></i><span>Team & access</span></a><ul class="sub-menu">
        @can('list-users')<li><a href="{{route('users.index')}}">Users</a></li>@endcan
        @can('list-roles')<li><a href="{{route('roles.index')}}">Roles</a></li>@endcan
        @can('list-permissions')<li><a href="{{route('permissions.index')}}">Permissions</a></li>@endcan
        @can('list-activity-log')<li><a href="{{route('activity-log.index')}}">Activity history</a></li>@endcan
        @can('view-system-health')<li><a href="{{ route('system-health.index') }}">System health</a></li>@endcan
        @can('view-system-health')<li><a href="{{ route('abuse.index') }}">Spam protection</a></li>@endcan
        @can('restore-deleted')<li><a href="{{ route('trash.index') }}">Recently deleted</a></li>@endcan
    </ul></li>
    @endcanany
    @can('list-bookings')<li><a href="{{route('email-previews.index')}}"><i class="ri-mail-open-line"></i><span>Email templates</span></a></li>@endcan
    @can('list-words')<li><a href="{{route('words.index')}}"><i class="ri-translate-2"></i><span>UI copy</span></a></li>@endcan
</ul>
