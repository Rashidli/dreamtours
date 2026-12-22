# DreamTour Customizable Dashboard — Starter Code & Technical Reference

**Date received:** 22 December 2026  
**Source:** sent by the owner (design / dashboard document). The original text is kept word for word below.  
**Companion document:** `docs/Customizable-Dashboard-Implementation-Guide.md`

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
DreamTour Customizable Dashboard — Starter Code & Technical Reference
Copy-Paste SQL Migrations, TypeScript Types, Split-Screen Live Settings UI, RBAC Query API & Alert Engine
This engineering specification serves as the implementation companion to the DreamTour Customizable Dashboard — Developer Implementation Guide. The schemas, interfaces, CSS rules, React components, query aggregators, and scheduled evaluators enclosed below are production-hardened and ready for direct integration into the DreamTour tour-operator enterprise platform.
1. Recommended Project Folder Structure
dreamtour-core/
├── backend/
│   ├── migrations/
│   │   └── 001_create_dashboard_tables.sql
│   └── src/
│       ├── types/
│       │   └── dashboard.ts
│       ├── middleware/
│       │   └── dashboardRbac.ts
│       ├── controllers/
│       │   └── dashboardController.ts
│       ├── services/
│       │   └── widgetQueryService.ts
│       └── workers/
│           └── alertEvaluator.ts
└── frontend/
    └── src/
        ├── styles/
        │   └── dashboard-split.css
        ├── config/
        │   └── widgetCatalog.ts
        ├── store/
        │   └── useDashboardStore.ts
        └── components/
            ├── DashboardWorkspace.tsx
            ├── LiveSettingsPanel.tsx
            └── WidgetSettingsModal.tsx
2. PostgreSQL Database Migration (001_create_dashboard_tables.sql)
-- DreamTour CRM: Enterprise Dashboard System Migration
-- Target: PostgreSQL 14+

CREATE EXTENSION IF NOT EXISTS "pgcrypto";

