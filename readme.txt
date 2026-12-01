=== SBS Kalender Assistent ===
Contributors: sturmbusinesssolutions
Tags: appointments, booking, calendar, scheduling
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.1.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Free appointment booking for WordPress with monthly, weekly, and daily calendar views.

== Description ==

SBS Kalender Assistent lets visitors book available appointments directly on your WordPress site. An SBS account is not required.

* Monthly, weekly, and daily views with available and booked time slots.
* Bookings with configurable appointment lengths.
* Booking hours, configurable departments, staff assignments, and staff absences.
* Public holidays for Austria, Germany and Switzerland, with country/region selection and visible booking blocks.
* Additional closure dates and optional Team Assistant leave/sickness assignments.
* English interface and bundled German translations, including formal German (Sie).
* Define your own appointment categories, with one entry per line and your own wording.
* Select which appointment types visitors can book and customize their labels.
* Set a provider location, full address, and optional directions for in-person appointments.
* Phone calls, video calls, WhatsApp voice or video calls, and in-person appointments.
* Email notifications to assigned staff with a configured email address.
* A booking attempt limit per IP address.
* Optional customer email reminders with an unchecked opt-in checkbox and configurable timing.
* Optional chat booking with the separately available SBS KI Business Assistant.

Reminder emails are sent only when a visitor explicitly requests them during booking. The default timing is 24 hours before the appointment and can be set from 1 to 168 hours in the dashboard. An email address is required for an opted-in reminder. Short-notice appointments can still be booked without a reminder. Existing bookings are not enrolled automatically.

Booking details are stored in your WordPress database. The public calendar displays availability only. The scheduled cleanup removes records after 30 days from the appointment end or cancellation.

Suitable for appointment scheduling in massage studios, hair salons, therapy practices, medical practices, trades, and other small businesses.

== External services and privacy ==

Google Calendar integration is undergoing Google's verification and is technically unavailable in this public release. The plugin does not establish Google connections, request Google permissions, or retrieve or transfer Google Calendar data. A test-mode label does not enable this feature.

If updating from a private Google test build, employees with stored test connections remain unavailable until the administrator removes the local test connection in the dashboard. This stops bookings without a current availability check. Existing Google events remain; revoke the app permission separately in your Google account if required.

Holiday data is bundled locally and covers 2026–2040. Municipality-specific exceptions and business closures must be added manually. Holiday rules may change and should be reviewed before use. Staff sickness information is used only for availability; no documents or diagnoses are read or disclosed in the public calendar to visitors.

== Installation ==

1. Install and activate the plugin in WordPress.
2. Select a published privacy policy under Settings > Privacy.
3. Open SBS Kalender to add staff and business hours, then enable bookable hours. With a compatible Business Assistant active, find the calendar under Business Assistant > Terminkalender.
4. Select your country/region for public holidays and add municipal or business closure dates.
5. Under Appointment types and location, select the offered types and enter the provider address for in-person appointments.
6. Add the shortcode [sbskaas_calendar] to your booking page.
7. Set the optional reminder lead time in the calendar dashboard.
8. Make a test booking and verify staff and opted-in customer reminder email delivery.

== Frequently Asked Questions ==

= Do I need the SBS KI Business Assistant? =

The calendar works independently with a booking form. The optional Business Assistant can also guide visitors through booking in chat.

= Does the plugin start video or WhatsApp calls? =

Your staff send the video meeting invitation or start the call at the scheduled time. The calendar collects the chosen appointment type and relevant contact details. WhatsApp bookings require explicit consent to contact the visitor for that appointment.

= How are emails sent? =

The plugin uses the WordPress mail function. Delivery depends on your site's mail configuration.

= Can I offer only in-person appointments? =

Yes. Enable only the in-person appointment type in the calendar dashboard. You can customize its label and enter the provider name, address, and optional directions. Visitors see the location during booking and in the on-screen confirmation. Assigned staff receive the location in their notification email. Without a provider address, in-person requests keep the callback workflow to arrange the location.

= How do optional email reminders work? =

