# DreamTour — Personal data: providers, retention and requests

Status: draft prepared by the developer, 2026-11-28. **Needs legal / privacy review before launch** (CRM §24).
Applies to: the website, the admin CRM and the server it runs on.

## 1. What we collect and why

| Data | Why | Where it is entered |
|---|---|---|
| Name, email, phone, WhatsApp | Booking, trip notices, pickup times | Booking form, registration links, contact/lead forms |
| Passenger names, ages / birth dates | Seat plan, child prices, roster | Booking form, admin |
| Pickup point, seat, attendance | Running the trip day | Admin, tour leader app |
| Allergies, mobility, meal choice | Safety and service on the trip | Booking form (optional) |
| Emergency contact | Safety on the trip | Booking form (optional) |
| Payments, refunds, receipts | Accounting and tax | Admin |
| Marketing consent (with time, source, IP) | CASL proof | Forms, admin, unsubscribe links |
| Messages sent (copy of text) | Proof of what was told to the guest | Automatic |
| Staff accounts, activity history | Security, audit | Admin |

Birth dates and other sensitive optional fields are visible only to roles with `view-customer-birthdays` / booking access.

## 2. Third-party providers and where data is processed

| Provider | What for | Personal data sent | Location | Status |
|---|---|---|---|---|
| Hostinger (server, AS47583) | Hosting of website, database, files, backups | Everything stored in the CRM | Data-centre region: **confirm in hPanel** | In use |
| Hostinger server backups | Daily backup | Copy of everything | Same provider | In use (provider-managed) |
| Email provider (SMTP) | Booking and trip emails, campaigns | Recipient email, name, message text | Depends on choice | **Not chosen yet** (mail is logged only) |
| WhatsApp Business (Meta) | Messages | Phone, message text | Meta (US/global) | Not connected (only click-to-chat links) |
| Payment provider (e.g. Stripe) | Card payments | Card data goes straight to provider | Provider | Phase 4, not connected |
| Google Fonts, cdnjs, jsDelivr, CKEditor CDN | Fonts and scripts | Visitor IP address (by the browser) | US/global | In use |
| Google Maps (embedded maps / links) | Pickup maps | Visitor IP | US/global | In use |
| Google Tag Manager / Meta pixel | Website analytics / ads (if configured in Settings) | Visitor IP, cookies | US/global | Only if IDs are set |
| Unsplash images | Placeholder photos | Visitor IP | US/global | In use on some pages |

Card numbers are never stored by DreamTour (CRM: PCI provider with hosted fields).

## 3. Retention schedule (proposal)

Nothing is deleted automatically. The office reviews once a year (January) and anonymises what is past its period. A deletion request is handled at any time via **Admin → Privacy requests**.

| Record | Keep for | Then |
|---|---|---|
| Bookings, payments, refunds, receipts, expenses, partner commissions | 6 years after the end of the tax year (CRA) | Anonymise personal details; amounts stay |
| Activity history (audit) | 6 years | Remove |
| Customer profile without bookings | 3 years after last activity | Anonymise |
| Leads / enquiries not turned into bookings | 2 years | Anonymise |
| Contact-form messages, visa enquiries | 2 years | Remove / anonymise |
| Message copies (email texts) | 2 years | Clear the text, keep date and status |
| Attendance, seat plans, day-plan changes | 2 years after the trip | Remove notes |
| Waitlist entries | 1 year after the trip | Anonymise |
| Marketing consent records | While the person can be contacted + 3 years (CASL proof) | Remove |
| Do-not-contact list | Indefinitely (it is the person's own request) | — |
| Privacy requests | 3 years after closing | Remove |
| Staff accounts | Disabled when the person leaves; removed after 1 year | — |
| Server backups | Provider's rolling period | Overwritten |

## 4. Requests from a person (access / correction / deletion)

- Public form: `/privacy-request` (linked from the Privacy Policy page). Staff can also log a request received by phone or in person.
- Deadline: **30 days** (PIPEDA). The admin list shows the due date and warns about overdue requests; a staff alert is raised.
- Steps: link the customer → **check identity** (write how) → answer → close with an outcome note. Every step is in the activity history.
  - **Access:** download a JSON copy of everything held (profile, bookings, passengers, payments, enquiries, messages, consent) and send it to the email on file.
  - **Correction:** edit the customer/booking, close with what changed.
  - **Deletion:** names, contacts, birth dates, notes, passengers' details and message texts are erased everywhere (also in the activity history). Booking references, amounts, payments and receipts stay for tax records. Not possible while a trip is still to come or money is owed.
- Permission: `manage-privacy-requests` (admin role by default; superadmin always).

## 5. Security measures (CRM §24)

HTTPS everywhere; role-based permissions; two-factor sign-in for superadmin/admin/Accountant; login rate limits; secrets encrypted (2FA keys, registration-link tokens); signed expiring links for guest pages, unsubscribe and receipts; rosters only inside the admin; server backups by the host.

## 6. Open points for the legal review

1. Confirm the Hostinger data-centre region and mention it in the Privacy Policy.
2. Choose the email provider and add it to the policy.
3. Cookie / analytics notice if Google Tag Manager or the Meta pixel are switched on.
4. Approve the retention periods above.
5. Name the privacy officer (contact for requests) in the Privacy Policy.
