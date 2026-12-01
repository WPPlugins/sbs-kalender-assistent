<?php
if (!defined('ABSPATH')) exit;

final class SBSKAAS_Public {
    const ROUTE = 'sbs-kalender-assistent/v1';

    static function routes() {
        register_rest_route(self::ROUTE, '/slots', [
            'methods'=>'GET', 'permission_callback'=>'__return_true', 'callback'=>[__CLASS__, 'slots'],
        ]);
        register_rest_route(self::ROUTE, '/book', [
            'methods'=>'POST', 'permission_callback'=>'__return_true', 'callback'=>[__CLASS__, 'book'],
        ]);
    }

    static function slots(WP_REST_Request $request) {
        $today = new DateTimeImmutable('today', wp_timezone());
        $value = $request->get_param('date');
        $date = is_string($value) ? SBSKAAS_Kalender::date($value) : null;
        $duration = absint($request->get_param('duration'));
        $department = sanitize_key($request->get_param('department') ?? '');
        $employee = sanitize_key($request->get_param('employee') ?? '');
        if (!$date || $date < $today || $date > $today->modify('+365 days') || !in_array($duration, SBSKAAS_Kalender::durations(), true)) {
            return new WP_Error('calendar_date', __('Please select a valid date and duration.', 'sbs-kalender-assistent'), ['status'=>400]);
        }
        $settings = SBSKAAS_Kalender::settings();
        $days = $request->get_param('days');
        if ($days === null) {
            $data = array_values(SBSKAAS_Kalender::choices($date, 1, $settings, '', false, $duration, true, $department, $employee));
        } else {
            $days = min(31, max(1, absint($days)));
            $last = $today->modify('+365 days');
            $data = [];
            for ($offset = 0; $offset < $days; $offset++) {
                $day = $date->modify("+$offset days");
                if ($day > $last) break;
                $data[$day->format('Y-m-d')] = array_values(
                    SBSKAAS_Kalender::choices($day, 1, $settings, '', false, $duration, true, $department, $employee)
                );
            }
        }
        if ($days !== null) {
            $data['_holidays'] = [];
            for ($offset=0;$offset<$days;$offset++) {
                $key=$date->modify("+$offset days")->format('Y-m-d');
                $label=SBSKAAS_Availability::holiday($key);
                if ($label) $data['_holidays'][$key]=$label;
            }
        }
        $response = rest_ensure_response($data);
        $response->header('Cache-Control', 'no-store');
        return $response;
    }