-- 1. Dashboards Base Configuration
CREATE TABLE IF NOT EXISTS dashboards (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id UUID NOT NULL,
    name VARCHAR(255) NOT NULL,
    purpose TEXT,
    is_default BOOLEAN NOT NULL DEFAULT FALSE,
    is_template BOOLEAN NOT NULL DEFAULT FALSE,
    owner_user_id UUID NOT NULL,
    shared_role_ids TEXT[] DEFAULT ARRAY[]::TEXT[],
    shared_user_ids UUID[] DEFAULT ARRAY[]::UUID[],
    desktop_layout_json JSONB NOT NULL DEFAULT '{"sections": []}'::jsonb,
    mobile_layout_json JSONB NOT NULL DEFAULT '{"order": []}'::jsonb,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_dashboards_org ON dashboards(organization_id);
CREATE INDEX idx_dashboards_owner ON dashboards(owner_user_id);
CREATE INDEX idx_dashboards_desktop_gin ON dashboards USING GIN (desktop_layout_json);

-- 2. Dashboard General Settings
CREATE TABLE IF NOT EXISTS dashboard_general_settings (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    dashboard_id UUID NOT NULL UNIQUE REFERENCES dashboards(id) ON DELETE CASCADE,
    dashboard_name VARCHAR(255) NOT NULL DEFAULT 'Main Operational Dashboard',
    default_date_range VARCHAR(64) NOT NULL DEFAULT 'This Month',
    default_trip_category VARCHAR(64) NOT NULL DEFAULT 'All',
    default_departure_location VARCHAR(128) NOT NULL DEFAULT 'All Departures',
    default_currency VARCHAR(3) NOT NULL DEFAULT 'CAD',
    compare_statistics BOOLEAN NOT NULL DEFAULT TRUE,
    auto_refresh_minutes INTEGER NOT NULL DEFAULT 5,
    show_zero_values BOOLEAN NOT NULL DEFAULT FALSE,
    hide_empty_sections BOOLEAN NOT NULL DEFAULT FALSE,

    appearance VARCHAR(16) NOT NULL DEFAULT 'system', -- 'light' | 'dark' | 'system'
|---|FALSE,
    hide_financial_amounts BOOLEAN NOT NULL DEFAULT FALSE,
    remember_last_filters BOOLEAN NOT NULL DEFAULT TRUE,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- 3. Dashboard Structural Sections
CREATE TABLE IF NOT EXISTS dashboard_sections (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    dashboard_id UUID NOT NULL REFERENCES dashboards(id) ON DELETE CASCADE,
    section_key VARCHAR(64) NOT NULL,
    title VARCHAR(255) NOT NULL,
    sort_order INTEGER NOT NULL DEFAULT 0,
    is_collapsed BOOLEAN NOT NULL DEFAULT FALSE,
    is_visible BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_sections_dash_order ON dashboard_sections(dashboard_id, sort_order ASC);

-- 4. Widget Instances (Grid Layout Elements)
CREATE TABLE IF NOT EXISTS widget_instances (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    dashboard_id UUID NOT NULL REFERENCES dashboards(id) ON DELETE CASCADE,
    section_id UUID REFERENCES dashboard_sections(id) ON DELETE SET NULL,
    widget_type_key VARCHAR(128) NOT NULL,
    enabled BOOLEAN NOT NULL DEFAULT TRUE,
    custom_title VARCHAR(255),
    display_type VARCHAR(64) NOT NULL DEFAULT 'Number card',
    data_source VARCHAR(64) NOT NULL DEFAULT 'Bookings',
    date_basis VARCHAR(64) NOT NULL DEFAULT 'Booking date',
    date_range VARCHAR(64) NOT NULL DEFAULT 'This Month',
    filters_json JSONB NOT NULL DEFAULT '{}'::jsonb,
    currency VARCHAR(3) NOT NULL DEFAULT 'CAD',
    show_customer_count BOOLEAN NOT NULL DEFAULT FALSE,
    show_comparison BOOLEAN NOT NULL DEFAULT TRUE,
    comparison_period VARCHAR(64) NOT NULL DEFAULT 'Previous period',
    colour VARCHAR(64) NOT NULL DEFAULT 'dreamtour-pink',
    width_size VARCHAR(16) NOT NULL DEFAULT 'w-md',
    click_action VARCHAR(255) DEFAULT 'open_drawer',
    visible_roles TEXT[] DEFAULT ARRAY['Owner', 'Manager', 'Sales', 'Accountant', 'Tour Leader']::TEXT[],
    desktop_position JSONB NOT NULL DEFAULT '{"col": 0, "row": 0, "w": 4, "h": 2}'::jsonb,
    mobile_position JSONB NOT NULL DEFAULT '{"order": 0, "visible": true}'::jsonb,
    is_locked BOOLEAN NOT NULL DEFAULT FALSE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_widget_instances_dash ON widget_instances(dashboard_id);
CREATE INDEX idx_widget_instances_filters_gin ON widget_instances USING GIN (filters_json);

-- 5. Automated Alert Rules Engine
CREATE TABLE IF NOT EXISTS alert_rules (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id UUID NOT NULL,
    name VARCHAR(255) NOT NULL,
    module VARCHAR(64) NOT NULL DEFAULT 'Bookings',
    trip_category VARCHAR(64) NOT NULL DEFAULT 'All',
    priority VARCHAR(16) NOT NULL DEFAULT 'Medium', -- 'Critical' | 'High' | 'Medium' | 'Low'
    colour VARCHAR(32) NOT NULL DEFAULT 'amber',
    enabled BOOLEAN NOT NULL DEFAULT TRUE,
    show_on_dashboard BOOLEAN NOT NULL DEFAULT TRUE,
    show_sidebar_badge BOOLEAN NOT NULL DEFAULT TRUE,
    email_notification BOOLEAN NOT NULL DEFAULT FALSE,
    recipient_roles_or_users TEXT[] DEFAULT ARRAY['Manager']::TEXT[],
    repeat_frequency VARCHAR(32) NOT NULL DEFAULT 'Every 4 hours',
    stop_when_resolved BOOLEAN NOT NULL DEFAULT TRUE,
    conditions_json JSONB NOT NULL DEFAULT '{"logic": "AND", "clauses": []}'::jsonb,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_alert_rules_org ON alert_rules(organization_id);
CREATE INDEX idx_alert_rules_conditions_gin ON alert_rules USING GIN (conditions_json);

-- Active Alert State Tracking Table
CREATE TABLE IF NOT EXISTS active_alerts (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id UUID NOT NULL,
    rule_id UUID NOT NULL REFERENCES alert_rules(id) ON DELETE CASCADE,
    trip_id UUID,
    entity_reference VARCHAR(128),
    current_value NUMERIC(12, 2),
    threshold_value NUMERIC(12, 2),
    message TEXT NOT NULL,
    status VARCHAR(32) NOT NULL DEFAULT 'ACTIVE', -- 'ACTIVE' | 'RESOLVED' | 'DISMISSED'
    first_triggered_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_notified_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolved_at TIMESTAMPTZ
);

CREATE INDEX idx_active_alerts_org_status ON active_alerts(organization_id, status);

-- 6. Quick Action Launcher Items
CREATE TABLE IF NOT EXISTS quick_actions (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    dashboard_id UUID NOT NULL REFERENCES dashboards(id) ON DELETE CASCADE,
    action_key VARCHAR(64) NOT NULL,
    label VARCHAR(128) NOT NULL,
    full_name VARCHAR(255) NOT NULL,
    enabled BOOLEAN NOT NULL DEFAULT TRUE,
    colour VARCHAR(64) NOT NULL DEFAULT 'emerald',
    icon VARCHAR(64) NOT NULL DEFAULT 'plus-circle',
    sort_order INTEGER NOT NULL DEFAULT 0,
    target_route_or_modal VARCHAR(255) NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_quick_actions_dash_sort ON quick_actions(dashboard_id, sort_order ASC);

-- 7. Custom Chart Configurations
CREATE TABLE IF NOT EXISTS custom_charts (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    dashboard_id UUID NOT NULL REFERENCES dashboards(id) ON DELETE CASCADE,
    name VARCHAR(255) NOT NULL,
    data_source VARCHAR(64) NOT NULL DEFAULT 'Bookings',
    metric_calculation VARCHAR(64) NOT NULL DEFAULT 'Total booking value ($)',
    group_by VARCHAR(64) NOT NULL DEFAULT 'Trip category',
    chart_type VARCHAR(32) NOT NULL DEFAULT 'Bar chart',
    date_range VARCHAR(64) NOT NULL DEFAULT 'This Year',
    compare_with VARCHAR(64) NOT NULL DEFAULT 'Last year (same period)',
    trip_category VARCHAR(64) NOT NULL DEFAULT 'All categories',
    booking_status VARCHAR(64) NOT NULL DEFAULT 'Confirmed only',
    show_values BOOLEAN NOT NULL DEFAULT TRUE,
    show_percentages BOOLEAN NOT NULL DEFAULT FALSE,
    show_legend BOOLEAN NOT NULL DEFAULT TRUE,
    colour_scheme VARCHAR(64) NOT NULL DEFAULT 'DreamTour Vivid Pink',
    sort_order INTEGER NOT NULL DEFAULT 0,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_custom_charts_dash ON custom_charts(dashboard_id);

-- 8. Granular Role-Based Permissions
CREATE TABLE IF NOT EXISTS role_dashboard_permissions (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id UUID NOT NULL,
    role_name VARCHAR(64) NOT NULL,
    domain VARCHAR(64) NOT NULL,
    access_level VARCHAR(32) NOT NULL, -- 'allow' | 'optional' | 'limited' | 'assigned' | 'personal' | 'none'
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_role_domain_org UNIQUE(organization_id, role_name, domain)
);

CREATE INDEX idx_role_perms_lookup ON role_dashboard_permissions(organization_id, role_name);
3. Shared TypeScript Interfaces (types/dashboard.ts)
export type WidgetWidthSize = 'w-xs' | 'w-sm' | 'w-md' | 'w-lg' | 'w-xl' | 'w-full';

export type DisplayType = 
  | 'Number card'
  | 'Percentage card'
  | 'Progress bar'
  | 'Table'
  | 'List'
  | 'Bar chart'
  | 'Line chart'
  | 'Pie chart'
  | 'Donut chart'
  | 'Calendar';

export type TourCategory = 
  | 'All'
  | 'One-Day Tour'
  | 'Multi-Day Tour'
  | 'International Tour'
  | 'Cruise'
  | 'Ski & Winter'
  | 'City Break'
  | 'Private & Group';

export type RoleName = 
  | 'Owner'
  | 'Manager'
  | 'Sales'
  | 'Accountant'
  | 'Tour Leader';

export type PermissionDomain = 
  | 'Bookings'
  | 'Customers'
  | 'Revenue'
  | 'Profit'
  | 'Expenses'
  | 'Payments'
  | 'Passenger lists'
  | 'Seating plans'
  | 'Marketing'
  | 'Dashboard configuration';

export type AccessLevel = 
  | 'allow'
  | 'optional'
  | 'limited'
  | 'assigned'
  | 'personal'
  | 'none';

export interface GeneralSettings {
  id: string;
  dashboardId: string;
  dashboardName: string;
  defaultDateRange: string;
  defaultTripCategory: TourCategory;
  defaultDepartureLocation: string;
  defaultCurrency: 'CAD' | 'USD';
  compareStatistics: boolean;
  autoRefreshMinutes: number;
  showZeroValues: boolean;
  hideEmptySections: boolean;
  appearance: 'light' | 'dark' | 'system';
  compactMode: boolean;
  hideFinancialAmounts: boolean;
  rememberLastFilters: boolean;
}

export interface WidgetInstance {
  id: string;
  dashboardId: string;
  sectionId?: string;
  widgetTypeKey: string;
  enabled: boolean;
  customTitle?: string;
  displayType: DisplayType;
  dataSource: string;
  dateBasis: 'Booking date' | 'Departure date' | 'Payment date';
  dateRange: string;
  filters: Record<string, unknown>;
  currency: 'CAD' | 'USD';
  showCustomerCount: boolean;
  showComparison: boolean;
  comparisonPeriod: 'Previous period' | 'Same period last year';
  colour: string;
  widthSize: WidgetWidthSize;
  clickAction: string;
  visibleRoles: RoleName[];
  desktopPosition: { col: number; row: number; w: number; h: number };
  mobilePosition: { order: number; visible: boolean };
  isLocked: boolean;
}

export interface AlertCondition {
  field: string;
  operator: 'less_than' | 'greater_than' | 'equals' | 'days_before' | 'unpaid_after_hours';
  value: number | string;
}

export interface AlertRule {
  id: string;
  organizationId: string;
  name: string;
  module: string;
  tripCategory: TourCategory;
  priority: 'Critical' | 'High' | 'Medium' | 'Low';
  colour: string;
  enabled: boolean;
  showOnDashboard: boolean;
  showSidebarBadge: boolean;
  emailNotification: boolean;
  recipientRolesOrUsers: string[];
  repeatFrequency: string;
  stopWhenResolved: boolean;
  conditions: {
    logic: 'AND' | 'OR';
    clauses: AlertCondition[];
  };
}

export interface QuickActionConfig {
  id: string;
  dashboardId: string;
  actionKey: string;
  label: string;
  fullName: string;
  enabled: boolean;
  colour: string;
  icon: string;
  sortOrder: number;
  targetRouteOrModal: string;
}

export interface CustomChartConfig {
  id: string;
  dashboardId: string;
  name: string;
  dataSource: string;
  metricCalculation: string;
  groupBy: string;
  chartType: 'Bar chart' | 'Line chart' | 'Pie chart' | 'Donut chart';
  dateRange: string;
  compareWith: string;
  tripCategory: string;
  bookingStatus: string;
  showValues: boolean;
  showPercentages: boolean;
  showLegend: boolean;
  colourScheme: string;
  sortOrder: number;
}

export interface DashboardState {
  dashboardId: string;
  generalSettings: GeneralSettings;
  widgets: WidgetInstance[];
  alertRules: AlertRule[];
  quickActions: QuickActionConfig[];
  customCharts: CustomChartConfig[];
  activeSettingsTab: 'general' | 'widgets' | 'layout' | 'charts' | 'alerts' | 'actions' | 'roles' | 'saved';
  isSettingsOpen: boolean;
  panelWidth: 'compact' | 'wide';
  isDirty: boolean;
  isLoading: boolean;
}
4. CSS Design Tokens & Side-by-Side Split Layout Styles (styles/dashboard-split.css)
@tailwind base;
@tailwind components;
@tailwind utilities;

:root {
  --brand: #F1267B;
  --brand-dark: #D91768;
  --brand-subtle: #FFF0F6;
  --bg-app: #F5F6FA;
  --bg-card: #FFFFFF;
  --border-card: #E6E8F0;
  --text-main: #111318;
  --text-muted: #646B7A;
  --sidebar-bg: #14161B;
  
  --panel-width-compact: 440px;
  --panel-width-wide: 640px;
  --anim-ease-spring: cubic-bezier(0.16, 1, 0.3, 1);
}

.dark {
  --brand: #F1267B;
  --brand-dark: #E0196D;
  --brand-subtle: rgba(241, 38, 123, 0.12);
  --bg-app: #0B0D11;
  --bg-card: #151821;
  --border-card: #252A38;
  --text-main: #F2F4F8;
  --text-muted: #8E97AB;
  --sidebar-bg: #0B0D11;
}

.tabular-nums {
  font-variant-numeric: tabular-nums;
}

/* Side-by-Side Live Settings Split Layout */
#workspace-split {
  display: flex;
  width: 100%;
  min-height: calc(100vh - 4rem);
  position: relative;
  overflow-x: hidden;
  background-color: var(--bg-app);
}

#view-dashboard {
  flex: 1 1 0%;
  min-width: 0;
  padding: 1.5rem;
  transition: padding 300ms var(--anim-ease-spring);
}

#view-settings {
  flex-shrink: 0;
  background-color: var(--bg-card);
  border-left: 1px solid var(--border-card);
  box-shadow: -4px 0 24px rgba(0, 0, 0, 0.04);
  transition: width 350ms var(--anim-ease-spring), transform 350ms var(--anim-ease-spring);
  z-index: 40;
}

#view-settings.side-compact {
  width: var(--panel-width-compact);
}

#view-settings.side-wide {
  width: var(--panel-width-wide);
}

/* Compact vs Wide Internal Grid Flow */
#view-settings.side-compact .settings-grid-flow {
  grid-template-columns: 1fr;
}

#view-settings.side-wide .settings-grid-flow {
  grid-template-columns: repeat(2, minmax(0, 1fr));
}

