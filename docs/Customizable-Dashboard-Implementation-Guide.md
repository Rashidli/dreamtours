# DreamTour Customizable Dashboard — Developer Implementation Guide

**Date received:** 22 December 2026  
**Source:** sent by the owner (design / dashboard document). The original text is kept word for word below.  
**Companion document:** `docs/Customizable-Dashboard-Starter-Code.md`

## Developer notes (22 December 2026)

Status: **saved for reference only. Nothing from these two documents has been built yet** — the current admin dashboard is the fixed one (dashboard + Finance + Charts). Work starts only when the owner says so, on staging first, in parts.

Two companion documents:
1. `Customizable-Dashboard-Implementation-Guide.md` — what to build (the **main source**).
2. `Customizable-Dashboard-Starter-Code.md` — sample code (**reference only**).

### Stack
Both documents assume PostgreSQL, Node/Express, React/TypeScript, Zustand, Tailwind and Redis. DreamTour runs **Laravel 13, MySQL 8.4 and Blade**. The features are reproduced on our stack (MySQL JSON columns, Laravel controllers/policies, Blade + plain JS, the existing `admin-crm.css` and permissions). The sample code is not copied as is.

### Problems in the starter code
- SQL: `dashboard_general_settings` is broken at the line `|---|FALSE,` — the `compact_mode` column is lost.
- The alert evaluator (section 8) is garbled: broken lines, `awai t`, missing backticks around SQL, `Promise` without a type.
- The widget catalog has only 7 of the 96 widgets, and its keys differ from the guide (e.g. `sales_revenue_today` vs `sales_total_bookings`).
- The exchange rate is hard coded (`fxRate = 0.74`) — the guide requires zero hard-coded rules (stored, dated rates).
- Split-panel CSS: with the panel open, every card goes full width below 1280px; the guide asks for 2 per row on laptops.

### Conflicts between the two documents (guide wins unless the owner decides otherwise)
| Item | Guide | Starter code |
|---|---|---|
| `compare_statistics` | off / previous day / week / month / year | true / false |
| Currencies | CAD, USD, EUR, GBP | CAD, USD |
| `auto_refresh_minutes` default | off (NULL) | 5 |
| `show_zero_values` default | true | false |
| Widget positions | integer positions + layout JSON | JSON position per widget |
| Default visible roles | Owner, Manager | all 5 roles |

