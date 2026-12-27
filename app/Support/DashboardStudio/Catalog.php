<?php

namespace App\Support\DashboardStudio;

/**
 * The widget catalog (guide §5 step 3): 96 widgets in 5 modules. Each entry:
 *   [label, what it shows, module, access domain, unit, display types, period kind, default width]
 * unit: count | money | percent | list (a breakdown with rows) | feed (latest items)
 * period kind: range = follows the date range; snapshot = the state right now (date range does not apply);
 *              upcoming = trips in a window ahead (next N days, set on the widget)
 * Metrics::compute() does the work for each key.
 */
class Catalog
{
    public const MODULES = [
        'sales' => 'Sales & Bookings',
        'finance' => 'Finance & Accounting',
        'ops' => 'Tours & Operations',
        'marketing' => 'Marketing & Customers',
        'web' => 'Website & Administration',
    ];

    public const DISPLAYS = [
        'number_card' => 'Number card', 'percentage_card' => 'Percentage card', 'progress_bar' => 'Progress bar',
        'table' => 'Table', 'list' => 'List', 'bar_chart' => 'Bar chart', 'line_chart' => 'Line chart',
        'pie_chart' => 'Pie chart', 'donut_chart' => 'Donut chart', 'calendar' => 'Calendar', 'chart' => 'Chart', 'collection_bar' => 'Collection bar',
    ];

    public const WIDTHS = [
        'w-xs' => ['Extra small', 2], 'w-sm' => ['Small', 3], 'w-md' => ['Medium', 4],
        'w-lg' => ['Large', 6], 'w-xl' => ['Extra large', 9], 'w-full' => ['Full width', 12],
    ];

    private const N = ['number_card', 'progress_bar'];
    private const P = ['percentage_card', 'progress_bar', 'number_card'];
    private const L = ['list', 'table', 'bar_chart', 'donut_chart', 'pie_chart'];
    private const T = ['table', 'list'];
    private const F = ['list', 'table'];
    // With a calendar (guide: Calendar display) for figures that fall on days: departures, payments due.
    private const NC = ['number_card', 'progress_bar', 'calendar'];
    private const TC = ['table', 'list', 'calendar'];

    public static function all(): array
    {
        static $all = null;

        return $all ??= self::build();
    }

    /** Custom charts (Statistics & Charts) are widgets too, outside the 96: their definition is in filters.chart. */
    public const CHART = ['key' => 'custom_chart', 'label' => 'Chart', 'about' => 'A chart built in Statistics & Charts', 'module' => 'charts', 'domain' => 'bookings', 'unit' => 'chart', 'displays' => ['chart', 'table'], 'kind' => 'range', 'width' => 'w-lg'];

    public static function get(string $key): ?array
    {
        return self::all()[$key] ?? ($key === 'custom_chart' ? self::CHART : null);
    }