Visitors must actively select the unchecked reminder checkbox or explicitly agree in calendar chat. Only then are their reminder email address, consent time, scheduled reminder time, and sending status saved. Cancellation removes the reminder address and stops pending reminders. Reminder data is deleted with the booking according to the 30-day retention period.

The reminder worker checks due reminders every five minutes through WP-Cron. WordPress normally triggers WP-Cron on page visits. Configure a regular server cron invocation for timely reminders on low-traffic sites. Emails use wp_mail(), so delivery depends on the site's mail configuration. Failed mail submissions are retried up to three times, 15 minutes apart, while the appointment is still in the future. A sending operation interrupted with unknown delivery status is not retried automatically, to avoid duplicates. Its status is shown in the dashboard.

= Is Google Calendar synchronization available? =

No. Google verification is pending. This public release technically disables Google authorization and synchronization. Normal calendar bookings and local holiday handling work independently.

= Which holidays are included? =

Select Austria, Germany or Switzerland and the relevant region in the dashboard. Included holidays are marked in all calendar views and cannot be booked. Bundled data covers 2026–2040. Add municipality-specific exceptions and business closure dates manually. Review the dates before using them; regional rules can change. Outside the bundled date range, bookings are blocked while holiday protection is enabled.

= Which languages are included? =

The source interface is English. German translations using the formal “Sie” address are bundled for de_DE and de_DE_formal. WordPress selects the language according to the website or administrator language setting. Custom category names, employee names and other administrator-entered text remain as entered. Holiday names and region names follow the bundled local holiday dataset.

== Changelog ==

= 1.1.4 =
* Add locally bundled AT/DE/CH public holidays (2026–2040), regional selection, frontend labels and booking blocks.
* Add custom closure dates and optional Team Assistant approved leave and sick leave checks.
* Keep Google integration technically unavailable while Google verification is pending; disable earlier test-build synchronization.
* Add gettext localization for the interface, booking messages and emails; bundle German and formal German PO/MO files and English language files.

= 1.0.3 =
* Admin-defined appointment categories are used in both the public booking form and chat booking.
* Existing bookings retain their original category; default categories remain until customized.

= 1.0.2 =
* Sanitize submitted appointment settings recursively while preserving address line breaks.
* Remove internal staff-permissions notes from the production package.

= 1.0.1 =
* Prepare the booking table identifier in the staff booking overview with the %i placeholder.

= 1.0.0 =
* Add voluntary email reminders with explicit per-booking opt-in in the public form and calendar chat.
* Configure reminder timing from 1 to 168 hours before the appointment (default: 24 hours).
* Track reminder status, prevent duplicate processing, and clear reminder data on cancellation.
* Preserve existing booking data and settings during the reminder schema upgrade.


= 0.2.20 =
* Configure enabled appointment types and their display labels.
* Add a provider location and directions for in-person bookings.
* Apply enabled types to the booking form, chat prompts, and booking validation.

= 0.2.19 =
* Add staff permissions for viewing and managing calendar bookings.


= 0.2.18 =
* Remove the developer credit from the public calendar.

= 0.2.17 =
* Align the package directory with the WordPress.org slug.

= 0.2.16 =
* Configure appointment lengths and department names in the calendar dashboard.

= 0.2.15 =
* Preserve department and staff selections when handing a booking to a compatible Business Assistant Connector.

= 0.2.14 =
* Add department and staff filters to appointment booking.

= 0.2.13 =
* Added a distinct calendar prefix and migration for pre-release installations.
 
= 0.2.12 =
* Matched the text domain to the WordPress.org slug.
 
= 0.2.11 =
* Documented the tested WordPress version.

= 0.2.10 =
* Updated output escaping, form handling, and SQL identifier preparation.
* Translated the directory readme into English.

= 0.2.9 =
* Directory edition with GPL license and documentation.

== Upgrade Notice ==

= 1.1.4 =
Adds DACH public holidays, staff absence handling and bundled German language files. Google synchronization is unavailable pending verification. Private test-build users should keep the Google-enabled test build on their review site.