/* Workspace Dynamic Responsive Compression */
#workspace-split.settings-open #view-dashboard .widget-grid {
  display: grid;
  gap: 1rem;
  grid-template-columns: repeat(12, minmax(0, 1fr));
}

/* Dynamic Reflow Rules When Side Panel Compresses Workspace Width */
#workspace-split.settings-open .w-xs  { grid-column: span 12 / span 12; }
#workspace-split.settings-open .w-sm  { grid-column: span 12 / span 12; }
#workspace-split.settings-open .w-md  { grid-column: span 12 / span 12; }
#workspace-split.settings-open .w-lg  { grid-column: span 12 / span 12; }
#workspace-split.settings-open .w-xl  { grid-column: span 12 / span 12; }
#workspace-split.settings-open .w-full{ grid-column: span 12 / span 12; }

@media (min-width: 1280px) {
  #workspace-split.settings-open .w-xs  { grid-column: span 3 / span 12; }
  #workspace-split.settings-open .w-sm  { grid-column: span 4 / span 12; }
  #workspace-split.settings-open .w-md  { grid-column: span 6 / span 12; }
  #workspace-split.settings-open .w-lg  { grid-column: span 12 / span 12; }
  #workspace-split.settings-open .w-xl  { grid-column: span 12 / span 12; }
  #workspace-split.settings-open .w-full{ grid-column: span 12 / span 12; }
}