    private static function build(): array
    {
        $rows = [
            // ── A. Sales & Bookings (19) ─────────────────────────────────────────────
            'sales_total_bookings' => ['Total bookings', 'Bookings made in the period, cancelled ones excluded', 'sales', 'bookings', 'count', self::N, 'range', 'w-sm'],
            'sales_new_bookings' => ['New bookings', 'Every booking and request created in the period', 'sales', 'bookings', 'count', self::N, 'range', 'w-sm'],
            'sales_confirmed_bookings' => ['Confirmed bookings', 'Bookings made in the period that are confirmed or completed', 'sales', 'bookings', 'count', self::N, 'range', 'w-sm'],
            'sales_pending_bookings' => ['Pending bookings', 'Bookings and requests waiting for review right now (new, contacted, payment pending)', 'sales', 'bookings', 'count', self::N, 'snapshot', 'w-sm'],
            'sales_cancelled_bookings' => ['Cancelled bookings', 'Bookings made in the period that were cancelled', 'sales', 'bookings', 'count', self::N, 'range', 'w-sm'],
            'sales_total_passengers' => ['Passengers', 'Passengers on bookings made in the period (not cancelled)', 'sales', 'bookings', 'count', self::N, 'range', 'w-sm'],
            'sales_new_customers' => ['New customers', 'Customers whose first booking was made in the period', 'sales', 'customers', 'count', self::N, 'range', 'w-sm'],
            'sales_returning_customers' => ['Returning customers', 'Customers who booked in the period and had booked before', 'sales', 'customers', 'count', self::N, 'range', 'w-sm'],
            'sales_new_leads' => ['New leads', 'Leads received in the period', 'sales', 'marketing', 'count', self::N, 'range', 'w-sm'],
            'sales_unanswered_leads' => ['Unanswered leads', 'Open leads nobody has contacted yet', 'sales', 'marketing', 'count', self::N, 'snapshot', 'w-sm'],
            'sales_conversion_rate' => ['Conversion rate', 'Leads received in the period that became a booking', 'sales', 'marketing', 'percent', self::P, 'range', 'w-sm'],
            'sales_waitlist_count' => ['On the waitlist', 'People waiting for a seat right now (waiting or offered)', 'sales', 'bookings', 'count', self::N, 'snapshot', 'w-sm'],
            'sales_active_holds' => ['Active seat holds', 'Seats held for someone right now', 'sales', 'bookings', 'count', self::N, 'snapshot', 'w-sm'],
            'sales_expiring_holds' => ['Holds expiring soon', 'Seat holds that expire within the next 60 minutes', 'sales', 'bookings', 'count', self::N, 'snapshot', 'w-sm'],
            'sales_reg_link_bookings' => ['Registration link bookings', 'Bookings made in the period through a registration link', 'sales', 'bookings', 'count', self::N, 'range', 'w-sm'],
            'sales_partner_bookings' => ['Partner bookings', 'Bookings made in the period credited to a partner', 'sales', 'bookings', 'count', self::N, 'range', 'w-sm'],
            'sales_visa_enquiries' => ['Open visa enquiries', 'Visa enquiries not closed yet', 'sales', 'customers', 'count', self::N, 'snapshot', 'w-sm'],
            'sales_contact_requests' => ['Unread contact requests', 'Contact form messages nobody has read', 'sales', 'customers', 'count', self::N, 'snapshot', 'w-sm'],
            'sales_unread_messages' => ['Unread customer messages', 'Inbound customer messages not yet read', 'sales', 'customers', 'count', self::N, 'snapshot', 'w-sm'],

            // ── B. Finance & Accounting (22) ────────────────────────────────────────
            'fin_total_sales_value' => ['Total sales value', 'Booking totals after discounts (gross sales committed), cancelled excluded — not cash', 'finance', 'revenue', 'money', self::N, 'range', 'w-sm'],
            'fin_payments_received' => ['Payments received', 'Confirmed payments received in the period (refunds shown separately)', 'finance', 'payments', 'money', self::N, 'range', 'w-sm'],
            'fin_outstanding_balances' => ['Outstanding balances', 'Unpaid balance on active bookings right now', 'finance', 'payments', 'money', ['number_card', 'progress_bar', 'collection_bar'], 'snapshot', 'w-sm'],
            'fin_overdue_payments' => ['Overdue payments', 'Balances past their due date (final balance or a missed instalment)', 'finance', 'payments', 'money', self::N, 'snapshot', 'w-sm'],
            'fin_expected_payments' => ['Expected payments', 'Money due in the next N days by each booking\'s own schedule (instalments or balance date)', 'finance', 'payments', 'money', self::NC, 'snapshot', 'w-sm'],
            'fin_deposits_received' => ['Deposits received', 'Deposits covered on bookings made in the period', 'finance', 'payments', 'money', self::N, 'range', 'w-sm'],
            'fin_pending_deposits' => ['Pending deposits', 'Deposits still not paid on active bookings', 'finance', 'payments', 'money', self::N, 'snapshot', 'w-sm'],
            'fin_upcoming_instalments' => ['Upcoming instalments', 'Instalments due in the next 7 days', 'finance', 'payments', 'money', self::NC, 'snapshot', 'w-sm'],
            'fin_overdue_instalments' => ['Overdue instalments', 'Instalments past their date that the payments so far do not cover', 'finance', 'payments', 'money', self::N, 'snapshot', 'w-sm'],
            'fin_refunds_issued' => ['Refunds issued', 'Refunds paid out in the period', 'finance', 'payments', 'money', self::N, 'range', 'w-sm'],
            'fin_pending_refunds' => ['Pending refunds', 'Refunds recorded but not yet confirmed', 'finance', 'payments', 'money', self::N, 'snapshot', 'w-sm'],
            'fin_total_expenses' => ['Total expenses', 'Approved expenses paid in the period (trip and overhead)', 'finance', 'expenses', 'money', self::N, 'range', 'w-sm'],
            'fin_gross_profit' => ['Gross profit', 'All trips leaving in the period, including ones still to run: sales value less trip expenses and partner commissions', 'finance', 'profit', 'money', self::N, 'range', 'w-sm'],
            'fin_net_profit' => ['Net profit', 'Only trips that have already run in the period (owner decision, Dec 2026): their realized profit less overhead paid in the period. Upcoming trips count once they have run', 'finance', 'profit', 'money', self::N, 'range', 'w-sm'],
            'fin_profit_margin' => ['Profit margin', 'Gross profit as a share of sales value (trips leaving in the period)', 'finance', 'profit', 'percent', self::P, 'range', 'w-sm'],
            'fin_partner_commissions' => ['Partner commissions', 'Commissions earned by partners in the period (reversed excluded)', 'finance', 'expenses', 'money', self::N, 'range', 'w-sm'],
            'fin_rev_per_pax' => ['Revenue per passenger', 'Sales value ÷ passengers, trips leaving in the period', 'finance', 'revenue', 'money', self::N, 'range', 'w-sm'],
            'fin_profit_per_trip' => ['Profit per trip', 'Average gross profit per departure leaving in the period; as a table, each trip\'s sales, costs, profit and margin', 'finance', 'profit', 'money', ['number_card', 'progress_bar', 'table'], 'range', 'w-sm'],
            'fin_method_breakdown' => ['Payment methods', 'Payments received in the period by method', 'finance', 'payments', 'list', self::L, 'range', 'w-md'],
            'fin_cash_received' => ['Cash received', 'Cash payments received in the period', 'finance', 'payments', 'money', self::N, 'range', 'w-sm'],
            'fin_etransfer_received' => ['E-Transfer received', 'Interac e-Transfer payments received in the period', 'finance', 'payments', 'money', self::N, 'range', 'w-sm'],
            'fin_card_received' => ['Card payments', 'Credit / debit card payments received in the period', 'finance', 'payments', 'money', self::N, 'range', 'w-sm'],

            // ── C. Tours & Operations (23) ─────────────────────────────────────────
            'ops_upcoming_trips' => ['Upcoming departures', 'Departures in the next N days with booked, held and free seats', 'ops', 'bookings', 'list', self::TC, 'upcoming', 'w-full'],
            'ops_today_departures' => ['Departing today', 'Trips leaving today', 'ops', 'bookings', 'count', self::N, 'snapshot', 'w-sm'],
            'ops_tomorrow_departures' => ['Departing tomorrow', 'Trips leaving tomorrow', 'ops', 'bookings', 'count', self::N, 'snapshot', 'w-sm'],
            'ops_trips_in_progress' => ['Trips in progress', 'Trips that have left and not returned yet', 'ops', 'bookings', 'count', self::N, 'snapshot', 'w-sm'],
            'ops_completed_trips' => ['Completed trips', 'Trips in the period that have already run', 'ops', 'bookings', 'count', self::N, 'range', 'w-sm'],
            'ops_cancelled_trips' => ['Cancelled trips', 'Departures in the period that were cancelled', 'ops', 'bookings', 'count', self::N, 'range', 'w-sm'],
            'ops_fully_booked' => ['Fully booked trips', 'Upcoming departures with no seats left', 'ops', 'bookings', 'count', self::N, 'upcoming', 'w-sm'],
            'ops_available_seats_trips' => ['Trips with seats', 'Upcoming departures that still have seats', 'ops', 'bookings', 'count', self::N, 'upcoming', 'w-sm'],
            'ops_low_occupancy' => ['Low occupancy', 'Upcoming departures below the occupancy threshold', 'ops', 'bookings', 'count', self::N, 'upcoming', 'w-sm'],
            'ops_below_min_pax' => ['Below minimum passengers', 'Upcoming departures with fewer passengers than the minimum', 'ops', 'bookings', 'count', self::N, 'upcoming', 'w-sm'],
            'ops_total_available_seats' => ['Seats available', 'Unsold seats across upcoming departures', 'ops', 'bookings', 'count', self::N, 'upcoming', 'w-sm'],
            'ops_total_reserved_seats' => ['Seats reserved', 'Booked and held seats across upcoming departures', 'ops', 'bookings', 'count', self::N, 'upcoming', 'w-sm'],
            'ops_avg_occupancy_rate' => ['Occupancy', 'Seats taken ÷ capacity across upcoming departures', 'ops', 'bookings', 'percent', self::P, 'upcoming', 'w-sm'],
            'ops_unassigned_vehicles' => ['No bus assigned', 'Upcoming departures without a vehicle', 'ops', 'seating', 'count', self::N, 'upcoming', 'w-sm'],
            'ops_unassigned_drivers' => ['No driver assigned', 'Upcoming departures without a driver', 'ops', 'passenger_lists', 'count', self::N, 'upcoming', 'w-sm'],
            'ops_unassigned_leaders' => ['No tour leader', 'Upcoming departures without a tour leader', 'ops', 'passenger_lists', 'count', self::N, 'upcoming', 'w-sm'],
            'ops_missing_passenger_info' => ['Missing passenger details', 'Bookings on upcoming trips without an emergency contact or a passenger phone', 'ops', 'passenger_lists', 'count', self::N, 'upcoming', 'w-sm'],
            'ops_unassigned_seats' => ['Seats not assigned', 'Passengers on upcoming trips with a bus but no seat yet', 'ops', 'seating', 'count', self::N, 'upcoming', 'w-sm'],
            'ops_hotel_rooms_required' => ['Hotel rooms needed', 'Rooms needed for upcoming multi-day trips', 'ops', 'passenger_lists', 'count', self::N, 'upcoming', 'w-sm'],
            'ops_cruise_cabins_required' => ['Cruise cabins needed', 'Cabins needed for upcoming cruises', 'ops', 'passenger_lists', 'count', self::N, 'upcoming', 'w-sm'],
            'ops_pickup_summary' => ['Pickup points', 'Passengers on upcoming trips by pickup point', 'ops', 'passenger_lists', 'list', self::L, 'upcoming', 'w-md'],
            'ops_pax_checkin_status' => ['Boarding today', 'Passengers checked in on today\'s trips', 'ops', 'passenger_lists', 'percent', self::P, 'snapshot', 'w-sm'],
            'ops_pending_documents' => ['Pending travel documents', 'Passengers with travel documents still outstanding', 'ops', 'passenger_lists', 'count', self::N, 'upcoming', 'w-sm'],

            // ── D. Marketing & Customers (19) ──────────────────────────────────────
            'mkt_leads_by_source' => ['Leads by source', 'Where the period\'s leads came from', 'marketing', 'marketing', 'list', self::L, 'range', 'w-md'],
            'mkt_facebook_leads' => ['Facebook leads', 'Leads from Facebook / Meta in the period', 'marketing', 'marketing', 'count', self::N, 'range', 'w-sm'],
            'mkt_instagram_leads' => ['Instagram leads', 'Leads from Instagram in the period', 'marketing', 'marketing', 'count', self::N, 'range', 'w-sm'],
            'mkt_website_leads' => ['Website leads', 'Leads from website forms in the period', 'marketing', 'marketing', 'count', self::N, 'range', 'w-sm'],
            'mkt_partner_referrals' => ['Partner referrals', 'Leads in the period that came through a partner or referral', 'marketing', 'marketing', 'count', self::N, 'range', 'w-sm'],
            'mkt_campaign_performance' => ['Campaign performance', 'Campaigns sent in the period: sent, delivered and failed', 'marketing', 'marketing', 'list', self::F, 'range', 'w-lg'],
            'mkt_advertising_spend' => ['Advertising spend', 'Approved "Marketing / ads" expenses paid in the period', 'marketing', 'expenses', 'money', self::N, 'range', 'w-sm'],
            'mkt_cost_per_lead' => ['Cost per lead', 'Advertising spend ÷ leads in the period', 'marketing', 'expenses', 'money', self::N, 'range', 'w-sm'],
            'mkt_cost_per_booking' => ['Cost per booking', 'Advertising spend ÷ bookings in the period', 'marketing', 'expenses', 'money', self::N, 'range', 'w-sm'],
            'mkt_roas' => ['Return on ad spend', 'Sales value of bookings from paid / social leads ÷ advertising spend', 'marketing', 'profit', 'percent', self::P, 'range', 'w-sm'],
            'mkt_bestselling_tours' => ['Best-selling tours', 'Tours ranked by sales in the period', 'marketing', 'bookings', 'list', self::L, 'range', 'w-md'],
            'mkt_popular_destinations' => ['Popular destinations', 'Destinations ranked by passengers booked in the period', 'marketing', 'bookings', 'list', self::L, 'range', 'w-md'],
            'mkt_customer_growth' => ['Customer growth', 'New customer records in the period', 'marketing', 'customers', 'count', self::N, 'range', 'w-sm'],
            'mkt_repeat_pax_percentage' => ['Repeat customers', 'Share of the period\'s bookings made by returning customers', 'marketing', 'customers', 'percent', self::P, 'range', 'w-sm'],
            'mkt_landing_page_stats' => ['Landing pages', 'Enquiries from each landing page in the period', 'marketing', 'marketing', 'list', self::L, 'range', 'w-md'],
            'mkt_reg_link_stats' => ['Registration links', 'Links opened and links that became a booking (created in the period)', 'marketing', 'bookings', 'percent', self::P, 'range', 'w-sm'],
            'mkt_customer_segments' => ['Customer segments', 'Saved marketing segments', 'marketing', 'marketing', 'list', self::F, 'snapshot', 'w-md'],
            'mkt_dnc_requests' => ['Do not contact', 'Addresses and numbers added to Do not contact in the period', 'marketing', 'marketing', 'count', self::N, 'range', 'w-sm'],
            'mkt_privacy_requests' => ['Privacy requests', 'Privacy (access / erasure) requests still open', 'marketing', 'customers', 'count', self::N, 'snapshot', 'w-sm'],

            // ── E. Website & Administration (13) ──────────────────────────────────
            'web_published_tours' => ['Published tours', 'Tours live on the website', 'web', 'website', 'count', self::N, 'snapshot', 'w-sm'],
            'web_draft_tours' => ['Draft tours', 'Tours in draft', 'web', 'website', 'count', self::N, 'snapshot', 'w-sm'],
            'web_expired_tours' => ['Tours without dates', 'Published tours with no upcoming departure', 'web', 'website', 'count', self::N, 'snapshot', 'w-sm'],
            'web_scheduled_pubs' => ['Scheduled publishing', 'Tours set to publish automatically later', 'web', 'website', 'count', self::N, 'snapshot', 'w-sm'],
            'web_enquiries' => ['Website enquiries', 'Contact messages and website leads in the period', 'web', 'marketing', 'count', self::N, 'range', 'w-sm'],
            'web_visitors_count' => ['Website visitors', 'Unique website visitors', 'web', 'website', 'count', self::N, 'range', 'w-sm'],
            'web_seo_issues' => ['SEO issues', 'Published tours missing an SEO title, description or main image', 'web', 'website', 'count', self::N, 'snapshot', 'w-sm'],
            'web_missing_tour_info' => ['Incomplete tours', 'Published tours with no itinerary or no main image', 'web', 'website', 'count', self::N, 'snapshot', 'w-sm'],
            'web_failed_emails' => ['Failed emails', 'Emails that could not be delivered in the period', 'web', 'website', 'count', self::N, 'range', 'w-sm'],
            'web_pending_emails' => ['Emails in queue', 'Emails waiting to be sent', 'web', 'website', 'count', self::N, 'snapshot', 'w-sm'],
            'web_recently_updated' => ['Recently updated tours', 'Tours edited in the last 48 hours', 'web', 'website', 'list', self::F, 'snapshot', 'w-md'],
            'web_staff_activity' => ['Recent activity', 'The latest actions by staff', 'web', 'website', 'feed', self::F, 'snapshot', 'w-lg'],
            'web_pending_admin_tasks' => ['Open staff alerts', 'Staff alerts still to deal with', 'web', 'website', 'count', self::N, 'snapshot', 'w-sm'],
        ];

        $out = [];
        foreach ($rows as $key => [$label, $about, $module, $domain, $unit, $displays, $kind, $width]) {
            // Guide: "Line chart" for any single figure counted over a period (its own trend; see Metrics::trend).
            if ($kind === 'range' && in_array($unit, ['count', 'money', 'percent'], true)) {
                $displays = array_merge($displays, ['line_chart']);
            }
            $out[$key] = compact('key', 'label', 'about', 'module', 'domain', 'unit', 'displays', 'kind', 'width');
        }

        return $out;
    }

    /** The catalog as the settings panel needs it (no closures), limited to what this person may see. */
    public static function forUser(\App\Models\User $user): array
    {
        return array_values(array_map(fn ($w) => $w + ['moduleLabel' => self::MODULES[$w['module']]], array_filter(self::all(), fn ($w) => Access::can($user, $w['domain']))));
    }
}
