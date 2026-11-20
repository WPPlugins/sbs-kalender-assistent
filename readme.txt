=== SBS Kalender Assistent ===
Contributors: sturmbusinesssolutions
Tags: appointments, booking, calendar, scheduling
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.2.18
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Free appointment booking for WordPress with monthly, weekly, and daily calendar views.

== Description ==

SBS Kalender Assistent lets visitors book available appointments directly on your WordPress site. An SBS account is not required.

* Monthly, weekly, and daily views with available and booked time slots.
* Bookings with configurable appointment lengths.
* Booking hours, configurable departments, staff assignments, and staff absences.
* Phone calls, video calls, WhatsApp voice or video calls, and in-person requests.
* Email notifications to assigned staff with a configured email address.
* A booking attempt limit per IP address.
* Optional chat booking with the separately available SBS KI Business Assistant.

Booking details are stored in your WordPress database. The public calendar displays availability only. The scheduled cleanup removes records after 30 days from the appointment end or cancellation.

== Installation ==

1. Install and activate the plugin in WordPress.
2. Select a published privacy policy under Settings > Privacy.
3. Open SBS Kalender to add staff and business hours, then enable bookable hours. With a compatible Business Assistant active, find the calendar under Business Assistant > Terminkalender.
4. Add the shortcode [sbskaas_calendar] to your booking page.
5. Make a test booking and verify staff email delivery.

== Frequently Asked Questions ==

= Do I need the SBS KI Business Assistant? =

The calendar works independently with a booking form. The optional Business Assistant can also guide visitors through booking in chat.

= Does the plugin start video or WhatsApp calls? =

Your staff send the video meeting invitation or start the call at the scheduled time. The calendar collects the chosen appointment type and relevant contact details. WhatsApp bookings require explicit consent to contact the visitor for that appointment.

= How are emails sent? =

The plugin uses the WordPress mail function. Delivery depends on your site's mail configuration.

== Changelog ==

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