@media (min-width: 1600px) {
  #workspace-split.settings-open .w-xs  { grid-column: span 2 / span 12; }
  #workspace-split.settings-open .w-sm  { grid-column: span 3 / span 12; }
  #workspace-split.settings-open .w-md  { grid-column: span 4 / span 12; }
  #workspace-split.settings-open .w-lg  { grid-column: span 6 / span 12; }
  #workspace-split.settings-open .w-xl  { grid-column: span 8 / span 12; }
  #workspace-split.settings-open .w-full{ grid-column: span 12 / span 12; }
}

/* Live Preview Indicator Pulse Animation */
.live-dot {
  width: 8px;
  height: 8px;
  border-radius: 9999px;
  background-color: #10B981;
  position: relative;
  display: inline-block;
}

.live-dot::after {
  content: '';
  position: absolute;
  top: 0;
  left: 0;
  width: 100%;
  height: 100%;
  border-radius: 9999px;
  background-color: inherit;
  animation: live-pulse 1.8s cubic-bezier(0.24, 0, 0.38, 1) infinite;
}

@keyframes live-pulse {
  0% { transform: scale(0.95); opacity: 0.8; }
  50% { transform: scale(2.3); opacity: 0; }
  100% { transform: scale(0.95); opacity: 0; }
}
5. Frontend Split Workspace & Live Settings Panel (components/DashboardWorkspace.tsx)
import React, { useState, useEffect } from 'react';
import { GeneralSettings, WidgetInstance } from '../types/dashboard';

interface WorkspaceProps {
  initialSettings: GeneralSettings;
  initialWidgets: WidgetInstance[];
  onPersistSettings: (settings: GeneralSettings) => Promise<void>;
}

