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
            return new WP_Error('calendar_date', 'Bitte wählen Sie ein gültiges Datum und eine Dauer.', ['status'=>400]);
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
        $response = rest_ensure_response($data);
        $response->header('Cache-Control', 'no-store');
        return $response;
    }

    static function book(WP_REST_Request $request) {
        if (!get_privacy_policy_url()) return new WP_Error('calendar_closed', 'Die Online-Buchung ist derzeit nicht freigeschaltet.', ['status'=>403]);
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
            return new WP_Error('calendar_input', 'Bitte prüfen Sie Name, Termingrund, Terminart und Kontaktdaten.', ['status'=>400]);
        }
        if (SBSKAAS_Kalender::is_whatsapp($type) && $request->get_param('whatsapp_consent') !== true) {
            return new WP_Error('calendar_whatsapp_consent', 'Bitte stimmen Sie der Kontaktaufnahme über WhatsApp für diesen Termin zu.', ['status'=>400]);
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
            if ($status === 'reminder_invalid') return new WP_Error('calendar_reminder', 'Bitte prüfen Sie die E-Mail-Adresse für Ihre Erinnerung. Der Erinnerungszeitpunkt muss noch in der Zukunft liegen. Sie können auch ohne Erinnerung buchen.', ['status'=>400]);
            if ($status === 'limited') return new WP_Error('calendar_limit', SBSKAAS_Kalender::BOOKING_LIMIT_MESSAGE, ['status'=>429]);
            if ($status === 'retry') return new WP_Error('calendar_retry', 'Buchung derzeit nicht möglich. Bitte versuchen Sie es erneut.', ['status'=>503]);
        }
        return new WP_Error('calendar_busy', 'Dieser Termin ist inzwischen nicht mehr frei. Bitte wählen Sie einen anderen Termin.', ['status'=>409]);
    }

    static function shortcode() {
        wp_enqueue_script('sbs-kalender-assistent-public', plugin_dir_url(__FILE__) . 'public-calendar.js', [], '1.0.3', true);
        wp_enqueue_style('sbs-kalender-assistent-public', plugin_dir_url(__FILE__) . 'public-calendar.css', [], '1.0.3');
        $today = new DateTimeImmutable('today', wp_timezone());
        $privacy = get_privacy_policy_url();
        ob_start();
        ?>
        <section class="sbs-kalender" data-calendar-source="standalone" data-reminder-hours="<?php echo esc_attr(SBSKAAS_Reminders::hours()); ?>" data-onsite-fixed="<?php echo SBSKAAS_Kalender::onsite_location() ? '1' : '0'; ?>" aria-label="SBS Kalender Assistent"
            data-slots="<?php echo esc_url(rest_url(self::ROUTE . '/slots')); ?>"
            data-book="<?php echo esc_url(rest_url(self::ROUTE . '/book')); ?>">
            <div class="sbs-cal-filters"><label>Datum <input class="sbs-cal-date" type="date" value="<?php echo esc_attr($today->format('Y-m-d')); ?>"
                min="<?php echo esc_attr($today->format('Y-m-d')); ?>" max="<?php echo esc_attr($today->modify('+365 days')->format('Y-m-d')); ?>"></label>
                <label>Termindauer <select class="sbs-cal-duration"><?php foreach (SBSKAAS_Kalender::durations() as $duration) : ?>
                    <option value="<?php echo esc_attr($duration); ?>"><?php echo esc_html($duration); ?> Min.</option>
                <?php endforeach; ?></select></label>
                <label>Abteilung <select class="sbs-cal-department"><option value="">Alle Abteilungen</option>
                    <?php foreach (SBSKAAS_Kalender::department_labels() as $id=>$label) : ?>
                        <option value="<?php echo esc_attr($id); ?>"><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select></label>
                <label>Mitarbeiter <select class="sbs-cal-employee"><option value="">Nächster verfügbarer Mitarbeiter</option>
                    <?php foreach (SBSKAAS_Kalender::booking_staff() as $id=>$person) : ?>
                        <option value="<?php echo esc_attr($id); ?>" data-departments="<?php echo esc_attr(implode(' ', (array)($person['departments'] ?? []))); ?>"><?php echo esc_html($person['name']); ?></option>
                    <?php endforeach; ?>
                </select></label>
            </div>
            <div class="sbs-cal-toolbar">
                <label>Ansicht <select class="sbs-cal-view"><option value="month">Monat</option><option value="week">Woche</option><option value="day">Tag</option></select></label>
                <button type="button" class="sbs-cal-prev" aria-label="Vorheriger Zeitraum">‹</button>
                <button type="button" class="sbs-cal-today">Heute</button>
                <button type="button" class="sbs-cal-next" aria-label="Nächster Zeitraum">›</button>
                <strong class="sbs-cal-period" aria-live="polite"></strong>
            </div>
            <div class="sbs-cal-slots"></div>
            <p class="sbs-cal-status" role="status"></p>
            <?php if ($privacy) : ?>
                <form hidden class="sbs-cal-form">
                    <p class="sbs-cal-selected"></p>
                    <p>Informationen zur Verarbeitung Ihrer Angaben finden Sie in der <a href="<?php echo esc_url($privacy); ?>">Datenschutzerklärung</a>.</p>
                    <p><label>Name <input name="visitor" autocomplete="name" required minlength="2" maxlength="120"></label></p>
                    <p><label>Termingrund <select name="reason" required><option value="">Bitte auswählen</option>
                    <?php foreach (SBSKAAS_Kalender::reasons() as $reason) : ?>
                        <option><?php echo esc_html($reason); ?></option>
                    <?php endforeach; ?>
                    </select></label></p>
                    <p><label>Terminart <select name="appointment_type" required><option value="">Bitte auswählen</option>
                    <?php foreach (SBSKAAS_Kalender::appointment_types() as $type=>$label) : ?>
                        <option value="<?php echo esc_attr($type); ?>"><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                    </select></label></p>
                    <p class="sbs-cal-contact" hidden><label><span></span> <input name="contact" disabled maxlength="190"></label></p>
                    <p class="sbs-cal-whatsapp-consent" hidden><label><input type="checkbox" name="whatsapp_consent" disabled> Ich stimme der Kontaktaufnahme über WhatsApp ausschließlich für diesen Termin zu.</label></p>
                    <p class="sbs-cal-onsite" hidden><?php
                        echo nl2br(esc_html(SBSKAAS_Kalender::onsite_location()
                            ? 'Standort: ' . SBSKAAS_Kalender::onsite_location()
                            : 'Wir rufen Sie zurück, um Ort und Details persönlich zu vereinbaren.'));
                    ?></p>
                    <p class="sbs-cal-reminder-choice"><label><input type="checkbox" name="reminder_opt_in"> <?php echo esc_html(SBSKAAS_Reminders::label()); ?></label></p>
                    <p class="sbs-cal-reminder-email" hidden><label>E-Mail-Adresse für die Erinnerung <input type="email" name="reminder_email" autocomplete="email" maxlength="190" disabled></label></p>
                    <p class="sbs-cal-reminder-unavailable" hidden>Für diese kurzfristige Buchung ist der Erinnerungszeitpunkt bereits verstrichen. Sie können den Termin ohne Erinnerung buchen.</p>
                    <button type="submit">Termin verbindlich buchen</button>
                    <button type="button" class="sbs-cal-cancel">Abbrechen</button>
                </form>
            <?php else : ?>
                <p>Die Online-Buchung ist derzeit nicht freigeschaltet.</p>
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
