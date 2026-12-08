# SPRINT 1 AND 2 — DreamTour website and CRM changes

**Date:** 8 December 2026

Developer handoff for dreamtourpa.com. The note numbers refer to DreamTour's original list (see `docs/Sprint-1-and-2-changes.md`). Use the checks to verify each change in the website or admin panel.

Contents: 1. Public website and trip publishing · 2. Booking and email · 3. Customer records · 4. Payments and reports · 5. Trip operations · 6. Partners · 7. Marketing · 8. Access and recovery

---

## 1. Public website and trip publishing

### Move a completed trip to Draft — Note 1
In the trip editor, add an option to move a trip to Draft automatically after its final travel date. When enabled, remove that departure from public booking and keep its bookings, passenger list and accounts available to staff.

**Check:** Enable it for one departure and leave it off for another. After the end date, only the first changes to Draft. A multi-day trip stays published through its last day.

### Shorten homepage reviews — Note 2
Show a short preview of each long review. Add "Read more" to open the full text of that review. A short review can appear in full.

### Correct the social media icons — Note 3
Use each platform's recognizable logo for its link. Check on desktop and mobile that each icon opens the matching DreamTour profile.

### Keep the image filename used for SEO — Note 4
Keep the descriptive filename DreamTour assigns when uploading or naming an image. Use that filename for the public image and when someone downloads it.

**Check:** Upload `elora-christmas-village.jpg`, publish the image and download it. The downloaded filename should still be `elora-christmas-village.jpg`.

### Fix the phone and tablet layout — Note 5
The page can shrink and shift sideways when the screen size or zoom changes. Keep text, buttons and forms readable and within the screen as the layout adjusts. Preserve normal browser zoom.

**Check:** Open a tour and its booking form on a phone and a tablet. Rotate the device and zoom in and out. The form stays usable and the page returns to a stable layout at normal zoom.

### Show a trip discount — Note 19
In the trip editor, let staff enter a sale price and choose whether to display the discount publicly. When shown, cross out the original price and display the sale price beside it. The booking total must use the active sale price.

---

## 2. Booking form and registration emails

### Rules for submitting the form — Notes 6, 9, 10, 14

| Field or action | Expected behaviour |
|---|---|
| Required agreements | Keep Submit hidden until the customer accepts every required agreement. If an agreement is unchecked, hide Submit again. Also enforce this rule when the system receives the form. |
| Passenger phone numbers | Require a phone number for at least one person in the booking. Offer a separate optional phone field for each additional passenger. |
| Children | A booking that includes a child must also include at least one adult passenger. Recheck the passenger list if the customer removes the adult. |
| Emergency contact | Ask for the name and phone number of a different person. Reject the registering customer's own number even if it is entered with different spacing, punctuation or a country code. Explain which field to correct. |

**Check:** Try a child-only booking, a booking without a passenger phone, and a booking using the customer's own emergency number. Each shows a clear correction. One adult and one child can submit with one passenger phone, a different emergency contact and every required agreement accepted.

### Send the right notification at each stage — Notes 7, 13, 17

| When this happens | What the system should do |
|---|---|
| A trip request arrives | Notify DreamTour that a new request has arrived. Send the request email from noreply@dreamtourpa.com and identify the request and trip so staff can open the right record. Confirm the staff inbox to use. |
| Registration succeeds | Email the person who registered. Identify the trip, travel date and registration reference. Use wording that reflects the actual booking and payment status. |
| Registration fails after contact details are available | Notify staff and create or update a follow-up lead. Save the contact details already entered, the trip and the point of failure when available. Keep the attempt marked incomplete. |

**Check:** Submit a request and complete its registration. Verify the staff alert and the customer confirmation in their respective inboxes. Separately, interrupt a registration after contact capture. Staff should see the incomplete attempt without a completed booking or a success email.

---

## 3. Customer records and duplicate requests

### Show repeat activity under the correct customer — Notes 11, 12, 16, 34
Keep a customer's identity separate from their requests and bookings. Staff need to see a repeat request for the same trip and recognize a returning customer who books more than one trip.

| Example | What staff should see in the CRM |
|---|---|
| A customer sends two separate requests for the same trip. | Show both requests on the same customer record. Flag the possible duplicate and show each request's date and status so staff can review it. |
| A known customer books two different trips or destinations. | Show one customer profile with both bookings. Each entry identifies the trip, date and location. A second trip should not create a second customer or a new-person lead. |
| One customer books more than one seat on a departure. | Show the person who made the booking, the passengers and their seats on the same departure. Staff can distinguish a multi-seat booking from two separately submitted requests. |
| A new submission has a different name but matches an existing phone number or email. | Flag a possible match. Show both records for review and keep them separate until an authorized user confirms they belong to the same person. A shared family phone alone is insufficient. |
| An authorized user confirms a match. | Combine the records and retain their requests, bookings and attribution history. If staff decide that two people are different, keep both profiles. |

**Check:** Book two trips for the same known person. Both should open from one profile. Then submit a different name with the same phone number. It should appear for review without changing the first customer's record.

> *Owner's note:* Duplicat canbe me merged *(duplicates can be merged)*