export const DashboardWorkspace: React.FC<WorkspaceProps> = ({
  initialSettings,
  initialWidgets,
  onPersistSettings
}) => {
  const [settings, setSettings] = useState<GeneralSettings>(initialSettings);
  const [widgets, setWidgets] = useState<WidgetInstance[]>(initialWidgets);
  const [isSettingsOpen, setIsSettingsOpen] = useState<boolean>(true);
  const [panelWidth, setPanelWidth] = useState<'compact' | 'wide'>('compact');
  const [activeTab, setActiveTab] = useState<string>('general');
  const [isSaving, setIsSaving] = useState<boolean>(false);

  // Trigger window resize event on layout morphing so Chart.js canvases re-calculate bounds
  useEffect(() => {
    const timer = setTimeout(() => {
      window.dispatchEvent(new Event('resize'));
    }, 360);
    return () => clearTimeout(timer);
  }, [isSettingsOpen, panelWidth]);

  const handleGeneralFieldChange = (field: keyof GeneralSettings, value: unknown) => {
    setSettings(prev => ({ ...prev, [field]: value }));
  };

  const handleSave = async () => {
    try {
      setIsSaving(true);
      await onPersistSettings(settings);
    } finally {
      setIsSaving(false);
    }
  };

  return (
    <div id="workspace-split" className={`flex w-full ${isSettingsOpen ? 'settings-open' : ''}`}>
      {/* 1. Main Live Dashboard View */}
      <main id="view-dashboard" className="flex-1 min-w-0 p-6 overflow-y-auto">
        <div className="flex items-center justify-between mb-6 pb-4 border-b border-[var(--border-card)]">
          <div>
            <h1 className="text-xl font-bold text-[var(--text-main)]">
              {settings.dashboardName || 'Untitled Operational Dashboard'}
            </h1>
            <p className="text-xs text-[var(--text-muted)] mt-1">
              Active Scope: {settings.defaultTripCategory} • Currency: {settings.defaultCurrency} • Window: {settings.defaultDateRange}
            </p>
          </div>
          {!isSettingsOpen && (
            <button
              onClick={() => setIsSettingsOpen(true)}
              className="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-lg bg-[var(--brand)] text-white text-xs font-semibold hover:bg-[var(--brand-dark)] transition-colors shadow-sm"
            >
              <span>⚙️</span> Customize Dashboard
            </button>
          )}
        </div>

        {/* Live Rendering Widget Grid */}
        <div className="widget-grid grid grid-cols-12 gap-4">
          {widgets.filter(w => w.enabled).map((widget) => (
            <div
              key={widget.id}
              className={`${widget.widthSize} bg-[var(--bg-card)] border border-[var(--border-card)] rounded-xl p-4 shadow-sm transition-all`}
            >
              <div className="flex items-center justify-between mb-2">
                <span className="text-xs font-semibold text-[var(--text-muted)] uppercase tracking-wider">
                  {widget.customTitle || widget.widgetTypeKey}
                </span>
                <span className="text-[10px] px-2 py-0.5 rounded bg-gray-100 text-gray-700 font-medium">
                  {widget.displayType}
                </span>
              </div>
              <div className="py-2">
                {settings.hideFinancialAmounts && widget.dataSource === 'Revenue' ? (
                  <span className="text-xl font-mono tracking-widest text-[var(--text-muted)]">••••••••</span>
                ) : (
                  <div className="text-2xl font-bold tabular-nums text-[var(--text-main)]">
                    {widget.currency === 'CAD' ? 'CA$' : '$'} 128,450.00
                  </div>
                )}
                {widget.showComparison && (
                  <p className="text-xs text-emerald-600 font-medium mt-1">
                    ↑ 14.2% vs {widget.comparisonPeriod}
                  </p>
                )}
              </div>
            </div>
          ))}
        </div>
      </main>

      {/* 2. Side-by-Side Sticky Live Settings Panel */}
      {isSettingsOpen && (
        <aside
          id="view-settings"
          className={`sticky top-0 h-[calc(100vh-4rem)] flex flex-col ${
            panelWidth === 'compact' ? 'side-compact' : 'side-wide'
          }`}
        >
          {/* Header Bar */}
          <div className="flex items-center justify-between px-5 py-3.5 border-b border-[var(--border-card)]">
            <div className="flex items-center gap-2.5">
              <span className="live-dot" />
              <span className="text-xs font-bold uppercase tracking-wider text-[var(--text-main)]">
                Live Preview Settings
              </span>
            </div>
            <div className="flex items-center gap-1.5">
              <button
                type="button"
                onClick={() => setPanelWidth(prev => prev === 'compact' ? 'wide' : 'compact')}
                className="px-2 py-1 text-[11px] font-medium border border-[var(--border-card)] rounded text-[var(--text-muted)] hover:text-[var(--text-main)] transition-colors"
              >
                {panelWidth === 'compact' ? 'Wide (640px)' : 'Compact (440px)'}
              </button>
              <button
                type="button"
                onClick={() => setIsSettingsOpen(false)}
                className="p-1 rounded text-[var(--text-muted)] hover:bg-gray-100 hover:text-[var(--text-main)] transition-colors"
              >
                ✕
              </button>
            </div>
          </div>

          {/* Tab Navigation Navigation */}
          <div className="flex overflow-x-auto border-b border-[var(--border-card)] px-3 text-xs bg-gray-50/50">
            {['general', 'widgets', 'layout', 'charts', 'alerts', 'actions', 'roles', 'saved'].map((tab) => (
              <button
                key={tab}
                onClick={() => setActiveTab(tab)}
                className={`px-3 py-2.5 font-medium whitespace-nowrap capitalize border-b-2 transition-colors ${
                  activeTab === tab
                    ? 'border-[var(--brand)] text-[var(--brand)]'
                    : 'border-transparent text-[var(--text-muted)] hover:text-[var(--text-main)]'
                }`}
              >
                {tab}
              </button>
            ))}
          </div>

          {/* Scrollable Form Body */}
          <div className="flex-1 overflow-y-auto p-5">
            {activeTab === 'general' && (
              <div className="settings-grid-flow grid gap-4">
                <div className="col-span-full">
                  <label className="block text-xs font-semibold text-[var(--text-main)] mb-1">
                    Dashboard Name
                  </label>
                  <input
                    type="text"
                    value={settings.dashboardName}
                    onChange={(e) => handleGeneralFieldChange('dashboardName', e.target.value)}
                    className="w-full px-3 py-2 text-xs border border-[var(--border-card)] rounded-lg focus:outline-none focus:border-[var(--brand)] transition-colors"
                  />
                </div>

                <div>
                  <label className="block text-xs font-semibold text-[var(--text-main)] mb-1">
                    Default Currency
                  </label>
                  <select
                    value={settings.defaultCurrency}
                    onChange={(e) => handleGeneralFieldChange('defaultCurrency', e.target.value)}
                    className="w-full px-3 py-2 text-xs border border-[var(--border-card)] rounded-lg focus:outline-none focus:border-[var(--brand)] transition-colors"
                  >
                    <option value="CAD">Canadian Dollar (CAD)</option>
                    <option value="USD">US Dollar (USD)</option>
                  </select>
                </div>

                <div>
                  <label className="block text-xs font-semibold text-[var(--text-main)] mb-1">
                    Default Category
                  </label>
                  <select
                    value={settings.defaultTripCategory}
                    onChange={(e) => handleGeneralFieldChange('defaultTripCategory', e.target.value)}
                    className="w-full px-3 py-2 text-xs border border-[var(--border-card)] rounded-lg focus:outline-none focus:border-[var(--brand)] transition-colors"
                  >
                    <option value="All">All Categories</option>
                    <option value="One-Day Tour">One-Day Tour</option>
                    <option value="Multi-Day Tour">Multi-Day Tour</option>
                    <option value="International Tour">International Tour</option>
                  </select>
                </div>

                <div className="col-span-full pt-2 border-t border-[var(--border-card)] space-y-3">
                  <label className="flex items-center gap-2 cursor-pointer">
                    <input
                      type="checkbox"
                      checked={settings.hideFinancialAmounts}
                      onChange={(e) => handleGeneralFieldChange('hideFinancialAmounts', e.target.checked)}
                      className="rounded border-[var(--border-card)] text-[var(--brand)] focus:ring-0"
                    />
                    <span className="text-xs text-[var(--text-main)] font-medium">
                      Hide Financial Amounts (Privacy Mode)
                    </span>
                  </label>
                  <label className="flex items-center gap-2 cursor-pointer">
                    <input
                      type="checkbox"
                      checked={settings.compareStatistics}
                      onChange={(e) => handleGeneralFieldChange('compareStatistics', e.target.checked)}
                      className="rounded border-[var(--border-card)] text-[var(--brand)] focus:ring-0"
                    />
                    <span className="text-xs text-[var(--text-main)] font-medium">
                      Display Period-over-Period Comparisons
                    </span>
                  </label>
                </div>
              </div>
            )}
          </div>

          {/* Sticky Persistence Footer */}
          <div className="p-4 border-t border-[var(--border-card)] bg-white flex items-center justify-between">
            <button
              type="button"
              onClick={() => {
                setSettings(initialSettings);
                setWidgets(initialWidgets);
              }}
              className="px-3 py-1.5 text-xs text-[var(--text-muted)] hover:text-rose-600 transition-colors"
            >
              Reset Defaults
            </button>
            <div className="flex items-center gap-2">
              <button
                type="button"
                onClick={handleSave}
                disabled={isSaving}
                className="px-3.5 py-1.5 text-xs font-semibold rounded-lg bg-[var(--brand)] text-white hover:bg-[var(--brand-dark)] transition-colors shadow-sm disabled:opacity-50"
              >
                {isSaving ? 'Saving...' : 'Save Changes'}
              </button>
              <button
                type="button"
                onClick={() => setIsSettingsOpen(false)}
                className="px-3.5 py-1.5 text-xs font-semibold rounded-lg bg-gray-100 text-[var(--text-main)] hover:bg-gray-200 transition-colors"
              >
                Done
              </button>
            </div>
          </div>
        </aside>
      )}
    </div>
  );
};
6. 96-Widget Registry & Multi-Instance Helpers (config/widgetCatalog.ts)
import { DisplayType, PermissionDomain, WidgetInstance } from '../types/dashboard';