### Open questions for the owner
- Roles: the documents use Owner / Manager / Sales / Accountant / Tour Leader; DreamTour also has Super Admin, Content Manager, Regional Manager and Partner — how do they map?
- Categories: the 7 categories in the documents vs the trip types already set up in Tour settings.
- Currency conversion: where do the exchange rates come from (manual entry or a feed)?
- Marketing widgets that need integrations (ad spend, ROAS, Facebook/Instagram leads, web visitors) show "Integration not connected" until a provider is connected.
- Alert engine needs the scheduler cron (still not installed — needs the owner's OK).

---

## Original text (as received)

````text
DreamTour Customizable Dashboard — Developer Implementation Guide
Architecture, Data Models, API Specification & Step-by-Step Build Plan
1. Executive Overview & Product Goals
This document specifies the end-to-end technical architecture, relational schemas, REST API contracts, and phased developer build sequence for the DreamTour Customizable Dashboard and Settings Studio inside the DreamTour CRM.
Core Engineering Objectives
Zero-Developer Customization: Administrators and business owners must have complete operational autonomy to discover, mount, duplicate, resize, restyle, reorder, and remove dashboard KPI widgets, charts, alert strips, and quick-action triggers via an intuitive UI without requiring code deployments or backend schema migrations.
Multi-Instance Widgets: Any widget from the 96-metric catalog can be instantiated an arbitrary number of times across the same or multiple dashboards with independent filter scopes (for instance, rendering five concurrent "Total Sales Value" widgets tracking Today, This Month, This Year, International Tours, and One-Day Tours simultaneously).
Non-Destructive Operations: Removing or hiding widgets, charts, or layout sections modifies only the layout configuration records. Under no circumstance may UI deletion operations cascade to underlying CRM entities (bookings, payments, customers, tours, or audit logs).
Financial Precision & Schedule Calculation: The query execution layer must enforce strict accounting separation between Total Booking Value (gross sales volume committed), Actual Payments Received (cleared cash/card/e-transfer funds), and Outstanding Balances (uncollected amounts). Instalment deadlines and overdue alerts must calculate due dates dynamically from each booking's assigned payment schedule rather than generic booking timestamps.
Strict Server-Side Role-Based Access Control (RBAC): Permission constraints are enforced at the database query and API serialization boundaries. Financial figures, operational manifests, and margin calculations are stripped server-side; CSS-level hiding of unauthorized metrics is strictly prohibited.
Zero Hard-Coded Rules: Every evaluation threshold, day window, currency format, refresh interval, and notification trigger must be stored in relational configuration tables and modifiable at runtime by authorized managers.
2. Visual Design System & UI Shell
Brand & UI Design Tokens
The dashboard interface matches the visual specifications of the core DreamTour CRM platform. All numerical values, currencies, and tabular data points must apply font-variant-numeric: tabular-nums to guarantee aligned columns and eliminate visual jitter during real-time polling updates.

Token / Element
Light Mode Value
Dark Mode Value
Usage
Brand Primary
#F1267B
#F1267B
Primary CTA buttons, active tabs, highlights, primary chart series
Brand Primary Hover
#D91768
#D91768
Hover states on primary buttons, interactive card focus borders
App Canvas Background
#F5F6FA
#0F1115
Main dashboard viewport background behind grid containers
Card Surface
#FFFFFF
#181A20
Widget cards, modal panels, settings tab containers
Card Border
#E6E8F0
#262A34
1px structural borders dividing cards, tables, and popovers
Left CRM Sidebar
#14161B
#14161B
Persistent dark left navigation bar across all light/dark themes
Primary Text
#111318
#F3F4F6
Metric values, modal titles, table headers, primary labels
Muted Text
#646B7A
#9CA3AF
Subtitles, date ranges, comparison delta indicators, axis labels
Typography Base
Inter (400, 500, 600, 700)
Inter (400, 500, 600, 700)
Master sans-serif type ramp with tabular figures on numbers

Layout Architecture (4-Zone Split Workspace Shell)
Zone 1: Left Persistent Dark Sidebar (240px fixed width): Mirrors the existing DreamTour navigation hierarchy. Top section contains Dashboard and My Trips. Module sections include Sales (Leads with unread badge, Bookings & Enquiries, Waitlist, Seat Holds with count badge, Customers, Payments & Balances, Partners, Registration Links, Messages, Visa Enquiries, Contact Requests), Marketing (Landing Pages, Campaigns, Segments, Do Not Contact, Privacy Requests), Accounting (Finance, Charts, Expenses), Tours (Tours & Cruises, Vehicles & Seating, Destinations, Tour Setup, Guides, Visa Support Pricing), Website (Pages & SEO, Content, Gallery, Navigation & Footer, Legal Documents), and Settings (General Settings, Dashboard Settings, Team & Access, Email Templates, UI Copy). Collapses to an off-canvas drawer on viewports below 1024px.
Zone 2: Sticky Top Toolbar (56px fixed height): Anchored above the canvas with backdrop-filter: blur(8px). Contains the Dashboard Preset Switcher dropdown, Global Filter Bar (Date Range, Trip Category, Departure Hub, Base Currency), Quick Action Button Strip, Theme Toggle (Light/Dark/System), Hide Financial Amounts (Privacy Mode) toggle, Inline Layout Edit Mode toggle, and a direct link to the Dashboard Settings Studio.
Zone 3: Main Responsive Canvas (#view-dashboard): Dynamic rendering area structured into collapsible, titled sections. ALWAYS remains visible during customization. When the split panel is open (#workspace-split.settings-open), the live dashboard grid gracefully reflows (e.g., 2 cards per row on standard laptops, 4 per row on ultra-wide 2XL monitors) and dispatches a window resize event so Chart.js canvases resize cleanly without clipping. Hosts metric cards, attention alert banners, operational schedules, Chart.js canvases, and tabular activity streams.
Zone 4: Right Live Customizer Panel (#view-settings): Slides open beside the live canvas so changes reflect instantly in real time. On desktop (lg+), mounts as a sticky right-side panel (height: calc(100vh - 4rem)) with a Compact (440px–470px) / Wide (640px–680px) width toggle button in its header, independently scrollable tab content, a sticky header with a pulsing green "Live Preview" badge, and a sticky footer ("Reset Defaults", "Save Changes" which persists without closing, and "Done" which closes the panel). On mobile/tablet (< lg), slides over from the right with a semi-transparent backdrop (#settings-backdrop) so users maintain visual context.
3. Database Schema & Data Models
The data layer is implemented in PostgreSQL using UUID primary keys and JSONB fields for dynamic filter criteria and responsive grid coordinate maps.

-- 1. Dashboards Table
CREATE TABLE dashboards (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id UUID NOT NULL,
    name VARCHAR(120) NOT NULL,
    purpose VARCHAR(255),
    is_default BOOLEAN DEFAULT FALSE,
    is_template BOOLEAN DEFAULT FALSE,
    owner_user_id UUID NOT NULL,
    shared_role_ids TEXT[] DEFAULT '{}',
    shared_user_ids UUID[] DEFAULT '{}',
    desktop_layout_json JSONB NOT NULL DEFAULT '[]',
    mobile_layout_json JSONB NOT NULL DEFAULT '[]',
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

-- 2. Dashboard General Settings Table
CREATE TYPE date_range_enum AS ENUM ('today', 'yesterday', 'this_week', 'this_month', 'this_year', 'custom');
CREATE TYPE compare_enum AS ENUM ('off', 'previous_day', 'previous_week', 'previous_month', 'previous_year');
CREATE TYPE appearance_enum AS ENUM ('light', 'dark', 'system');

CREATE TABLE dashboard_general_settings (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    dashboard_id UUID NOT NULL REFERENCES dashboards(id) ON DELETE CASCADE,
    dashboard_name VARCHAR(120) NOT NULL,
    default_date_range date_range_enum DEFAULT 'this_month',
    default_trip_category VARCHAR(60) DEFAULT 'ALL',
    default_departure_location VARCHAR(100) DEFAULT 'ALL',
    default_currency VARCHAR(3) DEFAULT 'CAD',
    compare_statistics compare_enum DEFAULT 'previous_month',
    auto_refresh_minutes INT DEFAULT NULL,
    show_zero_values BOOLEAN DEFAULT TRUE,
    hide_empty_sections BOOLEAN DEFAULT FALSE,
    appearance appearance_enum DEFAULT 'system',
    compact_mode BOOLEAN DEFAULT FALSE,
    hide_financial_amounts BOOLEAN DEFAULT FALSE,
    remember_last_filters BOOLEAN DEFAULT TRUE,
    CONSTRAINT uq_dashboard_settings UNIQUE (dashboard_id)
);

-- 3. Dashboard Sections Table
CREATE TABLE dashboard_sections (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    dashboard_id UUID NOT NULL REFERENCES dashboards(id) ON DELETE CASCADE,
    section_key VARCHAR(60) NOT NULL,
    title VARCHAR(120) NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    is_collapsed BOOLEAN DEFAULT FALSE,
    is_visible BOOLEAN DEFAULT TRUE
);

-- 4. Widget Instances Table
CREATE TYPE widget_display_enum AS ENUM (
    'number_card', 'percentage_card', 'progress_bar', 'table',
    'list', 'bar_chart', 'line_chart', 'pie_chart', 'donut_chart', 'calendar'
);
CREATE TYPE widget_width_enum AS ENUM ('w-xs', 'w-sm', 'w-md', 'w-lg', 'w-xl', 'w-full');

CREATE TABLE widget_instances (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    dashboard_id UUID NOT NULL REFERENCES dashboards(id) ON DELETE CASCADE,
    section_id UUID REFERENCES dashboard_sections(id) ON DELETE SET NULL,
    widget_type_key VARCHAR(80) NOT NULL,
    enabled BOOLEAN DEFAULT TRUE,
    custom_title VARCHAR(120),
    display_type widget_display_enum NOT NULL,
    data_source VARCHAR(80) NOT NULL,
    date_basis VARCHAR(60) DEFAULT 'created_at',
    date_range VARCHAR(60) DEFAULT 'default',
    filters_json JSONB DEFAULT '{}',
    currency VARCHAR(3) DEFAULT 'CAD',
    show_customer_count BOOLEAN DEFAULT FALSE,
    show_comparison BOOLEAN DEFAULT TRUE,
    comparison_period VARCHAR(30) DEFAULT 'previous_period',
    colour VARCHAR(20) DEFAULT '#F1267B',
    width_size widget_width_enum DEFAULT 'w-sm',
    click_action VARCHAR(255),
    visible_roles TEXT[] DEFAULT '{Owner,Manager}',
    desktop_position INT NOT NULL DEFAULT 0,
    mobile_position INT NOT NULL DEFAULT 0,
    is_locked BOOLEAN DEFAULT FALSE
);

-- 5. Alert Rules Table
CREATE TYPE alert_priority_enum AS ENUM ('low', 'medium', 'high', 'critical');

CREATE TABLE alert_rules (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id UUID NOT NULL,
    name VARCHAR(120) NOT NULL,
    module VARCHAR(60) NOT NULL,
    trip_category VARCHAR(60) DEFAULT 'ALL',
    priority alert_priority_enum DEFAULT 'medium',
    colour VARCHAR(20) DEFAULT '#E11D48',
    enabled BOOLEAN DEFAULT TRUE,
    show_on_dashboard BOOLEAN DEFAULT TRUE,
    show_sidebar_badge BOOLEAN DEFAULT TRUE,
    email_notification BOOLEAN DEFAULT FALSE,
    recipient_roles_or_users TEXT[] DEFAULT '{Owner}',
    repeat_frequency VARCHAR(40) DEFAULT 'daily',
    stop_when_resolved BOOLEAN DEFAULT TRUE,
    conditions_json JSONB NOT NULL DEFAULT '[]'
);

-- 6. Quick Actions Table
CREATE TABLE quick_actions (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    dashboard_id UUID NOT NULL REFERENCES dashboards(id) ON DELETE CASCADE,
    action_key VARCHAR(60) NOT NULL,
    label VARCHAR(60) NOT NULL,
    full_name VARCHAR(120) NOT NULL,
    enabled BOOLEAN DEFAULT TRUE,
    colour VARCHAR(20) DEFAULT '#F1267B',
    icon VARCHAR(40) NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    target_route_or_modal VARCHAR(255) NOT NULL
);

-- 7. Custom Charts Table
CREATE TYPE chart_type_enum AS ENUM ('bar', 'line', 'pie', 'donut', 'stacked_bar');

CREATE TABLE custom_charts (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    dashboard_id UUID NOT NULL REFERENCES dashboards(id) ON DELETE CASCADE,
    name VARCHAR(120) NOT NULL,
    data_source VARCHAR(80) NOT NULL,
    metric_calculation VARCHAR(60) NOT NULL,
    group_by VARCHAR(60) NOT NULL,
    chart_type chart_type_enum NOT NULL,
    date_range VARCHAR(40) DEFAULT 'this_year',
    compare_with VARCHAR(40) DEFAULT 'previous_year',
    trip_category VARCHAR(60) DEFAULT 'ALL',
    booking_status VARCHAR(60) DEFAULT 'ALL',
    show_values BOOLEAN DEFAULT TRUE,
    show_percentages BOOLEAN DEFAULT FALSE,
    show_legend BOOLEAN DEFAULT TRUE,
    colour_scheme VARCHAR(60) DEFAULT 'dreamtour_pink_dark',
    sort_order INT NOT NULL DEFAULT 0
);

-- 8. Role Dashboard Permissions Matrix Table
CREATE TYPE app_role_enum AS ENUM ('Owner', 'Manager', 'Sales', 'Accountant', 'Tour Leader');
CREATE TYPE domain_enum AS ENUM (
    'Bookings', 'Customers', 'Revenue', 'Profit', 'Expenses',
    'Payments', 'Passenger lists', 'Seating plans', 'Marketing', 'Dashboard configuration'
);
CREATE TYPE access_level_enum AS ENUM ('allow', 'optional', 'limited', 'assigned', 'personal', 'none');

CREATE TABLE role_dashboard_permissions (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id UUID NOT NULL,
    role_name app_role_enum NOT NULL,
    domain domain_enum NOT NULL,
    access_level access_level_enum NOT NULL,
    CONSTRAINT uq_org_role_domain UNIQUE (organization_id, role_name, domain)
);
4. Backend API Specification
Method & Endpoint
Purpose
Key Request / Response Behavior
GET /api/dashboards
List all saved dashboards accessible to the authenticated user.
Validates user session; parses shared_role_ids and shared_user_ids. Returns array of dashboard summaries and identifies the user's active default ID.
POST /api/dashboards
Create a new blank dashboard or duplicate an existing template.
Accepts { name, purpose, clone_from_id? }. When clone_from_id is passed, runs a transactional deep-copy of sections, widgets, charts, and actions.
PATCH /api/dashboards/:id
Update metadata, layout geometries, or sharing rules.
Accepts partial payloads for name, desktop_layout_json, mobile_layout_json, is_default, and sharing scopes. Validates schema format before write.
DELETE /api/dashboards/:id
Delete a custom dashboard configuration.
Verifies ownership. Hard blocks deletion if the target is marked is_default or is the sole remaining dashboard for the organization.
GET /api/dashboards/:id/general-settings
Retrieve the 13 dashboard display preferences.
Returns settings object. Automatically merges stored defaults with user-level session overrides if remember_last_filters is enabled.
PATCH /api/dashboards/:id/general-settings
Update the 13 general dashboard preferences.
Accepts partial payload of preference flags. Dispatches invalidation event to clear cached client dashboard preferences.
GET /api/dashboard/widget-catalog
Fetch the master registry of 96 system widgets.
Returns array grouped by 5 modules. Each item includes widget_type_key, allowed display_types, data sources, and required domain_enum permission.
POST /api/dashboards/:id/widgets
Mount a new widget instance to a dashboard section.
Validates widget against catalog. Inserts into widget_instances table with target width_size, default display type, and user filter bindings.
PATCH /api/dashboards/:id/widgets/:widgetId
Modify instance settings, filters, or width sizing.
Updates title, colors, filters JSON, and role access list. Triggers cache purge for that widget instance ID.
DELETE /api/dashboards/:id/widgets/:widgetId
Remove a widget instance from the layout canvas.
Deletes matching row from widget_instances. Strictly isolated from operational tables (bookings, payments, customers remain untouched).
POST /api/dashboards/:id/widgets/query
High-performance batch evaluation of dashboard KPIs.
Accepts { global_filters, widget_ids[] }. Verifies caller RBAC, builds parallel SQL queries, converts currencies, masks amounts if privacy mode is on.
GET /api/dashboard/alerts
List all configured alert automation rules.
Returns full rule set including conditions_json, trigger channels, recipient lists, and schedule frequencies.
POST /api/dashboard/alerts
Create or update a custom trigger alert rule.
Validates dynamic AND/OR logic criteria against known database attributes. Registers worker monitor job.
GET /api/dashboard/alerts/active
Query current active alert events.
Returns unresolved alerts for dashboard attention strip and left sidebar notification counters.
GET /api/dashboards/:id/quick-actions
Retrieve ordered quick action shortcut bar items.
Returns enabled actions sorted by sort_order with mapped routing targets, colors, and UI icons.
PUT /api/dashboards/:id/quick-actions
Update ordering, custom labels, and toggle states.
Accepts full array of 18 actions with updated sort_order, enabled, colour, and label values. Runs inside a transaction.
GET /api/dashboards/:id/charts
Return Chart.js configurations and aggregate datasets.
Queries underlying metric series grouped by specified axes (dates, tour categories, hubs); caches output for 60 seconds.
POST /api/dashboards/:id/charts
Create a new custom analytical chart definition.
Persists calculation rules, group-by fields, chart type, and display attributes to custom_charts.
GET /api/dashboard/roles-permissions
Retrieve the 5-role by 10-domain permission matrix.
Returns structured matrix specifying access levels across all modules. Restricted to Organization Owners and Managers.
PUT /api/dashboard/roles-permissions
Commit changes to the platform RBAC security matrix.
Owner-only endpoint. Updates role_dashboard_permissions table and purges query layer authorization caches immediately.

5. Step-by-Step Developer Build Plan
Step 1: Settings Menu Navigation & 8-Tab Dashboard Settings Studio
What to Build
Integrate "Dashboard Settings" into the left sidebar under the Settings menu group and "Customize Dashboard" in the top bar. Instead of replacing the dashboard view, clicking either trigger toggles the right-hand Settings Panel open/closed beside the live canvas without unmounting or hiding the active dashboard. Build the client-side single-page interface hosting the 8 management tabs: General, Widgets, Layout, Statistics & Charts, Alerts & Reminders, Quick Actions, Roles & Visibility, and Saved Dashboards. Every change across all 8 tabs immediately re-renders the live dashboard on the left in real time.

Tab #
Tab Identifier
Tab Label
Primary Purpose
1
general
General
Configure 13 global display, interval, and privacy controls
2
widgets
Widgets
Master catalog search, multi-selection, and modal customization
3
layout
Layout
Visual grid reordering, responsive breakpoints, section nesting
4
charts
Statistics & Charts
Chart.js visual studio and 12 pre-seeded template toggles
5
alerts
Alerts & Reminders
Configurable rule engine for 17 base alerts and multi-condition builder
6
quick_actions
Quick Actions
Reorder, style, and toggle the 18 top shortcut actions
7
roles
Roles & Visibility
RBAC matrix mapping 5 roles against 10 operational domains
8
presets
Saved Dashboards
Preset manager (9 presets), cloning, role-sharing permissions

Technical Details & Edge Cases
Maintain active sub-tab routes via URL parameters (e.g., /settings/dashboard?tab=widgets&dashboard_id=...) to allow direct linking while preventing standard browser page reloads.
Ensure text inputs (such as Dashboard Name and 96-Widget Search) update the live view continuously without causing input blur, loss of keyboard focus, or caret position resets.
Switching Saved Dashboard presets inside the Settings panel immediately swaps the live dashboard on the left while keeping the Settings panel open and synced.
Multi-column grids inside the Settings panel automatically collapse to 1 column in Compact mode (440px) and expand to 2 columns in Wide mode (640px) for comfortable editing of complex tables like Roles & Visibility.
Store dirty form states in a scoped Zustand or Redux slice. If a user attempts to switch tabs with uncommitted changes, display an unsaved changes confirmation modal with options to Discard, Keep Editing, or Save.
Ensure role-based visibility applies to the Settings Studio itself: non-owner accounts cannot view or modify the Roles & Visibility tab.
Expected Result / Acceptance Criteria
Users can toggle the live Settings Panel open and closed seamlessly without unmounting the live dashboard. Adjustments across all 8 tabs update the visible dashboard immediately with zero input focus loss, and unsaved changes prompt confirmation dialogs appropriately.
Step 2: General Settings & Global Filter Engine
What to Build
Implement the 13 general preference controls within the Settings view and connect them to a global application store (Zustand) that broadcasts changes down to the canvas:

Dashboard Name: Free text input updated live in the top toolbar breadcrumbs.
Default Date Range: Select dropdown with Today, Yesterday, This Week, This Month, This Year, and Custom Date Range.
Default Trip Category: Filter selector supporting ALL and the 7 system categories: One-Day Tour, Multi-Day Tour, International Tour, Cruise, Ski & Winter, City Break, and Private & Group.
Default Departure Location: Selector for passenger departure terminals and hubs.
Default Currency: Multi-currency selector (CAD, USD, EUR, GBP) with active exchange rate calculation on numeric outputs.
Compare Statistics: Calculation comparator supporting Off, Previous Day, Previous Week, Previous Month, and Previous Year.
Automatic Refresh: Polling timer dropdown (Off, 1 min, 5 min, 10 min, 30 min, Custom). Uses a React hook running setInterval paired with a document.visibilityState listener to automatically freeze background execution when the browser tab is hidden.
Show Zero Values: Toggle switch. When disabled, widgets calculating a zero value are cleanly hidden from the canvas flow.
Hide Empty Sections: Toggle switch. Automatically collapses any section container whose child widgets are disabled, filtered out, or access-restricted.
Dashboard Appearance: Theme selector providing Light, Dark, and System (bound to window.matchMedia('(prefers-color-scheme: dark)')).
Compact Mode: Layout density toggle. When active, reduces CSS padding from 16px to 8px and shrinks font scale to maximize information density.
Hide Financial Amounts: Privacy mode switch. Replaces all monetary numbers, balance values, and chart currency tooltips with a masked bullet string (••••).
Remember Last Filters: Local storage flag. When enabled, remembers active user dropdown selections across browser sessions instead of resetting to dashboard defaults.
Technical Details & Edge Cases
When changing currencies, recalculate values using the organization's stored currency conversion rate matrix, logging an audit warning if exchange rates are older than 24 hours.
Ensure the background polling worker cancels inflight requests before issuing new ones when filters change rapidly to prevent network race conditions.
Expected Result / Acceptance Criteria
Adjusting any setting in the General Settings panel updates the canvas immediately. The financial privacy toggle masks all monetary values instantly without resetting layout coordinates or triggering network queries.
Step 3: The 96-Widget Catalog & Individual Widget Settings Modal
What to Build
Register all 96 widgets across the 5 primary CRM business modules into a database-backed catalog:
A. Sales & Bookings Module (19 Widgets)
sales_total_bookings: Total Bookings count
sales_new_bookings: New Bookings (selected date range)
sales_confirmed_bookings: Confirmed Bookings count
sales_pending_bookings: Pending Bookings awaiting review
sales_cancelled_bookings: Cancelled Bookings count
sales_total_passengers: Total Passenger headcount
sales_new_customers: First-time booking Customers
sales_returning_customers: Repeat Customers
sales_new_leads: Inbound Leads received
sales_unanswered_leads: Leads awaiting first contact
sales_conversion_rate: Lead-to-Booking conversion percentage
sales_waitlist_count: Passengers currently on Waitlists
sales_active_holds: Active temporary Seat Holds
sales_expiring_holds: Seat Holds expiring within 60 minutes
sales_reg_link_bookings: Bookings originated via Direct Registration Links
sales_partner_bookings: Bookings created by B2B Partners
sales_visa_enquiries: Open Visa Enquiries
sales_contact_requests: Pending Contact Form requests
sales_unread_messages: Inbound Customer Messages unread
B. Finance & Accounting Module (22 Widgets)
fin_total_sales_value: Total Booking Value (Gross Sales committed)
fin_payments_received: Actual Cleared Payments collected
fin_outstanding_balances: Remaining Unpaid Balance on active bookings
fin_overdue_payments: Balances past due date
fin_expected_payments: Payments scheduled within target window
fin_deposits_received: Deposit payments collected
fin_pending_deposits: Deposits due but uncollected
fin_upcoming_instalments: Scheduled instalments due within 7 days
fin_overdue_instalments: Instalments past scheduled payment date
fin_refunds_issued: Total Refunds processed
fin_pending_refunds: Approved Refunds awaiting payout
fin_total_expenses: Total Tour & Administrative Expenses
fin_gross_profit: Gross Margin (Total Sales Value minus Direct Expenses)
fin_net_profit: Net Profit (Gross Profit minus Indirect Overheads)
fin_profit_margin: Profit Margin percentage
fin_partner_commissions: Commissions accrued to Partners
fin_rev_per_pax: Average Revenue per Passenger
fin_profit_per_trip: Average Net Margin per Departure
fin_method_breakdown: Payment Method Distribution breakdown
fin_cash_received: Cash payments ledger total
fin_etransfer_received: Interac E-Transfer ledger total
fin_card_received: Credit/Debit Card payments collected
C. Tours & Operations Module (23 Widgets)
ops_upcoming_trips: Upcoming Scheduled Departures
ops_today_departures: Trips departing today
ops_tomorrow_departures: Trips departing tomorrow
ops_trips_in_progress: Departures currently in transit
ops_completed_trips: Tours successfully finished
ops_cancelled_trips: Terminated or cancelled tours
ops_fully_booked: Tours at 100% capacity
ops_available_seats_trips: Tours with vacant capacity
ops_low_occupancy: Tours with occupancy below threshold
ops_below_min_pax: Tours below minimum passenger requirement
ops_total_available_seats: Fleet-wide unsold seat inventory
ops_total_reserved_seats: Fleet-wide confirmed reserved seats
ops_avg_occupancy_rate: Average load factor percentage
ops_unassigned_vehicles: Departures missing vehicle assignment
ops_unassigned_drivers: Departures missing driver assignment
ops_unassigned_leaders: Departures missing Tour Leader assignment
ops_missing_passenger_info: Bookings missing passport/emergency info
ops_unassigned_seats: Bookings without assigned seating coordinates
ops_hotel_rooms_required: Total hotel room nights needed
ops_cruise_cabins_required: Cruise cabins needed by category
ops_pickup_summary: Passenger distribution by pickup hub
ops_pax_checkin_status: Real-time passenger boarding check-in count
ops_pending_documents: Passengers with outstanding travel visas
D. Marketing & Customers Module (19 Widgets)
mkt_leads_by_source: Distribution of leads across channels
mkt_facebook_leads: Facebook campaign lead acquisitions
mkt_instagram_leads: Instagram campaign lead acquisitions
mkt_website_leads: Direct website enquiry form leads
mkt_partner_referrals: Referrals originating from travel partners
mkt_campaign_performance: Active campaign performance summary
mkt_advertising_spend: Aggregate digital marketing expenditure
mkt_cost_per_lead: Marketing spend divided by leads acquired
mkt_cost_per_booking: Marketing spend divided by bookings acquired
mkt_roas: Return on Advertising Spend ratio
mkt_bestselling_tours: Ranked list of top revenue tours
mkt_popular_destinations: Ranked list of highest volume destinations
mkt_customer_growth: New customer volume trajectory
mkt_repeat_pax_percentage: Percentage of bookings from returning travelers
mkt_landing_page_stats: Landing page visit-to-enquiry conversions
mkt_reg_link_stats: Registration link view-to-booking conversions
mkt_customer_segments: Active customer cluster breakdown
mkt_dnc_requests: Do Not Contact requests received
mkt_privacy_requests: GDPR / CCPA data erasure and review requests
E. Website & Administration Module (13 Widgets)
web_published_tours: Tours currently live on public website
web_draft_tours: Tours in draft staging state
web_expired_tours: Departed tours archived from catalog
web_scheduled_pubs: Tours with future automatic publish dates
web_enquiries: Raw inquiries received via public forms
web_visitors_count: Unique web visitors
web_seo_issues: Pages with missing meta titles, alt tags, or broken links
web_missing_tour_info: Published tours missing itineraries or hero media
web_failed_emails: Outbound transactional emails returned as bounced
web_pending_emails: Transactional emails queued in delivery worker
web_recently_updated: Tours edited within the past 48 hours
web_staff_activity: Audit log stream of internal staff actions
web_pending_admin_tasks: Operations tasks requiring manual review
Individual Widget Settings Modal
Clicking the gear icon on any widget mounts a slide-over modal containing:

Enable Switch: Toggles display state.
Custom Title: Editable label (e.g., renaming fin_outstanding_balances to "Money to Collect").
Display Type: Filtered to types supported by that metric (Number card, Percentage card, Progress bar, Table, List, Bar chart, Line chart, Pie chart, Donut chart, Calendar).
Data Basis: Selects evaluation timestamp (Payment Due Date, Booking Creation Date, Departure Date).
Date Range Scope: Metric timeframe (Today, Next 30 Days, Current Quarter, etc.).
Filters: Trip category multi-select, specific tour pickers, destination filters, payment status toggles.
Currency: Display currency override.
Auxiliary Switches: Show customer count, Show comparison delta indicator.
Width Size: CSS grid width selector (w-xs to w-full).
Deep Link: URL path triggered when card is clicked.
Role Visibility: Checkbox list defining which user roles can see this widget instance.
Modal Actions: Save Changes, Duplicate Widget (creates duplicate record with new UUID), Remove Widget (deletes layout instance without modifying core data), and Cancel.
Technical Details & Edge Cases
If an external integration is disconnected (e.g., Facebook Ads or Mailgun), widgets in the Marketing module display a clean empty state: "Integration not connected. Connect provider in General Settings" with a direct link.
Duplicating a widget must generate a new UUID and place the clone directly adjacent to the original widget in the layout coordinate array.
Expected Result / Acceptance Criteria
Users can search the 96-widget catalog, filter by module, mount instances to the dashboard canvas, open the settings modal to customize parameters, and duplicate cards to track distinct data slices.
Step 4: Drag-and-Drop Layout Studio & Responsive Width System
What to Build
Provide two layout editing interfaces: an inline "Edit Layout" toggle directly on the dashboard canvas and a dedicated drag-and-drop workspace in the Settings Studio (Tab 3).

12-Column CSS Grid Layout Mapping:
[col-span-2 ] -> w-xs (16.67%) : Compact counters, badges
[col-span-3     ] -> w-sm (25.00%) : Standard KPI cards (4 across)
[col-span-4         ] -> w-md (33.33%) : Metric cards with progress bars (3 across)
[col-span-6                 ] -> w-lg (50.00%) : Charts, medium tables (2 across)
[col-span-9                             ] -> w-xl (75.00%) : Analytical chart canvases
[col-span-12                                            ] -> w-full (100.0%) : Primary schedules
Widget Width Grid Mapping
Size Name
Width %
12-Col Grid Span
Best Use Case
Extra Small (w-xs)
16.67%
col-span-2
Mini status counters, system health badges, icon indicators
Small (w-sm)
25.00%
col-span-3
Standard KPI metric cards (4 per row on desktop)
Medium (w-md)
33.33%
col-span-4
KPI cards with comparative sparklines or mini progress bars
Large (w-lg)
50.00%
col-span-6
Standard analytical charts, upcoming departure tables (2 per row)
Extra Large (w-xl)
75.00%
col-span-9
Complex analytical data graphs paired alongside side KPI stacks
Full Width (w-full)
100.00%
col-span-12
Main Departure table, Attention Required alert strip, audit logs

Technical Details & Edge Cases
Integrate @hello-pangea/dnd or @dnd-kit to handle drag-and-drop interactions across both X and Y grid coordinates. Provide accessible keyboard fallback controls (Up, Down, Left, Right movement buttons) on every card's layout menu.
Implement a dedicated "Lock Layout" toggle switch. When active, all card drag handles and resize grips are hidden to prevent accidental repositioning during normal use.
Maintain independent layout maps for desktop and mobile devices:
desktop_layout_json: Array of { widget_id, x, y, w, h, section_id } targeting 12-column layouts.
mobile_layout_json: Array of { widget_id, order, section_id } where all widgets naturally stack into single- or double-column flows on mobile devices.
Deleting a widget instance or layout section updates only desktop_layout_json and mobile_layout_json records. Underlying customer, tour, and transaction tables are never modified.
Expected Result / Acceptance Criteria
Repositioning or resizing a card recalculates the layout grid smoothly. Layouts persist independently across desktop and mobile screens, and layout changes save without page reloads.
Step 5: Configurable Alerts & Reminders Rule Engine
What to Build
Deploy a background rule evaluation service paired with an intuitive UI condition builder inside Dashboard Settings (Tab 5).
Pre-Seeded Default Alert Rules (17 Rules)
alert_payment_overdue: Triggered 1 day past scheduled payment deadline.
alert_upcoming_payment: Triggered 3 days prior to payment due date.
alert_instalment_overdue: Triggered 1 day past tour-specific instalment date.
alert_expiring_seat_hold: Triggered 30 minutes prior to hold release.
alert_unanswered_lead: Triggered when an inbound lead sits uncontacted for >2 hours.
alert_unread_message: Triggered when a customer message is unread for >1 hour.
alert_low_occupancy: Triggered when occupancy is <60% within 10 days of departure.
alert_almost_sold_out: Triggered when a tour has <5 seats remaining.
alert_below_min_passengers: Triggered when bookings are below required minimum 7 days prior to departure.
alert_missing_tour_leader: Triggered 5 days before departure with no leader assigned.
alert_missing_vehicle: Triggered 5 days before departure with no vehicle assigned.
alert_missing_driver: Triggered 3 days before departure with no driver assigned.
alert_missing_pax_details: Triggered 3 days before departure with missing passenger manifests.
alert_missing_travel_docs: Triggered 14 days before departure with pending visas.
alert_low_profit_margin: Triggered when departure net margin drops below 15%.
alert_high_expenses: Triggered when actual costs exceed budget by >10%.
alert_failed_email: Triggered immediately upon receipt of an outbound mail bounce hook.
Rule Evaluation Engine Logic
Run background rule evaluations via a worker cron executing every 5 to 15 minutes. High-priority events (such as email delivery failures or new leads) trigger immediately via internal event emitters.
The rule condition parser processes dynamic JSON logic structures supporting nested criteria:

{
  "rule_name": "Low Occupancy International Alert",
  "logic_gate": "AND",
  "conditions": [
    { "field": "tour_category", "operator": "EQUALS", "value": "International Tour" },
    { "field": "days_until_departure", "operator": "LESS_THAN_OR_EQUAL", "value": 14 },
    { "field": "occupancy_percentage", "operator": "LESS_THAN", "value": 50 }
  ]
}

Auto-Resolution Worker: When an alert condition is resolved (e.g., an operator assigns a Tour Leader to a departure or a customer clears an overdue balance), the worker flags the alert record as resolved on the next evaluation run. Resolved alerts are automatically removed from the Dashboard Attention Required strip and matching sidebar notification counters.
Expected Result / Acceptance Criteria
When an operational condition breaches configured thresholds, an alert card appears in the Dashboard Attention Required strip, left sidebar badges increment, and email dispatches fire if enabled. Once resolved in the CRM, the alert clears automatically.
Step 6: Quick Actions Bar & Statistics / Charts Studio
What to Build — Quick Actions Shortcut Row
Implement an interactive action strip pinned to the top toolbar. Admins can configure which actions appear, adjust their sequence, and customize button labels and colors via Tab 6 of the Settings Studio.

Default Enabled Actions (8): Add New Booking, Add New Tour, Record Payment, Add Expense, Add Customer, Add Lead, Create Seat Hold, Create Registration Link.
Default Inactive Actions (10): Add Partner, Create Campaign, Assign Tour Leader, Assign Vehicle, Open Seating Plan, Send Group Email, Export Passenger List, Generate Financial Report, Create Visa Enquiry, Add to Waitlist.
What to Build — Statistics & Charts Studio
Tab 4 of Dashboard Settings allows administrators to design custom analytical charts using Chart.js v4+ with zero code.
Chart Builder Configuration Parameters
Chart Name: User-defined card title.
Data Source: Select from Bookings, Payments, Leads, Occupancy, or Tour Expenses.
Metric Calculation: Aggregate functions: SUM(value), COUNT(records), AVG(metric), RATIO(x, y).
Group By: Partition by Day, Week, Month, Tour Category, Destination, Staff Member, or Partner.
Chart Type: Visual output: Bar, Line, Pie, Donut, or Stacked Bar.
Category Filters: Filter by any of the 7 tour categories or select ALL.
Display Toggles: Show Values on Bars/Points, Show Percentage Share, Show Interactive Legend.
Color Schemes: Pre-configured palettes matching brand standards (e.g., Primary Pink #F1267B paired with Obsidian #14161B and neutral slate tones).
Pre-Seeded Recommended Charts (12 Templates)
Monthly Revenue & Expenses (Grouped Bar)
Booking Volume Growth (Smooth Area Line)
Most Profitable Tours Ranked (Horizontal Bar)
Lead Acquisition by Channel (Donut)
Fleet Occupancy Rate by Departure (Bar with threshold line)
30-Day Payment Collection Forecast (Stacked Bar)
Sales Volume by Booking Agent (Horizontal Bar)
B2B Sales Volume by Partner (Bar)
Bookings Partitioned by Tour Category (Pie)
Actual Payments Received vs Outstanding Balances (Donut)
Advertising Spend vs Attributed Revenue (Multi-Axis Line/Bar)
Cancellation Rate by Month (Line)
Technical Details & Edge Cases
Ensure all Chart.js instances apply responsive resizing rules with maintainAspectRatio: false inside flexible card shells.
Listen to the global theme changes to switch chart gridline colors from #E6E8F0 (light) to #262A34 (dark) without resetting series data.
Respect the global hide_financial_amounts flag: when active, chart values and hover tooltips render masked text (••••) instead of currency values.
Expected Result / Acceptance Criteria
Configured quick actions open their respective creation drawers without delay. Custom charts render interactively with accurate tooltips, respect tour category filters, and adapt smoothly across responsive breakpoints and theme switches.
Step 7: Saved Dashboards & Role-Based Visibility (RBAC)
What to Build — Saved Dashboards Management
Implement the Dashboard Presets Switcher inside the sticky toolbar and management tools in Tab 8 of the Settings Studio.

Pre-Seeded Purpose-Built Dashboard Templates (9):
Owner Dashboard: High-level overview of revenue, margins, total bookings, and high-priority business alerts.
Daily Operations: Today's departures, vehicle and driver rosters, passenger check-in feeds, and seat hold statuses.
Sales Dashboard: Inbound leads, conversion ratios, agent leaderboards, hold expirations, and registration link metrics.
Financial Dashboard: Cleared funds, open accounts receivable, scheduled instalments, and expense logs.
Marketing Dashboard: Channel performance, cost per acquisition, ROAS, and landing page metrics.
Payment Collection: Overdue balances, upcoming scheduled instalments, and payment method breakdowns.
Tour Performance: Load factor per departure, passenger feedback scores, and tour category profitability.
Partner Dashboard: Agency booking volumes, earned commissions, and partner-sourced inquiries.
Custom Dashboard: Blank canvas for bespoke user layouts.
Dashboard Management Controls: Create Blank Dashboard, Clone Current Dashboard, Rename Preset, Set as Organization Default, and Share Dashboard (granting visibility to roles or specific staff members).
What to Build — Role-Based Access Control (RBAC) Permission Engine
Admins manage the 5-role by 10-domain access matrix via Tab 7 of Dashboard Settings.
Default Role Permission Matrix
Operational Domain
Owner
Manager
Sales
Accountant
Tour Leader
Bookings
Allow
Allow
Allow
Allow
Assigned Only
Customers
Allow
Allow
Allow
Limited
Assigned Only
Revenue
Allow
Optional
Optional
Allow
Hidden
Profit
Allow
Optional
Hidden
Allow
Hidden
Expenses
Allow
Optional
Hidden
Allow
Hidden
Payments
Allow
Allow
Limited
Allow
Hidden
Passenger Lists
Allow
Allow
Allow
Hidden
Assigned Only
Seating Plans
Allow
Allow
Allow
Hidden
Assigned Only
Marketing
Allow
Optional
Optional
Hidden
Hidden
Dashboard Configuration
Allow
Optional
Personal Only
Personal Only
Personal Only

Access Level Definitions
Allow: Full visibility and query execution rights across all domain records.
Optional: Visibility enabled or disabled at the discretion of the organization owner.
Limited: Access to aggregate metric summaries; underlying customer PII and sensitive payment details are redacted.
Assigned Only: Hard row-level filtering applied at the database level (WHERE tour_leader_id = :current_user_id or WHERE agent_id = :current_user_id).
Personal Only: Users can create and edit private dashboard presets, but cannot modify organization-wide templates.
Hidden: Complete domain restriction. All corresponding widgets, charts, and API endpoints return empty payloads or HTTP 403 Forbidden responses.
Technical Details & Edge Cases
Role enforcement occurs exclusively on the server side within the API query resolution layer. When an account with the Tour Leader role queries /api/dashboards/:id/widgets/query, the query planner strips all requests for Revenue, Profit, or Expenses metrics before execution. The client receives an explicit RESTRICTED_FIELD indicator, preventing sensitive data from ever transmitting over the wire.
If all widgets inside a given section are restricted for a user's role, the section container collapses cleanly rather than rendering an empty card container.
Expected Result / Acceptance Criteria
Logging in as different user roles (such as Sales or Tour Leader) displays tailored dashboards with restricted metrics completely omitted from both the UI and the underlying network payloads.
Step 8: Testing, Performance & Production Launch Checklist
Engineers must verify every item on this quality assurance checklist before promoting dashboard changes to production environments.
1. Financial Precision & Reconciliation Audit
Verify that Total Sales Value matches the exact sum of Payments Received plus Outstanding Balances across multi-currency orders.
Confirm that partial instalment payments allocate accurately against specific schedule records, recalculating overdue balances and alerts without rounding drift.
2. Multi-Instance Isolation Audit
Mount three separate instances of the "Payments Received" widget configured with distinct filter scopes: "Today", "International Tours", and "Private & Group".
Verify that each widget issues isolated query parameters, renders independent financial totals, and links directly to the matching pre-filtered CRM payments ledger view.
3. Non-Destructive Layout Modification Audit
Create a custom section containing three KPI widgets, then delete both the widgets and the section using the layout editor.
Query the database to verify that underlying bookings, customer accounts, payment records, and tour itineraries remain completely intact.
4. Server-Side RBAC Security Audit
Authenticate as a user with the Sales role and inspect the browser Network tab during a dashboard load.
Confirm that responses from /api/dashboards/:id/widgets/query contain no values for profit margins, overhead expenses, or company-wide net earnings. Confirm that direct manual calls to restricted chart endpoints return HTTP 403 Forbidden.
5. Alert Trigger and Automatic Resolution Audit
Create an unassigned tour departure departing in 4 days to trigger the alert_missing_tour_leader rule.
Confirm the alert appears in the Dashboard Attention Required strip and increments the sidebar notification counter.
Assign an active tour leader to the trip in the Operations module. Verify that the next evaluation pass automatically resolves and dismisses the alert banner across all active sessions.
6. Cross-Device Responsive & Theme Audit
Test all dashboard layouts across standard viewport breakpoints: Desktop (1440px, 1280px), Tablet (768px), and Mobile (390px).
Verify that single-column mobile stacking maintains correct priority ordering and that switching between Light and Dark modes updates card backgrounds, typography, borders, and chart grid lines without rendering artifacts.
Confirm that enabling Compact Mode tightens padding and that the Hide Financial Amounts privacy toggle masks all monetary values as ••••.
7. Performance & Query Latency Targets
Ensure dashboard metric queries execute via a single aggregated batch request (POST /api/dashboards/:id/widgets/query) rather than separate requests per card.
Apply short-TTL Redis caching (30–60 seconds) on complex aggregate calculations to maintain average dashboard data load times below 500ms under standard operational loads.
8. Side-by-Side Live Preview Test
Open Dashboard Settings, verify the live dashboard remains visible on the left, test typing a new Dashboard Name, toggling Dark Mode / Compact Mode / Hide Financial Amounts, enabling/disabling widgets, and switching Compact ↔ Wide panel width; verify instant visual updates with zero input focus loss and clean Chart.js resizing.
````