### Import customers from WhatsApp, Excel and Word — Note 28
Let staff import contact details from a WhatsApp contact export, an Excel list or a Word list. Create customer records from valid new entries. Apply the same matching rules to imported contacts and show which entries were added, already existed or need review.

**Check:** Import a small list from each source, including a new number and an existing one. Import it again. Existing customers should retain their history without creating duplicate profiles. Importing a contact must preserve their marketing subscription status.

---

## 4. Payments, invoices and financial reports

### Apply the payment rule at checkout — Notes 8, 15

| When the customer books | Payment choices |
|---|---|
| More than 7 days before departure | Offer a 50% deposit or full payment. Show the amount due now and the balance due 7 days before departure. |
| 7 days or fewer before departure | Request full payment at checkout. For an existing unpaid or partly paid booking, request only the outstanding balance. |

### Schedule balance reminders — Notes 8, 27
Let staff choose when reminders go out, for example 14 days and 7 days before departure. The seven-day balance deadline still applies. At send time, check the current balance and skip customers who have paid in full.

**Check:** For a $100 booking with $50 already paid, the reminder requests $50. If the customer pays before the next reminder, that reminder is skipped.

### Update the invoice template — Note 18
Match the invoice generated by the system to the sample DreamTour will email. Give authorized staff a way to edit the template's structure for future invoices. Check a newly generated invoice against the sample and confirm that editing the template preserves previously issued invoices.

### Track expenses and earnings per trip — Notes 20, 46
Let staff enter each expense against a specific departure, including coach hire, leader pay and admissions. Show trip sales, payments received, outstanding balances, total expenses and the amount left after expenses. Label these amounts separately.

**Check:** For a test trip with $3,000 in sales, $2,500 collected and $1,800 in expenses, show $500 outstanding and $1,200 in sales less expenses. Expenses on a second trip must stay with that trip.

### Make the dashboard easier to use — Notes 21, 22, 46
Show what staff need to act on. Suggested starting figures are new requests, upcoming trips, seats remaining and balances due. Let staff open the matching records from a figure. Add charts and graphs for statistics and accounts, such as sales and expenses by trip. Chart totals must match the underlying records for the same selection.

> Document 21 is referenced for additional financial metrics. Confirm those metrics and their definitions with DreamTour before finalizing the reports.

---

## 5. Trip capacity and trip-day operations

### Add complimentary seats and open a second bus — Notes 23, 36
Let staff mark a passenger's seat as complimentary. It uses one seat on the assigned bus, appears on the passenger list and carries a zero fare. Track each bus's capacity separately. When Bus 1 fills, staff can open Bus 2 for the same departure and show its available seats to customers.

**Check:** Start with two seats left on Bus 1. Add one complimentary passenger and one paid passenger. Bus 1 now shows full. Open Bus 2 and book a seat. Only Bus 2's availability changes.

### Hold seats until a deadline — Note 24
Let staff reserve a seat for a named customer and set an expiry date and time. Notify the customer of the deadline and how to confirm or send payment evidence. Count the seat as held. If the deadline passes with no qualifying response, expire the hold and make the seat available again.

**Check:** Create two holds. Let the first expire and verify that its seat reopens. Submit a payment screenshot for the second before expiry. Staff should see when it arrived and whether payment has been verified.

> **Confirm with DreamTour:** If a customer confirms or submits a screenshot before expiry, when does the hold become a booking, and how long should it remain reserved while staff review it?

### Identify the responsible people — Notes 25, 26
On the booking or trip record, identify the manager who made the sale and the person who approved it. Show both names when they differ. Assign a driver and bus leader to the departure. On a multi-bus trip, make it clear which crew belongs to each bus.

### Notify people of trip changes — Note 37
Notify the assigned bus leader when an itinerary, departure time or delay changes. Let the leader notify everyone on the affected trip or alert the Super Admin. Allow the Super Admin to send the trip-wide update as well.

**Check:** Change the departure time for one trip. Its leader receives the change, and the passenger notice reaches the people on that trip.

### Keep boarding available offline — Note 38
Once the bus leader has loaded the assigned passenger list, keep it usable if the connection drops. Save boarding changes on the device, even if the leader closes and reopens the list. Sync them when the connection returns. Show what is waiting to sync and flag conflicting edits for review.

**Check:** Load a list, go offline, mark two passengers boarded and reopen the list. Reconnect and verify that both changes appear once in the online manifest.

---

## 6. Partner referrals, bonuses and payouts

### Keep partner customers and links separate — Note 40
A partner with lead, customer or booking permissions can manage only records attributed to that partner. Registration links the partner creates and sends must identify that partner internally and credit incoming requests and bookings to them. Super Admin search by partner name must find the partner and their linked activity.

**Check:** Create a registration link as Partner A and submit it as a customer. Partner A and the Super Admin can find the resulting record. Partner B cannot see or open it. Only an authorized admin can reassign ownership, with the old and new owner recorded.

### Set individual bonuses and promotions — Note 39
Let staff create, edit, copy, remove and assign bonus rules per partner. Support rewards based on sales or trip price. A trip promotion can be restricted to the trip the partner sold or apply to another eligible trip the partner chooses. Retain the rule used for previously earned commissions.