export interface WidgetCatalogEntry {
  widgetTypeKey: string;
  name: string;
  category: 'Sales & Bookings' | 'Finance & Accounting' | 'Tours & Operations' | 'Marketing & Customers' | 'Website & Administration';
  defaultOn: boolean;
  permissionDomain: PermissionDomain;
  supportedDisplayTypes: DisplayType[];
  dataSource: string;
}

export const WIDGET_CATALOG: WidgetCatalogEntry[] = [
  // 1. Sales & Bookings
  {
    widgetTypeKey: 'sales_revenue_today',
    name: 'Total Bookings & Sales Value',
    category: 'Sales & Bookings',
    defaultOn: true,
    permissionDomain: 'Revenue',
    supportedDisplayTypes: ['Number card', 'Progress bar', 'Bar chart', 'Line chart'],
    dataSource: 'Bookings'
  },
  {
    widgetTypeKey: 'seat_occupancy_pace',
    name: 'Tour Capacity & Seat Utilization Pace',
    category: 'Sales & Bookings',
    defaultOn: true,
    permissionDomain: 'Bookings',
    supportedDisplayTypes: ['Percentage card', 'Progress bar', 'Donut chart'],
    dataSource: 'TourAllocations'
  },
  // 2. Finance & Accounting
  {
    widgetTypeKey: 'payments_collected_settled',
    name: 'Settled Payments vs Unpaid Balances',
    category: 'Finance & Accounting',
    defaultOn: true,
    permissionDomain: 'Payments',
    supportedDisplayTypes: ['Number card', 'Table', 'Bar chart'],
    dataSource: 'Transactions'
  },
  {
    widgetTypeKey: 'net_operating_profit',
    name: 'Net Profit After Supplier Disbursements',
    category: 'Finance & Accounting',
    defaultOn: false,
    permissionDomain: 'Profit',
    supportedDisplayTypes: ['Number card', 'Line chart'],
    dataSource: 'GeneralLedger'
  },
  // 3. Tours & Operations
  {
    widgetTypeKey: 'manifest_seating_completion',
    name: 'Passenger Manifests & Seating Status',
    category: 'Tours & Operations',
    defaultOn: true,
    permissionDomain: 'Passenger lists',
    supportedDisplayTypes: ['List', 'Table', 'Percentage card'],
    dataSource: 'Manifests'
  },
  // 4. Marketing & Customers
  {
    widgetTypeKey: 'lead_source_attribution',
    name: 'Lead Conversions by Marketing Channel',
    category: 'Marketing & Customers',
    defaultOn: false,
    permissionDomain: 'Marketing',
    supportedDisplayTypes: ['Bar chart', 'Pie chart', 'Table'],
    dataSource: 'Campaigns'
  },
  // 5. Website & Administration
  {
    widgetTypeKey: 'system_security_audit',
    name: 'System Audit Logs & Failed Logins',
    category: 'Website & Administration',
    defaultOn: false,
    permissionDomain: 'Dashboard configuration',
    supportedDisplayTypes: ['List', 'Table'],
    dataSource: 'AuditLogs'
  }
];