    static function book(WP_REST_Request $request) {
        if (!get_privacy_policy_url()) return new WP_Error('calendar_closed', __('Online booking is currently unavailable.', 'sbs-kalender-assistent'), ['status'=>403]);
        $name = sanitize_text_field($request->get_param('name'));
        $reason = SBSKAAS_Kalender::reason(sanitize_text_field($request->get_param('reason')));
        $type = SBSKAAS_Kalender::appointment_type(sanitize_text_field($request->get_param('appointment_type')));
        $contact = SBSKAAS_Kalender::contact($type, sanitize_text_field($request->get_param('contact')));
        $offer = sanitize_text_field($request->get_param('offer'));
        $start = absint($request->get_param('start'));
        $duration = absint($request->get_param('duration'));
        $department = sanitize_key($request->get_param('department') ?? '');
        $employee = sanitize_key($request->get_param('employee') ?? '');
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120 || $reason === null || !$type || !$contact
            || !wp_is_uuid($offer, 4) || !in_array($duration, SBSKAAS_Kalender::durations(), true)) {
            return new WP_Error('calendar_input', __('Please check your name, appointment reason, appointment type and contact details.', 'sbs-kalender-assistent'), ['status'=>400]);
        }
        if (SBSKAAS_Kalender::is_whatsapp($type) && $request->get_param('whatsapp_consent') !== true) {
            return new WP_Error('calendar_whatsapp_consent', __('Please agree to contact via WhatsApp for this appointment.', 'sbs-kalender-assistent'), ['status'=>400]);
        }
        global $wpdb;
        $table = SBSKAAS_Kalender::table();
        $previous = $wpdb->get_var($wpdb->prepare(
            "SELECT appointment_type FROM %i WHERE offer=%s AND starts=%d AND ends=%d AND cancelled=0",
            $table, $offer, $start, $start + $duration * 60
        ));
        if ($previous !== null) return ['message'=>SBSKAAS_Kalender::confirmation($previous ?: $type, SBSKAAS_Kalender::label($start))];
        $choice = SBSKAAS_Kalender::public_choice($start, $duration, $department, $employee);
        if ($choice) {
            $choice['offer'] = $offer;
            $status = SBSKAAS_Kalender::book($choice, $name, $reason, $type, $contact, [
                'opt_in'=>$request->get_param('reminder_opt_in') === true,
                'email'=>sanitize_text_field($request->get_param('reminder_email') ?? ''),
                'hours'=>$request->get_param('reminder_hours') ?? SBSKAAS_Reminders::hours(),
            ]);
            if ($status === 'ok') return ['message'=>SBSKAAS_Kalender::confirmation($type, SBSKAAS_Kalender::label($start))];
            if ($status === 'reminder_invalid') return new WP_Error('calendar_reminder', __('Please check your reminder email address. The reminder time must still be in the future. You can also book without a reminder.', 'sbs-kalender-assistent'), ['status'=>400]);
            if ($status === 'limited') return new WP_Error('calendar_limit', __('You have already made three booking attempts in the last hour. Please try again later.', 'sbs-kalender-assistent'), ['status'=>429]);
            if ($status === 'retry') return new WP_Error('calendar_retry', __('Booking is currently unavailable. Please try again.', 'sbs-kalender-assistent'), ['status'=>503]);
        }
        return new WP_Error('calendar_busy', __('This appointment is no longer available. Please choose another appointment.', 'sbs-kalender-assistent'), ['status'=>409]);
    }

    static function shortcode() {
        wp_enqueue_script('sbs-kalender-assistent-public', plugin_dir_url(__FILE__) . 'public-calendar.js', [], '1.1.4', true);
        wp_enqueue_style('sbs-kalender-assistent-public', plugin_dir_url(__FILE__) . 'public-calendar.css', [], '1.1.4');

        wp_localize_script('sbs-kalender-assistent-public', 'sbsCalendarMessages', [
            'locale'=>str_replace('_', '-', preg_replace('/_formal$/', '', determine_locale())),
            'Die Buchung konnte nicht bestätigt werden. Bitte versuchen Sie es erneut.'=>__('The booking could not be confirmed. Please try again.', 'sbs-kalender-assistent'),
            'Der gewählte Termin wurde an den Business Assistant übergeben.'=>__('The selected appointment has been passed to Business Assistant.', 'sbs-kalender-assistent'),
            'Bitte wählen Sie ein Datum im verfügbaren Zeitraum.'=>__('Please select a date within the available range.', 'sbs-kalender-assistent'),
            'Die Verfügbarkeit konnte nicht geladen werden.'=>__('Availability could not be loaded.', 'sbs-kalender-assistent'),
            'Die Buchung konnte nicht bestätigt werden.'=>__('The booking could not be confirmed.', 'sbs-kalender-assistent'),
            'WhatsApp-Nummer mit Ländervorwahl'=>__('WhatsApp number including country code', 'sbs-kalender-assistent'),
            'Verfügbarkeit wird geladen …'=>__('Loading availability …', 'sbs-kalender-assistent'),
            'Termin verbindlich buchen'=>__('Confirm booking', 'sbs-kalender-assistent'),
            ' · Keine Buchung möglich'=>__(' · Booking unavailable', 'sbs-kalender-assistent'),
            'Vor-Ort-Termin anfragen'=>__('Request in-person appointment', 'sbs-kalender-assistent'),
            'keine Zeitfenster'=>__('no time slots', 'sbs-kalender-assistent'),
            'Keine Zeitfenster'=>__('No time slots', 'sbs-kalender-assistent'),
            'E-Mail-Adresse'=>__('Email address', 'sbs-kalender-assistent'),
            'Telefonnummer'=>__('Phone number', 'sbs-kalender-assistent'),
            ' · Belegt'=>__(' · Booked', 'sbs-kalender-assistent'),
            ' · Frei'=>__(' · Available', 'sbs-kalender-assistent'),
            'Belegt'=>__('Booked', 'sbs-kalender-assistent'),
            ' frei'=>__(' available', 'sbs-kalender-assistent'),
            'Mo'=>__('Mon', 'sbs-kalender-assistent'),
            'Di'=>__('Tue', 'sbs-kalender-assistent'),
            'Mi'=>__('Wed', 'sbs-kalender-assistent'),
            'Do'=>__('Thu', 'sbs-kalender-assistent'),
            'Fr'=>__('Fri', 'sbs-kalender-assistent'),
            'Sa'=>__('Sat', 'sbs-kalender-assistent'),
            'So'=>__('Sun', 'sbs-kalender-assistent'),
            'Minuten'=>__('minutes', 'sbs-kalender-assistent'),
        ]);
        $today = new DateTimeImmutable('today', wp_timezone());
        $privacy = get_privacy_policy_url();
        ob_start();
        ?>
        <section class="sbs-kalender" data-calendar-source="standalone" data-reminder-hours="<?php echo esc_attr(SBSKAAS_Reminders::hours()); ?>" data-onsite-fixed="<?php echo SBSKAAS_Kalender::onsite_location() ? '1' : '0'; ?>" aria-label="<?php echo esc_attr(__('SBS Calendar Assistant', 'sbs-kalender-assistent')); ?>"
            data-slots="<?php echo esc_url(rest_url(self::ROUTE . '/slots')); ?>"
            data-book="<?php echo esc_url(rest_url(self::ROUTE . '/book')); ?>">
            <div class="sbs-cal-filters"><label><?php echo esc_html__('Date', 'sbs-kalender-assistent'); ?> <input class="sbs-cal-date" type="date" value="<?php echo esc_attr($today->format('Y-m-d')); ?>"
                min="<?php echo esc_attr($today->format('Y-m-d')); ?>" max="<?php echo esc_attr($today->modify('+365 days')->format('Y-m-d')); ?>"></label>
                <label><?php echo esc_html__('Appointment duration', 'sbs-kalender-assistent'); ?> <select class="sbs-cal-duration"><?php foreach (SBSKAAS_Kalender::durations() as $duration) : ?>
                    <option value="<?php echo esc_attr($duration); ?>"><?php echo esc_html($duration); ?> <?php echo esc_html(__('min', 'sbs-kalender-assistent')); ?></option>
                <?php endforeach; ?></select></label>
                <label><?php echo esc_html__('Department', 'sbs-kalender-assistent'); ?> <select class="sbs-cal-department"><option value=""><?php echo esc_html__('All departments', 'sbs-kalender-assistent'); ?></option>
                    <?php foreach (SBSKAAS_Kalender::department_labels() as $id=>$label) : ?>
                        <option value="<?php echo esc_attr($id); ?>"><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select></label>
                <label><?php echo esc_html__('Staff member', 'sbs-kalender-assistent'); ?> <select class="sbs-cal-employee"><option value=""><?php echo esc_html__('Next available staff member', 'sbs-kalender-assistent'); ?></option>
                    <?php foreach (SBSKAAS_Kalender::booking_staff() as $id=>$person) : ?>
                        <option value="<?php echo esc_attr($id); ?>" data-departments="<?php echo esc_attr(implode(' ', (array)($person['departments'] ?? []))); ?>"><?php echo esc_html($person['name']); ?></option>
                    <?php endforeach; ?>
                </select></label>
            </div>
            <div class="sbs-cal-toolbar">
                <label><?php echo esc_html__('View', 'sbs-kalender-assistent'); ?> <select class="sbs-cal-view"><option value="month"><?php echo esc_html__('Month', 'sbs-kalender-assistent'); ?></option><option value="week"><?php echo esc_html__('Week', 'sbs-kalender-assistent'); ?></option><option value="day"><?php echo esc_html__('Day', 'sbs-kalender-assistent'); ?></option></select></label>
                <button type="button" class="sbs-cal-prev" aria-label="<?php echo esc_attr(__('Previous period', 'sbs-kalender-assistent')); ?>">‹</button>
                <button type="button" class="sbs-cal-today"><?php echo esc_html__('Today', 'sbs-kalender-assistent'); ?></button>
                <button type="button" class="sbs-cal-next" aria-label="<?php echo esc_attr(__('Next period', 'sbs-kalender-assistent')); ?>">›</button>
                <strong class="sbs-cal-period" aria-live="polite"></strong>
            </div>
            <div class="sbs-cal-slots"></div>
            <p class="sbs-cal-status" role="status"></p>
            <?php if ($privacy) : ?>
                <form hidden class="sbs-cal-form">
                    <p class="sbs-cal-selected"></p>
                    <p><?php echo esc_html__('Information about how your data is processed can be found in the', 'sbs-kalender-assistent'); ?> <a href="<?php echo esc_url($privacy); ?>"><?php echo esc_html__('Privacy policy', 'sbs-kalender-assistent'); ?></a>.</p>
                    <p><label><?php echo esc_html__('Name', 'sbs-kalender-assistent'); ?> <input name="visitor" autocomplete="name" required minlength="2" maxlength="120"></label></p>
                    <p><label><?php echo esc_html__('Appointment reason', 'sbs-kalender-assistent'); ?> <select name="reason" required><option value=""><?php echo esc_html__('Please select', 'sbs-kalender-assistent'); ?></option>
                    <?php foreach (SBSKAAS_Kalender::reasons() as $reason) : ?>
                        <option><?php echo esc_html($reason); ?></option>
                    <?php endforeach; ?>
                    </select></label></p>
                    <p><label><?php echo esc_html__('Appointment type', 'sbs-kalender-assistent'); ?> <select name="appointment_type" required><option value=""><?php echo esc_html__('Please select', 'sbs-kalender-assistent'); ?></option>
                    <?php foreach (SBSKAAS_Kalender::appointment_types() as $type=>$label) : ?>
                        <option value="<?php echo esc_attr($type); ?>"><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                    </select></label></p>
                    <p class="sbs-cal-contact" hidden><label><span></span> <input name="contact" disabled maxlength="190"></label></p>
                    <p class="sbs-cal-whatsapp-consent" hidden><label><input type="checkbox" name="whatsapp_consent" disabled> <?php echo esc_html__('I agree to contact via WhatsApp solely for this appointment.', 'sbs-kalender-assistent'); ?></label></p>
                    <p class="sbs-cal-onsite" hidden><?php
                        echo nl2br(esc_html(SBSKAAS_Kalender::onsite_location()
                            ? __('Location: ', 'sbs-kalender-assistent') . SBSKAAS_Kalender::onsite_location()
                            : __('We will call you back to arrange the location and details.', 'sbs-kalender-assistent')));
                    ?></p>
                    <p class="sbs-cal-reminder-choice"><label><input type="checkbox" name="reminder_opt_in"> <?php echo esc_html(SBSKAAS_Reminders::label()); ?></label></p>
                    <p class="sbs-cal-reminder-email" hidden><label><?php echo esc_html__('Email address for the reminder', 'sbs-kalender-assistent'); ?> <input type="email" name="reminder_email" autocomplete="email" maxlength="190" disabled></label></p>
                    <p class="sbs-cal-reminder-unavailable" hidden><?php echo esc_html__('The reminder time for this short-notice booking has already passed. You can book the appointment without a reminder.', 'sbs-kalender-assistent'); ?></p>
                    <button type="submit"><?php echo esc_html__('Confirm booking', 'sbs-kalender-assistent'); ?></button>
                    <button type="button" class="sbs-cal-cancel"><?php echo esc_html__('Cancel', 'sbs-kalender-assistent'); ?></button>
                </form>
            <?php else : ?>
                <p><?php echo esc_html__('Online booking is currently unavailable.', 'sbs-kalender-assistent'); ?></p>
            <?php endif; ?>
        </section>
        <?php
        return ob_get_clean();
    }
}

add_action('rest_api_init', ['SBSKAAS_Public', 'routes']);
add_shortcode('sbskaas_calendar', ['SBSKAAS_Public', 'shortcode']);
// Preserve existing pages created with pre-release builds.
add_shortcode('sbs_kalender_assistent', ['SBSKAAS_Public', 'shortcode']);