### Add tiered sales bonuses — Note 39
Let staff set passenger-count thresholds and the extra amount earned per sale. DreamTour's example is an extra CAD $2 per sale after 10 passengers and CAD $3 after 15. Store these as editable values for each partner.

> **Confirm with DreamTour:** Define which sales count, when the count resets, whether the threshold sale earns the higher rate, and whether a higher tier applies to earlier sales or only to later ones. Test sales 10, 11, 15 and 16 against the agreed rule.

### Record and pay commissions once — Note 40

| Record | Required details or behaviour |
|---|---|
| Commission entry | Show the partner, linked booking, exact rate and rule version, quantity, amount and status. Support Pending, Eligible, Approved, Paid and Reversed. |
| Payout | An authorized admin can mark the commission Paid and attach proof. Record the payout date, payment method and reference. |
| Duplicate payment | Once paid, the same commission cannot be paid again. Repeating the action must preserve one payout and its evidence. |

**Check:** Use one booking to generate a commission, change the partner's rate, then pay the original entry. Its original rate and amount remain visible and a second payout is blocked.

---

## 7. Marketing campaigns and lead sources

### Build separate landing pages for ads — Notes 29, 42, 45
Give staff a page builder to create, edit and publish as many independent landing pages as needed for Google Ads, Facebook/Meta and other social campaigns. Each page needs its own URL and form or call to action. Staff must be able to change one campaign's page without changing another.

**Check:** Publish a Google campaign page and a Facebook campaign page for the same tour. Edit one. Both URLs still work, and the second page keeps its own content.

### Create email, WhatsApp and SMS campaigns — Notes 29, 42, 45
Let staff create and adjust campaigns separately for each channel. Use the format appropriate to the channel, such as email subject and body, WhatsApp message or template, and SMS text. Staff should be able to select the audience and see what recipients will receive.

### Show campaign delivery statistics — Note 45
For each campaign and channel, show how many messages were sent, delivered and failed. Show other available measures, such as clicks or reads, where supported. Label unavailable measures clearly so staff can distinguish missing data from a count of zero.

**Check:** Send a test campaign to a small list. A message that was sent but has no delivery confirmation must not be counted as delivered.

### Track where leads came from — Note 35
Save the source and, when available, the campaign with each genuine lead. Distinguish Google Ads, social campaigns and organic traffic. Record the originating social platform when known. Keep the source attached to the lead when a booking is made. Use "Unknown" when there is no reliable source.

**Check:** Open the same tour from a tagged Google ad and a tagged Facebook ad. Submit a different test lead from each. The CRM and source report should show the correct channel and campaign for each lead.

### Let visitors subscribe and unsubscribe — Notes 32, 33
Add a newsletter sign-up to the homepage, Visa page and About Us page. Include a working unsubscribe link in marketing emails. Save the preference and exclude that address from future email campaigns. Continue sending the booking and payment messages needed for an existing trip.

**Check:** Subscribe from the Visa page, receive a test marketing email and unsubscribe. The address is skipped in the next marketing send.

> DreamTour references documents 19 and 20 for further marketing details. The campaign requirements above are the ones specified in the sprint notes.

---

## 8. Access, registration security and recovery

### Limit regional managers to their assignments — Note 44
For the future Regional Manager role, let the Super Admin assign a region or location and the specific tours the manager handles. Give the manager access to the trips and leads within those assignments. Two managers can work in the same city and manage different tours.

**Check:** Assign two managers different tours in the same city. Each can open their assigned tours and related leads. Searching for the other tour or opening its link must still respect the assignment.

### Protect registration links — Note 41
Use a random, hard-to-guess token or a securely signed token. Validate it on the server and require HTTPS. Keep names, phone numbers, emails and other customer details out of the URL. Use single-use links for individual registrations when appropriate and mark them used only after a successful submission.

**Check:** An expired link displays exactly "This registration link has expired. Request a new link." An invalid link must not reveal customer details. An individual link configured for one submission cannot complete a second registration.

### Block spam on requests and registrations — Notes 30, 31, 41
Protect both public forms with submission rate limits, duplicate checks and abuse logging. Add a CAPTCHA or other bot challenge when needed, and support optional email or phone verification. Preserve genuine repeat requests for staff review.

**Check:** A normal customer can finish the form. Repeated automated submissions are limited and logged without filling the leads list with duplicates.

### Protect admin access and log changes — Notes 31, 40, 43
Require authenticated access to the admin panel and enforce role permissions on the server. Log actions across all roles for Super Admin review. For changes and deletions, record who acted, when, the affected record and the previous and new values where applicable.

**Check:** Have a partner edit a lead's name and phone number, then delete the lead where permitted. The Super Admin can identify the partner, see the old values and recover the record.

### Back up the data and verify recovery — Notes 31, 43
Keep recoverable backups of the website and CRM data. Give the Super Admin a way to recover lost records, including information changed or deleted by a user.

**Check:** Restore a backup in a test environment. Open a recovered customer record and verify that its bookings and history are still linked.