/**
 * Pure helper function to clone a WidgetInstance with fresh identity
 * Enables multiple concurrent instances of the same base metric with different scoped filters.
 */
export function duplicateWidgetInstance(
  widgets: WidgetInstance[],
  sourceId: string
): WidgetInstance[] {
  const sourceIndex = widgets.findIndex(w => w.id === sourceId);
  if (sourceIndex === -1) return widgets;

  const source = widgets[sourceIndex];
  const newInstance: WidgetInstance = {
    ...source,
    id: crypto.randomUUID(),
    customTitle: source.customTitle ? `${source.customTitle} (Copy)` : `${source.widgetTypeKey} (Copy)`,
    desktopPosition: {
      ...source.desktopPosition,
      row: source.desktopPosition.row + source.desktopPosition.h
    }
  };

  const updated = [...widgets];
  updated.splice(sourceIndex + 1, 0, newInstance);
  return updated;
}

/**
 * Pure helper function to strip ONLY the layout representation
 * Does not mutate or delete underlying booking or accounting records.
 */
export function removeWidgetInstance(
  widgets: WidgetInstance[],
  instanceId: string
): WidgetInstance[] {
  return widgets.filter(w => w.id !== instanceId);
}
7. Backend Batch Widget Query & Server-Side RBAC (server/dashboardController.ts)
import { Request, Response } from 'express';
import { Pool } from 'pg';
import { PermissionDomain, AccessLevel } from '../types/dashboard';

interface AuthenticatedRequest extends Request {
  user: {
    id: string;
    organizationId: string;
    roleName: string;
  };
}

interface WidgetQueryPayload {
  widgetInstances: Array<{
    instanceId: string;
    widgetTypeKey: string;
    permissionDomain: PermissionDomain;
    dataSource: string;
    dateRange: string;
    filters: Record<string, unknown>;
  }>;
}

export async function queryDashboardWidgets(
  req: AuthenticatedRequest,
  res: Response,
  db: Pool
): Promise<void> {
  const { organizationId, roleName, id: userId } = req.user;
  const { widgetInstances } = req.body as WidgetQueryPayload;

  // 1. Fetch organization role permissions for the caller's role
  const permQuery = `
    SELECT domain, access_level 
    FROM role_dashboard_permissions 
    WHERE organization_id = $1 AND role_name = $2;
  `;
  const { rows: perms } = await db.query(permQuery, [organizationId, roleName]);
  const permMap = new Map<string, AccessLevel>(
    perms.map(p => [p.domain, p.access_level as AccessLevel])
  );

  // 2. Query Dashboard General Settings to inspect privacy mask status
  const settingsQuery = `
    SELECT hide_financial_amounts, default_currency 
    FROM dashboard_general_settings dgs
    JOIN dashboards d ON d.id = dgs.dashboard_id
    WHERE d.organization_id = $1 AND d.id = $2
    LIMIT 1;
  `;
  const { rows: settingsRows } = await db.query(settingsQuery, [organizationId, req.params.id]);
  const hideFinances = settingsRows[0]?.hide_financial_amounts ?? false;
  const targetCurrency = settingsRows[0]?.default_currency ?? 'CAD';

  const results: Record<string, unknown> = {};

  // 3. Process each requested widget strictly enforcing server-side gatekeeping
  for (const widget of widgetInstances) {
    const access = permMap.get(widget.permissionDomain) ?? 'none';

    // SERVER-SIDE RBAC STRIP: Data is zeroed out at origin
    if (access === 'none') {
      continue;
    }

    const isAssignedOnly = access === 'assigned';

    // 4. Execute domain-specific aggregation calculations
    if (widget.widgetTypeKey === 'sales_revenue_today' || widget.permissionDomain === 'Revenue') {
      let sql = `
        SELECT 
          COALESCE(SUM(b.total_amount_cad), 0) AS total_sales_value,
          COALESCE(SUM(b.amount_paid_cad), 0) AS payments_received,
          COALESCE(SUM(b.total_amount_cad - b.amount_paid_cad), 0) AS outstanding_balances,
          COUNT(b.id) AS booking_count
        FROM bookings b
        JOIN trips t ON b.trip_id = t.id
        WHERE t.organization_id = $1
      `;
      const params: unknown[] = [organizationId];

      // Row-Level Security Scoping for Tour Leaders
      if (isAssignedOnly) {
        params.push(userId);
        sql += ` AND t.assigned_tour_leader_id = $${params.length}`;
      }

      const { rows } = await db.query(sql, params);
      const row = rows[0];

      // CAD to USD standard normalizer (Static parity rate factor or ingested FX feed)
      const fxRate = targetCurrency === 'USD' ? 0.74 : 1.0;

      if (hideFinances) {
        results[widget.instanceId] = {
          masked: true,
          total_sales_value: '••••',
          payments_received: '••••',
          outstanding_balances: '••••',
          booking_count: row.booking_count
        };
      } else {
        results[widget.instanceId] = {
          masked: false,
          currency: targetCurrency,
          total_sales_value: Number(row.total_sales_value) * fxRate,
          payments_received: Number(row.payments_received) * fxRate,
          outstanding_balances: Number(row.outstanding_balances) * fxRate,
          booking_count: Number(row.booking_count)
        };
      }
    }
  }

  res.status(200).json({ success: true, data: results });
}
8. Backend Alert Rule Engine Worker (server/alertEvaluator.ts)
t
import { Pool } from 'pg';
import { AlertRule, AlertCondition } from '../types/dashboard';

