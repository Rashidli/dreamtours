<?php

namespace App\Support;

/**
 * Human labels for the global settings, so the admin shows "Phone" rather than the raw
 * `phone_link` key the templates read. Unmapped keys fall back to a tidied-up key name.
 */
class SettingLabels
{
    /** Group title => [key => [label, hint]] */
    public const GROUPS = [
        'Brand' => [
            'logo' => ['Logo', 'Upload a PNG/SVG with a transparent background — it sits on the dark header and footer. Leave empty to keep the “DREAMTOUR” wordmark.'],
            'favicon' => ['Favicon', 'The small icon in the browser tab. A square PNG, SVG or ICO — 512×512 works best.'],
        ],
        'Company' => [
            'site_name' => ['Site name', null],
            'copyright' => ['Copyright text', 'Shown at the very bottom of the footer.'],
            'footer_description' => ['Footer description', 'The short line under the logo.'],
            'motto' => ['Motto', 'Shown above the footer on every page. Text after the dash (—) is set in the brand colour.'],
            'footer_show_destinations' => ['Footer: Destinations block', 'Hide the Destinations column in the footer without losing it.'],
        ],
        'Contact' => [
            'phone' => ['Phone', 'Type it exactly as it should appear on the site.'],
            'phone_link' => ['Phone link', 'For click-to-call, no spaces: +14167266393'],
            'whatsapp' => ['WhatsApp number', 'Digits only.'],
            'email' => ['Email', null],
            'notification_email' => ['Notification email', 'New bookings, call-back, contact and private-tour requests are emailed here. Separate several addresses with commas.'],
            'visa_email' => ['Visa email', 'Visa enquiries are sent to this address.'],
            'photos_email' => ['Photos email', 'Where visitors send their gallery photos.'],
            'address' => ['Address', null],
            'working_hours' => ['Working hours', null],
            'map_embed' => ['Map embed', 'Google Maps embed code or links.'],
        ],
        'Staff alerts' => [
            'alert_almost_full_seats' => ['“Almost full” at (seats left)', 'Alert staff when a departure has this many seats or fewer left.'],
            'alert_balance_due_days' => ['Balance due alert (days ahead)', 'Alert when an unpaid balance is due within this many days.'],
            'alert_upcoming_tour_days' => ['Upcoming tour alert (days ahead)', 'Alert about departures leaving within this many days.'],
        ],
        'Booking & payments' => [
            'default_deposit_percent' => ['Default deposit (%)', 'Deposit asked when a tour has no per-person deposit. 100 = full price at booking; 50 = half now, the rest by the balance due date.'],
            'balance_due_days' => ['Balance due (days before departure)', 'Default for every tour; a tour can set its own. Bookings made later than this are due the day they are made.'],
            'payment_instructions' => ['Payment instructions', 'Shown on the booking page and in the confirmation email — e.g. the Interac e-Transfer address.'],
            'price_tax_note' => ['Price tax note', 'Shown after the prices of tours whose taxes are added on top, e.g. “+ TAX”. Tours set to “Taxes included in the price” never show it. Leave empty to hide everywhere.'],
            'whatsapp_label' => ['WhatsApp button text', 'Text on the floating WhatsApp button, e.g. “Chat with Jenn on WhatsApp”.'],
        ],
        'Invoice' => [
            'invoice_title' => ['Document title', 'Printed at the top right, e.g. INVOICE or TAX INVOICE.'],
            'invoice_business_name' => ['Business name', 'The legal name that issues the invoice.'],
            'invoice_address' => ['Business address', 'Leave empty to use the Contact address.'],
            'invoice_tax_number' => ['GST/HST number', 'Leave empty to leave the line out.'],
            'invoice_intro' => ['Text above the charges', 'Optional.'],
            'invoice_payment_instructions' => ['How to pay', 'Leave empty to use the Payment instructions above. Printed only when there is a balance to pay.'],
            'invoice_footer' => ['Footer text', null],
            'invoice_show_passengers' => ['List the passengers', null],
            'invoice_show_payments' => ['List the payments received', null],
        ],
        'Analytics & cookies' => [
            'google_analytics_id' => ['Google Analytics ID', 'e.g. G-XXXXXXX. Loaded only for visitors who accept analytics cookies. Leave empty for none.'],
            'google_tag_manager_id' => ['Google Tag Manager ID', 'e.g. GTM-XXXXXXX. Loaded only with analytics consent.'],
            'meta_pixel_id' => ['Meta (Facebook) Pixel ID', 'Loaded only for visitors who accept marketing cookies.'],
        ],
        'Navigation buttons' => [
            'header_tours_url' => ['Header: tours link', null],
            'header_book_url' => ['Header: book link', null],
        ],
    ];

    /** Multi-line fields render as a textarea. */
    public const LONG = ['footer_description', 'map_embed', 'address', 'payment_instructions', 'invoice_address', 'invoice_intro', 'invoice_payment_instructions', 'invoice_footer'];

    /** On/off switches, stored as "1" / "0". */
    public const TOGGLES = ['footer_show_destinations', 'invoice_show_passengers', 'invoice_show_payments'];

    /** Fields that accept a file upload as well as a pasted URL. */
    public const MEDIA = ['logo', 'favicon'];

    /** Media fields stored byte-for-byte instead of going through the WebP pipeline. */
    public const MEDIA_RAW = ['favicon'];

    public static function label(string $key): string
    {
        foreach (self::GROUPS as $keys) {
            if (isset($keys[$key])) {
                return $keys[$key][0];
            }
        }

        return ucfirst(str_replace('_', ' ', $key));
    }

    public static function hint(string $key): ?string
    {
        foreach (self::GROUPS as $keys) {
            if (isset($keys[$key])) {
                return $keys[$key][1];
            }
        }

        return null;
    }

    /** Group title => settings, with anything unmapped collected at the end. */
    public static function group($settings): array
    {
        $grouped = [];
        $mapped = [];

        foreach (self::GROUPS as $title => $keys) {
            foreach (array_keys($keys) as $key) {
                if ($setting = $settings->firstWhere('key', $key)) {
                    $grouped[$title][] = $setting;
                    $mapped[] = $key;
                }
            }
        }

        foreach ($settings as $setting) {
            if (! in_array($setting->key, $mapped, true)) {
                $grouped['Other'][] = $setting;
            }
        }

        return $grouped;
    }
}