export class AlertEvaluatorWorker {
private db: Pool;

constructor(db: Pool) {
this.db = db;
}

/**

Main Cron / Worker Execution Loop (5-minute interval)
*/
public async runEvaluationCycle(): Promise {
const client = await this.db.connect();
try {
// 1. Ingest all active alert rules across all organizations
const { rows: rules } = await client.query(SELECT  id, organization_id as "organizationId", name, module,  trip_category as "tripCategory", priority, colour, enabled, show_on_dashboard as "showOnDashboard",  show_sidebar_badge as "showSidebarBadge", email_notification as "emailNotification",  recipient_roles_or_users as "recipientRolesOrUsers", repeat_frequency as "repeatFrequency",  stop_when_resolved as "stopWhenResolved", conditions_json as "conditions" FROM alert_rules  WHERE enabled = TRUE;);

for (const rule of rules) {
awai
t this.evaluateSingleRule(client, rule);
}
} catch (error) {
console.error('[AlertEvaluatorWorker] Failed evaluation cycle:', error);
} finally {
client.release();
}
}

private async evaluateSingleRule(client: any, rule: AlertRule): Promise {
// 2. Fetch candidate operational trips matching the category scope
let tripQuery = `
SELECT
t.id, t.name, t.total_capacity, t.departure_date,
COUNT(b.id) filter (where b.status = 'CONFIRMED') as confirmed_seats,
COALESCE(SUM(b.total_amount_cad - b.amount_paid_cad), 0) as balance_due
FROM trips t
LEFT JOIN bookings b ON t.id = b.trip_id
WHERE t.organization_id = $1
`;
const params: unknown[] = [rule.organizationId];

if (rule.tripCategory !== 'All') {
  params.push(rule.tripCategory);
  tripQuery += ` AND t.category = $${params.length}`;
}
tripQuery += ` GROUP BY t.id;`;

const { rows: trips } = await client.query(tripQuery, params);

for (const trip of trips) {
  const isConditionMet = this.evaluateConditionsChain(rule.conditions, trip);

  // Check if alert is currently active in DB
  const existingAlertRes = await client.query(`
    SELECT id, status FROM active_alerts 
    WHERE rule_id = $1 AND trip_id = $2 AND status = 'ACTIVE'
    LIMIT 1;
  `, [rule.id, trip.id]);
  const existingAlert = existingAlertRes.rows[0];

  if (isConditionMet) {
    if (!existingAlert) {
      // Trigger new alert instance
      await client.query(`
        INSERT INTO active_alerts (
          organization_id, rule_id, trip_id, entity_reference, 
          current_value, threshold_value, message, status
        ) VALUES ($1, $2, $3, $4, $5, $6, $7, 'ACTIVE');
      `, [
        rule.organizationId,
        rule.id,
        trip.id,
        trip.name,
        trip.confirmed_seats,
        trip.total_capacity,
        `Alert [${rule.name}]: Condition criteria breached for trip ${trip.name}`
      ]);
    } else {
      // Update last check timestamp
      await client.query(`
        UPDATE active_alerts 
        SET last_notified_at = CURRENT_TIMESTAMP 
        WHERE id = $1;
      `, [existingAlert.id]);
    }
  } else if (existingAlert && rule.stopWhenResolved) {
    // Auto-resolve when parameter falls back into compliance
    await client.query(`
      UPDATE active_alerts 
      SET status = 'RESOLVED', resolved_at = CURRENT_TIMESTAMP 
      WHERE id = $1;
    `, [existingAlert.id]);
  }
}

}

private evaluateConditionsChain(
conditions: { logic: 'AND' | 'OR'; clauses: AlertCondition[] },
tripData: any
): boolean {
if (!conditions.clauses || conditions.clauses.length === 0) return false;

const results = conditions.clauses.map(clause => {
  let actualValue = 0;
  if (clause.field === 'seat_occupancy_percentage') {
    actualValue = tripData.total_capacity > 0 
      ? (tripData.confirmed_seats / tripData.total_capacity) * 100 
      : 0;
  } else if (clause.field === 'outstanding_balance') {
    actualValue = Number(tripData.balance_due);
  }

  const targetVal = Number(clause.value);

  switch (clause.operator) {
    case 'less_than':
      return actualValue < targetVal;
    case 'greater_than':
      return actualValue > targetVal;
    case 'equals':
      return actualValue === targetVal;
    default:
      return false;
  }
});

return conditions.logic === 'AND'
  ? results.every(Boolean)
  : results.some(Boolean)
;
}
}
````
