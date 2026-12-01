<?php
/**
 * Plugin Name: SBS Kalender Assistent
 * Description: Free appointment booking with month, week and day views, DACH public holidays and optional email reminders.
 * Author: Sturm Business Solutions
 * Author URI: https://sturm-business-solutions.at/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: sbs-kalender-assistent
 * Domain Path: /languages
 * Version: 1.1.4
 * Requires at least: 6.4
 * Requires PHP: 7.4
 */
if (!defined('ABSPATH')) exit;
require_once __DIR__.'/sbs-staff-access.php';
SBS_Staff_Access::register('calendar',array('sbs_calendar_view', 'sbs_calendar_manage'),array('sbs_calendar_view'));

final class SBSKAAS_Kalender {
    static function default_departments() { return ['geschaeftsfuehrung'=>__('Management', 'sbs-kalender-assistent'), 'vertrieb'=>__('Sales', 'sbs-kalender-assistent'), 'kundendienst'=>__('Customer service', 'sbs-kalender-assistent')]; }
    static function days() { return ['mon'=>__('Monday', 'sbs-kalender-assistent'),'tue'=>__('Tuesday', 'sbs-kalender-assistent'),'wed'=>__('Wednesday', 'sbs-kalender-assistent'),'thu'=>__('Thursday', 'sbs-kalender-assistent'),'fri'=>__('Friday', 'sbs-kalender-assistent'),'sat'=>__('Saturday', 'sbs-kalender-assistent'),'sun'=>__('Sunday', 'sbs-kalender-assistent')]; }
    static function default_types() { return ['video'=>__('Video call', 'sbs-kalender-assistent'), 'phone'=>__('Telephone', 'sbs-kalender-assistent'), 'onsite'=>__('In person', 'sbs-kalender-assistent'), 'wa_voice'=>__('WhatsApp voice call', 'sbs-kalender-assistent'), 'wa_video'=>__('WhatsApp video call', 'sbs-kalender-assistent')]; }
    static function default_reasons() { return [__('Initial consultation', 'sbs-kalender-assistent'), __('Consultation', 'sbs-kalender-assistent'), __('Support', 'sbs-kalender-assistent'), __('Other', 'sbs-kalender-assistent')]; }

    const DEPARTMENTS = ['geschaeftsfuehrung'=>'Geschäftsführung', 'vertrieb'=>'Vertrieb', 'kundendienst'=>'Kundendienst'];

    static function department_labels() {
        return (array)get_option('sbskaas_department_labels', self::default_departments());
    }

    static function durations() {
        return (array)get_option('sbskaas_durations', [30, 60]);
    }

    static function save_booking_options() {
        if (!current_user_can('manage_options')) wp_die(__('Permission denied.', 'sbs-kalender-assistent'));
        check_admin_referer('sbskaas_booking_options');
        $input = sanitize_text_field(wp_unslash($_POST['durations'] ?? ''));
        $minutes = preg_split('/[ ,;]+/', trim($input), -1, PREG_SPLIT_NO_EMPTY);
        if (!$minutes) wp_die(__('Please enter at least one appointment duration.', 'sbs-kalender-assistent'));
        foreach ($minutes as $minute) {
            if (!preg_match('/^[1-9][0-9]{0,3}$/D', $minute) || (int)$minute > 1439) {
                wp_die(__('Please enter whole minutes between 1 and 1439.', 'sbs-kalender-assistent'));
            }
        }
        $durations = array_values(array_unique(array_map('intval', $minutes)));
        sort($durations);
        $labels = [];
        foreach (self::department_labels() as $id=>$previous) {
            $label = sanitize_text_field(wp_unslash($_POST['department_labels'][$id] ?? $previous));
            if ($label !== '') $labels[$id] = $label;
        }
        $new = sanitize_textarea_field(wp_unslash($_POST['new_departments'] ?? ''));
        foreach (preg_split('/\R/u', $new) as $label) {
            $label = trim($label);
            if ($label !== '') $labels['dept_' . wp_generate_uuid4()] = $label;
        }
        $seen = [];
        foreach ($labels as $label) {
            $key = mb_strtolower($label);
            if (in_array($key, ['alle', 'all'], true) || isset($seen[$key])) wp_die(__('Please use unique department names. “All” and “Alle” are reserved.', 'sbs-kalender-assistent'));
            $seen[$key] = true;
        }
        update_option('sbskaas_durations', $durations, false);
        update_option('sbskaas_department_labels', $labels, false);
        wp_safe_redirect(self::url());
        exit;
    }

    static function appointment_options() {
        $defaults = [
            'types'=>self::default_types(),
            'location_name'=>'',
            'location_address'=>'',
            'location_directions'=>'',
        ];
        return array_replace($defaults, (array)get_option('sbskaas_appointment_options', []));
    }

    static function appointment_types() {
        return array_intersect_key((array)self::appointment_options()['types'], self::default_types());
    }

    static function type_label($type) {
        return self::appointment_types()[$type] ?? self::default_types()[$type] ?? '';
    }

    static function onsite_location() {
        $options = self::appointment_options();
        if ($options['location_address'] === '') return '';
        return implode("\n", array_filter([
            $options['location_name'], $options['location_address'], $options['location_directions'],
        ], static function ($value) { return $value !== ''; }));
    }

    static function type_prompt() {
        $choices = [];
        $number = 1;
        foreach (self::appointment_types() as $label) {
            $choices[] = $number++ . ') ' . $label;
        }
        return __('How would you like to attend the appointment? ', 'sbs-kalender-assistent') . implode(', ', $choices) . '.';
    }

    static function save_appointment_options() {
        if (!current_user_can('manage_options')) wp_die(__('Permission denied.', 'sbs-kalender-assistent'));
        check_admin_referer('sbskaas_appointment_options');
        $input = map_deep(wp_unslash($_POST['appointment_options'] ?? []), 'sanitize_textarea_field');
        if (!is_array($input)) wp_die(__('Please check the appointment settings.', 'sbs-kalender-assistent'));
        $types = [];
        foreach (self::default_types() as $type=>$default) {
            if (empty($input['enabled'][$type])) continue;
            $label = sanitize_text_field($input['labels'][$type] ?? $default);
            if ($label === '' || mb_strlen($label) > 80) wp_die(__('Please enter an appointment type with no more than 80 characters.', 'sbs-kalender-assistent'));
            $types[$type] = $label;
        }
        if (!$types) wp_die(__('Please enable at least one appointment type.', 'sbs-kalender-assistent'));
        $normalized = array_map('mb_strtolower', array_values($types));
        if (count(array_unique($normalized)) !== count($normalized)) wp_die(__('Please use unique appointment type labels.', 'sbs-kalender-assistent'));
        update_option('sbskaas_appointment_options', [
            'types'=>$types,
            'location_name'=>sanitize_text_field($input['location_name'] ?? ''),
            'location_address'=>sanitize_textarea_field($input['location_address'] ?? ''),
            'location_directions'=>sanitize_textarea_field($input['location_directions'] ?? ''),
        ], false);
        wp_safe_redirect(self::url());
        exit;
    }

    static function appointment_fields() {
        $options = self::appointment_options();
        $enabled = self::appointment_types();
        echo '<h2>' . esc_html__('Appointment types and location', 'sbs-kalender-assistent') . '</h2><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="sbskaas_appointment_options">';
        wp_nonce_field('sbskaas_appointment_options');
        echo '<p>' . esc_html__('Select the appointment types you offer. You can customize the labels for your business.', 'sbs-kalender-assistent') . '</p>';
        foreach (self::default_types() as $type=>$default) {
            echo '<p><label><input type="checkbox" name="appointment_options[enabled][' . esc_attr($type) . ']" value="1" '
                . checked(isset($enabled[$type]), true, false) . '> ' . esc_html($default) . '</label> ';
            echo '<label>' . esc_html__('Label', 'sbs-kalender-assistent') . ' <input maxlength="80" name="appointment_options[labels][' . esc_attr($type) . ']" value="'
                . esc_attr($enabled[$type] ?? $default) . '"></label></p>';
        }
        echo '<h3>' . esc_html__('Location for in-person appointments', 'sbs-kalender-assistent') . '</h3>';
        echo '<p>' . esc_html__('With a provider address, in-person appointments are booked at this location. Without an address, a callback is requested to arrange the location.', 'sbs-kalender-assistent') . '</p>';
        echo '<p><label>' . esc_html__('Location name, e.g. practice or salon', 'sbs-kalender-assistent') . '<br><input class="regular-text" name="appointment_options[location_name]" value="' . esc_attr($options['location_name']) . '"></label></p>';
        echo '<p><label>' . esc_html__('Full provider address', 'sbs-kalender-assistent') . '<br><textarea class="large-text" rows="3" name="appointment_options[location_address]">' . esc_textarea($options['location_address']) . '</textarea></label></p>';
        echo '<p><label>' . esc_html__('Directions (optional)', 'sbs-kalender-assistent') . '<br><textarea class="large-text" rows="2" name="appointment_options[location_directions]">' . esc_textarea($options['location_directions']) . '</textarea></label></p>';
        submit_button(__('Save appointment types and location', 'sbs-kalender-assistent'));
        echo '</form>';
    }

    static function departments($values) {
        return array_values(array_intersect(array_keys(self::department_labels()), array_filter((array)$values, 'is_string')));
    }

    static function department_fields($name, $values) {
        foreach (self::department_labels() as $id=>$label) {
            echo '<label><input type="checkbox" name="' . esc_attr($name) . '[]" value="' . esc_attr($id) . '" '
                . checked(in_array($id, (array)$values, true), true, false) . '> ' . esc_html($label) . '</label> ';
        }
    }

    static function booking_staff() {
        $staff = array_intersect_key(self::staff(), self::settings()['staff'] ?? []);
        return array_filter($staff, static function ($person) { return !empty($person['active']); });
    }

    const DAYS = ['mon'=>'Montag','tue'=>'Dienstag','wed'=>'Mittwoch','thu'=>'Donnerstag','fri'=>'Freitag','sat'=>'Samstag','sun'=>'Sonntag'];
    const CLEANUP = 'sbskaas_delete_expired_bookings';
    const RETENTION_DAYS = 30;
    const OPTION = 'sbskaas_settings';

    static function table() {
        global $wpdb;
        return $wpdb->prefix . 'sbskaas_bookings';
    }

    static function install() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = self::table();
        // Move the pre-release table before creating a new one.
        $legacy_table = $wpdb->prefix . 'sbs_termin_kalender';
        $existing = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)));
        if ($wpdb->last_error) return;
        if ($existing !== $table) {
            $legacy_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($legacy_table)));
            if ($wpdb->last_error) return;
            if (!class_exists('SBS_AI_Chatbot', false) && $legacy_exists === $legacy_table && false === $wpdb->query(
                $wpdb->prepare('RENAME TABLE %i TO %i', $legacy_table, $table)
            )) return;
        }
        add_option(self::OPTION, get_option('sbs_termin_kalender_settings', []), '', false);
        if (!class_exists('SBS_AI_Chatbot', false)) wp_clear_scheduled_hook('sbs_cal_delete_expired_bookings');
        $charset = $wpdb->get_charset_collate();
        dbDelta("CREATE TABLE $table (
            id bigint unsigned NOT NULL AUTO_INCREMENT,
            offer char(36) NOT NULL,
            staff varchar(64) NOT NULL,
            staff_name varchar(190) NOT NULL,
            starts bigint NOT NULL,
            ends bigint NOT NULL,
            visitor varchar(190) NOT NULL,
            reason varchar(190) NOT NULL DEFAULT '',
            appointment_type varchar(16) NOT NULL DEFAULT '',
            contact varchar(190) NOT NULL DEFAULT '',
            cancelled tinyint NOT NULL DEFAULT 0,
            cancelled_at bigint unsigned NOT NULL DEFAULT 0,
            reminder_email varchar(190) NOT NULL DEFAULT '',
            reminder_consent_at bigint unsigned NOT NULL DEFAULT 0,
            reminder_at bigint unsigned NOT NULL DEFAULT 0,
            reminder_status varchar(12) NOT NULL DEFAULT '',
            reminder_attempts tinyint unsigned NOT NULL DEFAULT 0,
            reminder_retry_at bigint unsigned NOT NULL DEFAULT 0,
            reminder_sent_at bigint unsigned NOT NULL DEFAULT 0,
            reminder_location text,
            PRIMARY KEY  (id),
            UNIQUE KEY offer (offer),
            KEY staff_time (staff,starts),
            KEY reminder_due (reminder_status,reminder_at)
        ) $charset;");
        foreach (['reason', 'appointment_type', 'contact', 'cancelled_at', 'reminder_email', 'reminder_consent_at',
            'reminder_at', 'reminder_status', 'reminder_attempts', 'reminder_retry_at', 'reminder_sent_at', 'reminder_location'] as $column) {
            if ($wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM %i LIKE %s", $table, $column)) !== $column) return;
        }
        // Earlier versions removed visitor details at cancellation but kept no cancellation timestamp.
        $updated = $wpdb->query($wpdb->prepare(
            "UPDATE %i SET cancelled_at=%d WHERE cancelled=1 AND cancelled_at=0", $table, time()
        ));
        if ($updated === false) return;
        update_option('sbskaas_schema', '5', false);
        self::schedule_cleanup();
    }

    static function upgrade() {
        if (get_option('sbskaas_schema') !== '5') self::install();
        else self::schedule_cleanup();
        wp_add_privacy_policy_content(__('SBS Calendar Assistant', 'sbs-kalender-assistent'),
            '<p>' . esc_html__('Online booking processes the name provided, appointment time, duration, category, type, the email address, telephone number or WhatsApp number depending on the appointment type, and the assigned staff member. This information is stored in this WordPress installation. Selecting a WhatsApp call records explicit consent to contact via WhatsApp for the selected appointment. Chat booking steps are processed locally. Bookings and appointment reasons are visible in the administration area.', 'sbs-kalender-assistent') . '</p>'
            . '<p>' . esc_html__('An email reminder is sent only if explicitly requested during booking. The email address, consent time, selected reminder time and sending status are stored for this purpose. Cancellation removes the reminder address and consent. Existing bookings are not enrolled automatically.', 'sbs-kalender-assistent') . '</p>'
            . '<p>' . esc_html__('Calendar records are deleted during the daily cleanup once 30 days have passed since the appointment ended or was cancelled. Cancellation immediately removes the name, appointment category and contact details from the calendar record. Add the legal basis, recipients and any additional data flows applicable to your website.', 'sbs-kalender-assistent') . '</p>');
    }

    static function schedule_cleanup() {
        SBSKAAS_Reminders::schedule();
        if (!wp_next_scheduled(self::CLEANUP)) wp_schedule_event(time(), 'daily', self::CLEANUP);
    }

    static function deactivate() {
        wp_clear_scheduled_hook(self::CLEANUP);
        wp_clear_scheduled_hook(SBSKAAS_Reminders::HOOK);
        wp_clear_scheduled_hook(SBSKAAS_Google::HOOK);
    }

    static function delete_expired_bookings() {
        if (get_option('sbskaas_schema') !== '5') return;
        global $wpdb;
        $table = self::table();
        $cutoff = time() - self::RETENTION_DAYS * DAY_IN_SECONDS;
        $wpdb->query($wpdb->prepare(
            'DELETE FROM %i WHERE (cancelled=0 AND ends<=%d)
                OR (cancelled=1 AND cancelled_at>0 AND cancelled_at<=%d)',
            $table, $cutoff, $cutoff
        ));
    }

    static function connected() {
        return class_exists('SBS_BA_Local_Staff');
    }

    static function staff() {
        $staff = (array)(self::connected() ? get_option('sbs_ba_local_staff', []) : get_option('sbskaas_staff', get_option('sbs_ba_local_staff', [])));
        if (self::connected()) {
            $departments = (array)get_option('sbskaas_connector_departments', []);
            foreach ($staff as $id=>&$person) $person['departments'] = $departments[$id] ?? ($person['departments'] ?? []);
            unset($person);
        }
        return $staff;
    }

    static function slots($day) {
        return (array) ((self::connected() ? get_option('sbs_ba_local_hours', []) : get_option('sbskaas_hours', get_option('sbs_ba_local_hours', [])))[$day] ?? []);
    }

    static function valid_time($time) {
        return is_string($time) && preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $time);
    }

    static function settings() {
        return (array) get_option(self::OPTION, []);
    }

    static function date($value) {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, wp_timezone());
        return $date && $date->format('Y-m-d') === $value ? $date : null;
    }

    static function eligible($staff, $start, $settings, $duration = 30, $fresh = false, $exclude_event = '') {
        if (!SBSKAAS_Availability::allowed($staff,$start,$duration,$fresh,$exclude_event)) return false;
        $person = self::staff()[$staff] ?? [];
        $date = wp_date('Y-m-d', $start);
        $end = $start + $duration * 60;
        if (empty($settings['staff'][$staff]) || empty($person['active']) || $start <= time()
            || wp_date('Y-m-d', $end) !== $date || wp_date('Z', $start) !== wp_date('Z', $end)) return false;
        if (!empty($person['absence_from']) && $person['absence_from'] <= $date
            && (empty($person['absence_to']) || $date <= $person['absence_to'])) return false;
        $day = strtolower((new DateTimeImmutable('@' . $start))->setTimezone(wp_timezone())->format('D'));
        $window = $settings['hours'][$day] ?? [];
        $from = wp_date('H:i', $start);
        $to = wp_date('H:i', $start + $duration * 60);
        if (!$window || $from < $window['from'] || $to > $window['to'] || $from >= $to) return false;
        foreach (self::slots($day) as $hours) {
            if ($hours['from'] <= $from && $to <= $hours['to']) return true;
        }
        return false;
    }

    static function busy($staff, $start, $duration = 30) {
        global $wpdb;
        $table = self::table();
        return $wpdb->get_var($wpdb->prepare(
            'SELECT id FROM %i WHERE staff=%s AND cancelled=0 AND starts<%d AND ends>%d LIMIT 1',
            $table, $staff, $start + $duration * 60, $start
        ));
    }

    static function choices($first, $days, $settings, $clockFilter = '', $fromTime = false, $duration = 30, $public = false, $department = '', $employee = '') {
        $choices = [];
        for ($day = 0; $day < $days && ($public || count($choices) < 3); $day++) {
            $date = $first->modify("+$day days");
            $key = strtolower($date->format('D'));
            $window = $settings['hours'][$key] ?? [];
            if (!$window) continue;
            foreach (self::slots($key) as $hours) {
                $clock = max($window['from'], $hours['from']);
                $from = $date->format('Y-m-d') . ' ' . $clock;
                $cursor = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $from, wp_timezone());
                if (!$cursor || $cursor->format('Y-m-d H:i') !== $from) continue;
                $end = min($window['to'], $hours['to']);
                while ($cursor->format('Y-m-d') === $date->format('Y-m-d') && $cursor->format('H:i') < $end) {
                    $start = $cursor->getTimestamp();
                    $slotTime = $cursor->format('H:i');
                    if ($clockFilter && ($slotTime < $clockFilter || (!$fromTime && $slotTime !== $clockFilter))) {
                        $cursor = $cursor->setTimestamp($start + 1800);
                        continue;
                    }
                    $choice = self::choice($start, $duration, $settings, $department, $employee);
                    if ($public && $start > time() && wp_date('H:i', $start + $duration * 60) <= $end) {
                        $choices[$start] = ['start'=>$start, 'time'=>$slotTime, 'free'=>(bool)$choice];
                    } elseif (!$public && $choice) {
                        $choices[] = $choice;
                        if (count($choices) === 3) return $choices;
                    }
                    $cursor = $cursor->setTimestamp($start + 1800);
                }
            }
        }
        return $choices;
    }

    static function choice($start, $duration, $settings, $department = '', $employee = '') {
        $people = self::staff();
        foreach (array_keys($settings['staff'] ?? []) as $staff) {
            if (($employee !== '' && (string)$staff !== $employee)
                || ($department !== '' && !in_array($department, (array)($people[$staff]['departments'] ?? []), true))) continue;
            if (self::eligible($staff, $start, $settings, $duration) && !self::busy($staff, $start, $duration)) {
                return ['staff'=>$staff, 'department'=>$department, 'start'=>$start, 'duration'=>$duration, 'offer'=>wp_generate_uuid4()];
            }
        }
        return null;
    }

    const BOOKING_LIMIT_MESSAGE = 'Sie haben in der letzten Stunde bereits drei Buchungsversuche unternommen. Bitte versuchen Sie es später erneut.';

    static function reserve_booking_attempt() {
        global $wpdb;
        $ip = filter_var(wp_unslash($_SERVER['REMOTE_ADDR'] ?? ''), FILTER_VALIDATE_IP);
        $key = 'sbskaas_rl_' . substr(hash_hmac('sha256', $ip ? inet_pton($ip) : '', wp_salt('nonce')), 0, 40);
        $lock = substr(hash('sha256', DB_NAME . ':' . self::table() . ':' . $key), 0, 60);
        if ((string)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 3)', $lock)) !== '1') return 'retry';
        try {
            $now = time();
            $attempts = array_filter((array)get_transient($key), static function ($timestamp) use ($now) {
                return $timestamp > $now - HOUR_IN_SECONDS;
            });
            if (count($attempts) >= 3) return 'limited';
            $attempts[] = $now;
            return set_transient($key, $attempts, HOUR_IN_SECONDS) ? 'ok' : 'retry';
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }

    static function book($choice, $name, $reason, $type, $contact, $reminder = []) {
        global $wpdb;
        $table = self::table();
        $staff = $choice['staff'];
        $start = $choice['start'];
        $duration = $choice['duration'] ?? 30;
        if (!isset(self::appointment_types()[$type]) || !in_array($duration, self::durations(), true)) return 'unavailable';
        $lock = 'sbskaas_' . sha1(DB_NAME . ':' . $table . ':' . $staff);
        if ((string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 3)', $lock)) !== '1') return 'retry';
        try {
            $existing = $wpdb->get_var($wpdb->prepare("SELECT cancelled FROM %i WHERE offer=%s", $table, $choice['offer']));
            if ($wpdb->last_error) return 'retry';
            if ($existing !== null) return (int) $existing ? 'unavailable' : 'ok';
            $reminderData = SBSKAAS_Reminders::prepare($reminder, $start);
            if ($reminderData === false) return 'reminder_invalid';
            $attempt = self::reserve_booking_attempt();
            if ($attempt !== 'ok') return $attempt;
            if ((!empty($choice['department']) && !in_array($choice['department'], (array)(self::staff()[$staff]['departments'] ?? []), true))
                || !self::eligible($staff, $start, self::settings(), $duration, true) || self::busy($staff, $start, $duration)) return 'unavailable';
            if ($wpdb->last_error) return 'retry';
            $person = self::staff()[$staff] ?? [];
            $saved = $wpdb->insert($table, array_merge([
                'offer'=>$choice['offer'], 'staff'=>$staff, 'staff_name'=>$person['name'] ?? '',
                'starts'=>$start, 'ends'=>$start + $duration * 60, 'visitor'=>$name, 'reason'=>$reason, 'appointment_type'=>$type, 'contact'=>$contact,
            ], $reminderData), ['%s','%s','%s','%d','%d','%s','%s','%s','%s','%s','%d','%d','%s','%s']);
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
        if (!$saved) return 'retry';
        self::notify_staff($person['email'] ?? '', $start, $duration, $type);
        SBSKAAS_Google::booked($choice['offer']);
        return 'ok';
    }

    static function notify_staff($email, $start, $duration, $type) {
        if (!is_email($email)) return;
        $subject = $type === 'onsite' && !self::onsite_location() ? __('New in-person appointment request', 'sbs-kalender-assistent') : __('New appointment booking', 'sbs-kalender-assistent');
        $lines = [
            $subject . __(' in SBS Calendar Assistant.', 'sbs-kalender-assistent'),
            '',
            __('Date and time: ', 'sbs-kalender-assistent') . self::label($start),
            __('Duration: ', 'sbs-kalender-assistent') . $duration . __(' minutes', 'sbs-kalender-assistent'),
            __('Appointment type: ', 'sbs-kalender-assistent') . self::type_label($type),
        ];
        if ($type === 'onsite') $lines[] = self::onsite_location() ?: __('Please call back to arrange the location and details.', 'sbs-kalender-assistent');
        $lines[] = '';
        $lines[] = __('Appointment details in the WordPress dashboard: ', 'sbs-kalender-assistent') . self::url();
        wp_mail($email, $subject, implode("\n", $lines));
    }

    static function label($start) {
        return wp_date('l, d.m.Y, H:i', $start);
    }

    static function reply($row, $message, $answer) {
        return ['ok'=>true, 'answer'=>$answer, 'character_state'=>'answer', 'dialog_handled'=>true];
    }

    static function is_selection($message) {
        return is_string($message) && preg_match('/^Termin buchen #\d{1,12} ([1-9][0-9]{0,3})(?: ([a-z0-9_-]+|-) ([a-z0-9_-]+|-))?$/D', $message);
    }

    static function chat($result, $row, $message) {
        if ($result !== null || $row->mode === 'human' || ($row->dialog_state && !self::is_selection($message))) return $result;
        $settings = self::settings();
        if ((empty($settings['staff']) || empty($settings['hours'])) && !self::is_selection($message)) return $result;
        $key = 'sbskaas_' . hash('sha256', $row->token);
        $state = get_transient($key);
        $messageLower = mb_strtolower(trim($message));
        $messageLower = ['cancel'=>'abbrechen', 'no'=>'nein', 'confirm'=>'bestätigen', 'confirm whatsapp'=>'whatsapp bestätigen'][$messageLower] ?? $messageLower;
        if (preg_match('/^Termin buchen #(\d{1,12}) ([1-9][0-9]{0,3})(?: ([a-z0-9_-]+|-) ([a-z0-9_-]+|-))?$/D', $message, $slot)) {
            $choice = self::public_choice((int)$slot[1], (int)$slot[2],
                ($slot[3] ?? '-') === '-' ? '' : $slot[3], ($slot[4] ?? '-') === '-' ? '' : $slot[4]);
            if (!$choice) return self::reply($row, $message, __('This appointment is no longer available. Please choose another appointment.', 'sbs-kalender-assistent'));
            if ($row->dialog_state && get_privacy_policy_url()) {
                global $wpdb;
                $updated = $wpdb->update(SBS_BA_Local_Staff::table(), ['dialog_state'=>''], ['id'=>$row->id]);
                if ($updated === false) return self::reply($row, $message, __('The booking could not be started. Please try again.', 'sbs-kalender-assistent'));
            }
            return self::begin($row, $message, $key, $choice);
        }
        if ($state && ($messageLower === 'abbrechen' || ($messageLower === 'nein' && !(isset($state['contact']) && empty($state['reminder_done']))))) {
            delete_transient($key);
            return self::reply($row, $message, __('The booking process has ended.', 'sbs-kalender-assistent'));
        }
        if ($state && isset($state['contact']) && empty($state['reminder_done'])) {
            return self::reply($row, $message, SBSKAAS_Reminders::chat_step($key, $state, $message));
        }
        if ($state && isset($state['contact']) && self::is_whatsapp($state['type']) && $messageLower !== 'whatsapp bestätigen') {
            return self::reply($row, $message, __('Type “Confirm WhatsApp” to confirm your booking and agree to contact via WhatsApp solely for this appointment. Type “Cancel” to end the booking.', 'sbs-kalender-assistent'));
        }
        if ($state && isset($state['contact']) && $messageLower === (self::is_whatsapp($state['type']) ? 'whatsapp bestätigen' : 'bestätigen')) {
            if (!get_privacy_policy_url()) return self::reply($row, $message, __('Online booking is currently unavailable.', 'sbs-kalender-assistent'));
            $status = self::book($state['choice'], $state['name'], $state['reason'], $state['type'], $state['contact'], $state['reminder'] ?? []);
            if ($status === 'reminder_invalid') {
                $state['reminder'] = [];
                set_transient($key, $state, 15 * MINUTE_IN_SECONDS);
                return self::reply($row, $message, __('The reminder time has passed. You can book the appointment without a reminder. ', 'sbs-kalender-assistent') . self::confirmation_prompt($state));
            }
            if ($status === 'limited') return self::reply($row, $message, __('You have already made three booking attempts in the last hour. Please try again later.', 'sbs-kalender-assistent'));
            if ($status === 'retry') return self::reply($row, $message, __('The calendar could not check the booking. Please try again with “Confirm”.', 'sbs-kalender-assistent'));
            delete_transient($key);
            return self::reply($row, $message, $status === 'ok'
                ? self::confirmation($state['type'], self::label($state['choice']['start']))
                : __('This appointment is no longer available. Type “Book appointment” to see new times.', 'sbs-kalender-assistent'));
        }
        if ($state && isset($state['name']) && !isset($state['reason'])) {
            $reason = self::reason($message);
            if ($reason === null) return self::reply($row, $message, self::reason_prompt());
            $state['reason'] = $reason;
            set_transient($key, $state, 15 * MINUTE_IN_SECONDS);
            return self::reply($row, $message, self::type_prompt());
        }
        if ($state && isset($state['reason']) && !isset($state['type'])) {
            $type = self::appointment_type($message);
            if (!$type) return self::reply($row, $message, self::type_prompt());
            $state['type'] = $type;
            set_transient($key, $state, 15 * MINUTE_IN_SECONDS);
            return self::reply($row, $message, self::contact_prompt($type));
        }
        if ($state && isset($state['type']) && !isset($state['contact'])) {
            $contact = self::contact($state['type'], $message);
            if (!$contact) return self::reply($row, $message, self::contact_prompt($state['type']));
            $state['contact'] = $contact;
            set_transient($key, $state, 15 * MINUTE_IN_SECONDS);
            return self::reply($row, $message, SBSKAAS_Reminders::chat_start($key, $state));
        }
        if ($state && isset($state['choice']) && !isset($state['name']) && preg_match('/^Name:\s*(.{2,120})$/ui', $message, $match)) {
            $state['name'] = sanitize_text_field($match[1]);
            set_transient($key, $state, 15 * MINUTE_IN_SECONDS);
            return self::reply($row, $message, self::reason_prompt());
        }
        if ($state && isset($state['choices']) && preg_match('/^[1-3]$/D', $message) && isset($state['choices'][(int)$message - 1])) {
            return self::begin($row, $message, $key, $state['choices'][(int)$message - 1]);
        }

        $intent = preg_match('/\b(?:(?:book|schedule)\s+(?:an?\s+)?appointment|available\s+appointments|termin\s+(?:buchen|vereinbaren|ausmachen|reservieren|machen)|(?:möchte|brauche|suche|will|gerne)\b.{0,40}\b(?:einen\s+)?termin|freie\s+termine)\b/ui', $message);
        $hasDate = preg_match('/\b\d{1,2}\.\d{1,2}\.\d{4}\b|\b\d{4}-\d{2}-\d{2}\b/u', $message, $matches);
        $durations = self::durations();
        $duration = $state['duration'] ?? $durations[0];
        if (!in_array($duration, $durations, true)) $duration = $durations[0];
        $hasDuration = preg_match('/\b([1-9][0-9]{0,3})\s*min(?:uten|utes)?\b|\b(?:eine|one|1)\s+(?:stunde|hour)\b/ui', $message, $length);
        if ($hasDuration) $duration = !empty($length[1]) ? (int)$length[1] : 60;
        $department = $state['department'] ?? '';
        $departmentMessage = preg_match('/^(?:Abteilung|Department):\s*(.+)$/iu', trim($message), $departmentMatch);
        if ($departmentMessage) $department = '';
        if ($intent || $departmentMessage) {
            foreach (self::department_labels() as $id=>$label) {
                if (($departmentMessage ? mb_strtolower(trim($departmentMatch[1])) === mb_strtolower($label) : preg_match('/(?<![\p{L}\p{N}])' . preg_quote($label, '/') . '(?![\p{L}\p{N}])/iu', $message))) {
                    $department = $id;
                    break;
                }
            }
        }
        if ($departmentMessage && $department === '' && mb_strtolower(trim($departmentMatch[1])) !== 'alle' && mb_strtolower(trim($departmentMatch[1])) !== 'all') {
            return self::reply($row, $message, __('Available departments: ', 'sbs-kalender-assistent') . implode(', ', self::department_labels()) . __('. Type “Department: All” to search without a department filter.', 'sbs-kalender-assistent'));
        }
        $departmentHint = '';
        foreach (self::booking_staff() as $person) {
            if (!empty($person['departments'])) {
                $departmentHint = __('
Type “Department:” followed by the desired name. Choices: ', 'sbs-kalender-assistent') . implode(", ", self::department_labels()) . __('. Type “Department: All” to search all departments again.', 'sbs-kalender-assistent');
                break;
            }
        }
        if (!$intent && !$departmentMessage && !($state && ($hasDate || $hasDuration))) {
            if (!$state) return $result;
            if (isset($state['reason'])) $hint = __('Please type “Confirm” or “Cancel”.', 'sbs-kalender-assistent');
            elseif (isset($state['choice'])) $hint = __('Please type “Name: Your name” or “Cancel”.', 'sbs-kalender-assistent');
            elseif (isset($state['choices'])) $hint = __('Please select an offered appointment number, enter another date or type “Cancel”.', 'sbs-kalender-assistent');
            else $hint = __('Please enter a date in DD.MM.YYYY format or type “Cancel”.', 'sbs-kalender-assistent');
            return self::reply($row, $message, $hint);
        }
        if (!in_array($duration, $durations, true)) {
            return self::reply($row, $message, __('Please choose an offered duration in minutes: ', 'sbs-kalender-assistent') . implode(', ', $durations) . '.');
        }
        $today = new DateTimeImmutable('today', wp_timezone());
        $first = !$hasDate && !$intent && ($hasDuration || $departmentMessage) && !empty($state['date']) ? self::date($state['date']) : $today;
        $days = !$hasDate && !$intent && ($hasDuration || $departmentMessage) ? ($state['days'] ?? 14) : 14;
        if ($hasDate) {
            $input = $matches[0];
            if (strpos($input, '.') !== false) {
                [$d,$m,$y] = explode('.', $input);
                $input = sprintf('%04d-%02d-%02d', $y, $m, $d);
            }
            $first = self::date($input);
            $days = 1;
        } elseif (preg_match('/\b(?:übermorgen|day after tomorrow)\b/ui', $message)) {
            $first = $today->modify('+2 days');
            $days = 1;
        } elseif (preg_match('/\b(?:morgen|tomorrow)\b/ui', $message)) {
            $first = $today->modify('+1 day');
            $days = 1;
        } elseif (preg_match('/\b(?:nächste[nr]?\s+woche|next week)\b/ui', $message)) {
            $first = $today->modify('next monday');
            $days = 7;
        } elseif (preg_match('/\b(?:montag|dienstag|mittwoch|donnerstag|freitag|samstag|sonntag|monday|tuesday|wednesday|thursday|friday|saturday|sunday)\b|\d{1,2}\.\s*\d{1,2}\./ui', $message)) {
            set_transient($key, ['awaiting_date'=>true, 'duration'=>$duration, 'department'=>$department], 15 * MINUTE_IN_SECONDS);
            return self::reply($row, $message, __('Please enter the desired date including the year, for example in DD.MM.YYYY format.', 'sbs-kalender-assistent'));
        }
        if (!$first || $first < $today || $first > $today->modify('+365 days')) {
            set_transient($key, ['awaiting_date'=>true, 'duration'=>$duration, 'department'=>$department], 15 * MINUTE_IN_SECONDS);
            return self::reply($row, $message, __('Please enter a valid date within the next 365 days in DD.MM.YYYY format.', 'sbs-kalender-assistent'));
        }
        $clockFilter = '';
        $fromTime = false;
        if (preg_match('/\b(?:(ab|um)\s+)?([01]?\d|2[0-3])(?::([0-5]\d)(?:\s*Uhr)?|\s*Uhr)\b/ui', $message, $clock)) {
            $clockFilter = sprintf('%02d:%02d', $clock[2], $clock[3] ?? 0);
            $fromTime = mb_strtolower($clock[1]) === 'ab';
        }
        $choices = self::choices($first, $days, $settings, $clockFilter, $fromTime, $duration, false, $department);
        if (!$choices) {
            set_transient($key, ['awaiting_date'=>true, 'duration'=>$duration, 'department'=>$department], 15 * MINUTE_IN_SECONDS);
            return self::reply($row, $message, __('No appointments are available during this period. Please enter another date in DD.MM.YYYY format.', 'sbs-kalender-assistent') . $departmentHint);
        }
        set_transient($key, ['choices'=>$choices, 'duration'=>$duration, 'date'=>$first->format('Y-m-d'), 'days'=>$days, 'department'=>$department], 15 * MINUTE_IN_SECONDS);
        $lines = [];
        foreach ($choices as $index=>$choice) $lines[] = ($index + 1) . ') ' . self::label($choice['start']);
        // translators: %d is the duration of each appointment in minutes.
        return self::reply($row, $message, sprintf(__('These appointments are available (%d minutes each):
', 'sbs-kalender-assistent'),$duration) . implode("\n", $lines) . __('
Please reply with the number of your chosen appointment. Available durations in minutes: ', 'sbs-kalender-assistent') . implode(", ", $durations) . "." . $departmentHint);
    }

    static function confirmation_prompt($state) {
        $choice = $state['choice'];
        $text = self::type_label($state['type']) . __(' on ', 'sbs-kalender-assistent') . self::label($choice['start']) . ' (' . ($choice['duration'] ?? 30) . __(' minutes). ', 'sbs-kalender-assistent');
        if ($state['type'] === 'onsite' && self::onsite_location()) $text .= self::onsite_location() . "\n";
        if (!empty($state['reminder']['opt_in'])) $text .= __('Requested email reminder to ', 'sbs-kalender-assistent') . $state['reminder']['email'] . '. ';
        if (self::is_whatsapp($state['type'])) return $text . __('Type “Confirm WhatsApp” to confirm your booking and agree to contact via WhatsApp solely for this appointment. Type “Cancel” to end the booking.', 'sbs-kalender-assistent');
        return $text . ($state['type'] === 'onsite' && !self::onsite_location()
            ? __('Type “Confirm” to request the in-person appointment, or “Cancel”.', 'sbs-kalender-assistent')
            : __('Type “Confirm” to confirm your booking, or “Cancel”.', 'sbs-kalender-assistent'));
    }

    const TYPES = ['video'=>'Videocall', 'phone'=>'Telefonisch', 'onsite'=>'Vor Ort', 'wa_voice'=>'WhatsApp-Sprachanruf', 'wa_video'=>'WhatsApp-Videoanruf'];
    const TYPE_PROMPT = 'Wie möchten Sie den Termin wahrnehmen? 1) Videocall, 2) telefonisch, 3) vor Ort, 4) WhatsApp-Sprachanruf oder 5) WhatsApp-Videoanruf.';

    const WHATSAPP_PROMPT = 'Schreiben Sie „WhatsApp bestätigen“, um verbindlich zu buchen und der Kontaktaufnahme über WhatsApp ausschließlich für diesen Termin zuzustimmen. Mit „Abbrechen“ beenden Sie die Buchung.';

    static function is_whatsapp($type) {
        return $type === 'wa_voice' || $type === 'wa_video';
    }

    static function appointment_type($value) {
        $value = mb_strtolower(trim($value));
        $types = self::appointment_types();
        if (!$types) return '';
        $numbered = array_combine(array_map('strval', range(1, count($types))), array_keys($types));
        $aliases = ['telefon'=>'phone', 'vor-ort-termin'=>'onsite'];
        if (isset($numbered[$value])) return $numbered[$value];
        if (isset($aliases[$value], $types[$aliases[$value]])) return $aliases[$value];
        foreach ($types as $key=>$label) {
            if ($value === $key || $value === mb_strtolower($label) || $value === mb_strtolower(self::default_types()[$key])) return $key;
        }
        return '';
    }

    static function contact($type, $value) {
        $value = trim($value);
        if ($type === 'video') return strlen($value) <= 190 && is_email($value) ? $value : '';
        if (self::is_whatsapp($type) && !preg_match('/^(?:\+|00)[1-9]/D', $value)) return '';
        $digits = preg_replace('/\D/', '', $value);
        return preg_match('/^\+?[0-9 ()\/.-]{6,39}$/D', $value) && strlen($digits) >= 6 && strlen($digits) <= 20 ? $value : '';
    }

    static function contact_prompt($type) {
        if (self::is_whatsapp($type)) return __('Please enter your WhatsApp number including the country code.', 'sbs-kalender-assistent');
        if ($type === 'video') return __('Please enter your email address for the video call invitation.', 'sbs-kalender-assistent');
        if ($type === 'onsite') return self::onsite_location() ? __('The appointment takes place here: ', 'sbs-kalender-assistent') . self::onsite_location() . __('
Please enter your phone number for any questions.', 'sbs-kalender-assistent') : __('Please enter your phone number. We will call you back to arrange the location and details.', 'sbs-kalender-assistent');
        return __('Please enter the phone number where we can reach you for the appointment.', 'sbs-kalender-assistent');
    }

    static function confirmation($type, $label) {
        if ($type === 'onsite' && self::onsite_location()) return self::type_label($type) . __(' on ', 'sbs-kalender-assistent') . $label . __(' is confirmed.', 'sbs-kalender-assistent') . "\nStandort: " . self::onsite_location();
        if ($type === 'onsite') return __('Your request for an in-person appointment on ', 'sbs-kalender-assistent') . $label . __(' has been recorded. We will call you back to arrange the location and details.', 'sbs-kalender-assistent');
        return self::type_label($type) . __(' on ', 'sbs-kalender-assistent') . $label . __(' is confirmed.', 'sbs-kalender-assistent');
    }

    const REASONS = ['Erstgespräch', 'Beratung', 'Support', 'Sonstiges'];

    static function reasons() {
        return (array)get_option('sbskaas_reasons', self::default_reasons());
    }

    static function parse_reasons($input) {
        if (!is_string($input)) return null;
        $reasons = [];
        $seen = [];
        foreach (preg_split('/\R/u', $input) as $line) {
            $label = sanitize_text_field($line);
            if ($label === '') continue;
            $key = mb_strtolower($label);
            if (mb_strlen($label) > 190 || isset($seen[$key])) return null;
            $seen[$key] = true;
            $reasons[] = $label;
        }
        return $reasons ?: null;
    }

    static function save_reasons() {
        if (!current_user_can('manage_options')) wp_die(__('Permission denied.', 'sbs-kalender-assistent'));
        check_admin_referer('sbskaas_reasons');
        $input = sanitize_textarea_field(wp_unslash($_POST['reasons'] ?? ''));
        $reasons = self::parse_reasons($input);
        if ($reasons === null) wp_die(__('Please enter at least one unique appointment category, with no more than 190 characters per category.', 'sbs-kalender-assistent'));
        update_option('sbskaas_reasons', $reasons, false);
        wp_safe_redirect(self::url());
        exit;
    }

    static function reason_fields() {
        echo '<h2>' . esc_html__('Appointment categories', 'sbs-kalender-assistent') . '</h2><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="sbskaas_reasons">';
        wp_nonce_field('sbskaas_reasons');
        echo '<p>' . esc_html__('Enter one category per line, for example massage, haircut or initial examination. You choose the number and wording. At least one category is required; each label can contain up to 190 characters. The same order is used for numbered choices in chat.', 'sbs-kalender-assistent') . '</p>';
        echo '<p><label>' . esc_html__('Appointment categories', 'sbs-kalender-assistent') . '<br><textarea class="large-text" rows="6" name="reasons" required>' . esc_textarea(implode("\n", self::reasons())) . '</textarea></label></p>';
        submit_button(__('Save appointment categories', 'sbs-kalender-assistent'));
        echo '</form>';
    }

    static function reason($value) {
        // Match labels first so a numeric label remains selectable in the form.
        foreach (self::reasons() as $reason) {
            if (mb_strtolower(trim($value)) === mb_strtolower($reason)) return $reason;
        }
        foreach (self::reasons() as $index=>$reason) {
            if (mb_strtolower(trim($value)) === mb_strtolower($reason) || trim($value) === (string)($index + 1)) return $reason;
        }
        return null;
    }

    static function reason_prompt() {
        $choices = [];
        foreach (self::reasons() as $index=>$label) {
            $choices[] = ($index + 1) . ') ' . $label;
        }
        return __('What is your appointment about? ', 'sbs-kalender-assistent') . implode(', ', $choices) . __('. Please enter only the category.', 'sbs-kalender-assistent');
    }

    static function begin($row, $message, $key, $choice) {
        $privacy = get_privacy_policy_url();
        if (!$privacy) return self::reply($row, $message, __('Online booking is currently unavailable.', 'sbs-kalender-assistent'));
        set_transient($key, ['choice'=>$choice], 15 * MINUTE_IN_SECONDS);
        $reply = self::reply($row, $message, __('Appointment on ', 'sbs-kalender-assistent') . self::label($choice['start']) . ' (' . ($choice['duration'] ?? 30) . __(' minutes). Information about the processing of your data is in the linked privacy policy. Please enter your name, for example “Name: Jane Doe”.', 'sbs-kalender-assistent'));
        $reply['sources'] = [['url'=>$privacy, 'title'=>__('Privacy policy', 'sbs-kalender-assistent')]];
        return $reply;
    }

    static function public_choice($start, $duration, $department = '', $employee = '') {
        if (!in_array($duration, self::durations(), true) || $start <= time() || $start > time() + 366 * DAY_IN_SECONDS) return null;
        $settings = self::settings();
        $date = self::date(wp_date('Y-m-d', $start));
        if (!$date || $date > (new DateTimeImmutable('today', wp_timezone()))->modify('+365 days')) return null;
        $slots = self::choices($date, 1, $settings, '', false, $duration, true, $department, $employee);
        return !empty($slots[$start]['free']) ? self::choice($start, $duration, $settings, $department, $employee) : null;
    }

    static function url() {
        return admin_url('admin.php?page=' . self::menu_slug());
    }

    static function menu_slug() {
        return class_exists('SBS_AI_Chatbot', false) ? 'sbskaas-calendar' : 'sbs-termin-kalender';
    }

    static function menu() {
 if(!current_user_can('manage_options') && SBS_Staff_Access::can('sbs_calendar_view')) {add_menu_page(__('SBS appointments', 'sbs-kalender-assistent'),__('SBS appointments', 'sbs-kalender-assistent'),'sbs_calendar_view',self::menu_slug(),array(__CLASS__,'page'),'dashicons-calendar');return;}

        if (!self::connected()) {
            add_menu_page(__('SBS Calendar Assistant', 'sbs-kalender-assistent'), __('SBS Calendar', 'sbs-kalender-assistent'), 'manage_options', self::menu_slug(), [__CLASS__, 'page'], 'dashicons-calendar-alt');
            return;
        }
        add_submenu_page('sbs-ba-connector', __('Appointment calendar', 'sbs-kalender-assistent'), __('Appointment calendar', 'sbs-kalender-assistent'), 'manage_options', self::menu_slug(), [__CLASS__, 'page']);
    }

    static function save() {
        if (!current_user_can('manage_options')) wp_die(__('Permission denied.', 'sbs-kalender-assistent'));
        check_admin_referer('sbskaas_save');
        $settings = ['staff'=>[], 'hours'=>[]];
        $staff = self::connected() ? self::staff() : SBSKAAS_Standalone::validated_staff();
        $businessHours = self::connected() ? null : SBSKAAS_Standalone::validated_hours();
        foreach ($staff as $id=>$person) {
            if (!empty($_POST['staff'][$id]) && !empty($person['active'])) $settings['staff'][$id] = 1;
        }
        foreach (self::days() as $day=>$label) {
            $from = sanitize_text_field(wp_unslash($_POST['hours'][$day]['from'] ?? ''));
            $to = sanitize_text_field(wp_unslash($_POST['hours'][$day]['to'] ?? ''));
            if ($from === '' && $to === '') continue;
            if (!self::valid_time($from) || !self::valid_time($to) || $from >= $to) {
                wp_die(__('Invalid time window for ', 'sbs-kalender-assistent') . esc_html($label) . '.');
            }
            $settings['hours'][$day] = ['from'=>$from, 'to'=>$to];
        }
        if ($businessHours === null) {
            // Keep a snapshot for standalone use if the companion is deactivated later.
            $businessHours = [];
            foreach (array_keys(self::days()) as $day) $businessHours[$day] = self::slots($day);
        }
        if (self::connected()) {
            $departments = [];
            $input = map_deep(wp_unslash($_POST['calendar_departments'] ?? []), 'sanitize_text_field');
            foreach ($staff as $id=>&$person) {
                if (!empty($person['active'])) $person['departments'] = self::departments($input[$id] ?? []);
                $departments[$id] = $person['departments'] ?? [];
            }
            unset($person);
            update_option('sbskaas_connector_departments', $departments, false);
        }
        update_option('sbskaas_staff', $staff, false);
        update_option('sbskaas_hours', $businessHours, false);
        update_option(self::OPTION, $settings, false);
        wp_safe_redirect(self::url());
        exit;
    }

    static function cancel() {
        if (!SBS_Staff_Access::can('sbs_calendar_manage')) wp_die(__('Permission denied.', 'sbs-kalender-assistent'));
        check_admin_referer('sbskaas_cancel');
        global $wpdb;
        $id = absint($_POST['id'] ?? 0);
        $lock = SBSKAAS_Reminders::lock($id);
        if ((string)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 3)', $lock)) !== '1') wp_die(__('Please try cancelling again.', 'sbs-kalender-assistent'));
        try {
            $cancelled = $wpdb->update(self::table(), ['cancelled'=>1, 'cancelled_at'=>time(), 'visitor'=>'', 'reason'=>'', 'contact'=>'',
                'reminder_email'=>'', 'reminder_consent_at'=>0, 'reminder_at'=>0, 'reminder_status'=>'', 'reminder_location'=>''],
                ['id'=>$id, 'cancelled'=>0], ['%d','%d','%s','%s','%s','%s','%d','%d','%s','%s'], ['%d','%d']);
            if ($cancelled === false) wp_die(__('The cancellation could not be saved. Please try again.', 'sbs-kalender-assistent'));
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
        SBSKAAS_Google::sync_one($id);
        wp_safe_redirect(self::url());
        exit;
    }

    static function staff_bookings_page() {
        SBS_Staff_Access::require_cap('sbs_calendar_view'); global $wpdb;
        $table = self::table();
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM %i WHERE cancelled=0 AND ends>%d ORDER BY starts',
            $table, time()
        ));
        echo '<div class="wrap"><h1>' . esc_html__('SBS appointments', 'sbs-kalender-assistent') . '</h1><table class="widefat striped"><tr><th>' . esc_html__('Appointment', 'sbs-kalender-assistent') . '</th><th>' . esc_html__('Staff member', 'sbs-kalender-assistent') . '</th><th>' . esc_html__('Visitor', 'sbs-kalender-assistent') . '</th><th>' . esc_html__('Reason', 'sbs-kalender-assistent') . '</th><th>' . esc_html__('Contact', 'sbs-kalender-assistent') . '</th><th>' . esc_html__('Action', 'sbs-kalender-assistent') . '</th></tr>';
        foreach($rows as $r) {echo '<tr><td>'.esc_html(wp_date('d.m.Y H:i',(int)$r->starts)).'</td><td>'.esc_html($r->staff_name).'</td><td>'.esc_html($r->visitor).'</td><td>'.esc_html($r->reason??'').'</td><td>'.esc_html($r->contact??'').'</td><td>';
        if(SBS_Staff_Access::can('sbs_calendar_manage')) { echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="sbskaas_cancel"><input type="hidden" name="id" value="'.(int)$r->id.'">';wp_nonce_field('sbskaas_cancel');echo '<button class="button">' . esc_html__('Cancel appointment', 'sbs-kalender-assistent') . '</button></form>'; }
        echo '</td></tr>'; }echo '</table></div>';
    }
    static function page() {
 if(!current_user_can('manage_options')) {self::staff_bookings_page();return;}
        if (!SBS_Staff_Access::can('sbs_calendar_view')) return;
        global $wpdb;
        $settings = self::settings();
        $table = self::table();
        $bookings = $wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE cancelled=0 AND ends>%d ORDER BY starts", $table, time()));
        echo '<div class="wrap"><h1>' . esc_html__('Appointment calendar', 'sbs-kalender-assistent') . '</h1>';
        echo '<p>' . esc_html__('SBS Calendar Assistant is free to use and does not require an SBS account. Developed by', 'sbs-kalender-assistent') . ' ' . '<a href="https://sturm-business-solutions.at/">Sturm Business Solutions</a>.</p>';
        SBSKAAS_Availability::fields();
        SBSKAAS_Google::fields();
        self::reason_fields();
        self::appointment_fields();
        SBSKAAS_Reminders::fields();
        echo '<h2>' . esc_html__('Appointment duration and departments', 'sbs-kalender-assistent') . '</h2><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="sbskaas_booking_options">';
        wp_nonce_field('sbskaas_booking_options');
        echo '<p><label>' . esc_html__('Appointment durations in minutes', 'sbs-kalender-assistent') . ' ' . '<input required name="durations" value="' . esc_attr(implode(', ', self::durations())) . '"></label> ' . esc_html__('Separate multiple values with commas.', 'sbs-kalender-assistent') . '</p>';
        foreach (self::department_labels() as $id=>$label) {
            echo '<p><label>' . esc_html__('Department name', 'sbs-kalender-assistent') . ' ' . '<input name="department_labels[' . esc_attr($id) . ']" value="' . esc_attr($label) . '"></label></p>';
        }
        echo '<p>' . esc_html__('Clear a department name to remove the department.', 'sbs-kalender-assistent') . '</p>';
        echo '<p><label>' . esc_html__('New departments, one per line', 'sbs-kalender-assistent') . '<br><textarea name="new_departments" rows="3"></textarea></label></p>';
        submit_button(__('Save appointment duration and departments', 'sbs-kalender-assistent'));
        echo '</form><h2>' . esc_html__('Bookable times', 'sbs-kalender-assistent') . '</h2>';
        echo '<p>' . esc_html__('Empty booking windows remain closed.', 'sbs-kalender-assistent') . '</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="sbskaas_save">';
        wp_nonce_field('sbskaas_save');
        echo '<p>Shortcode: <code>[sbskaas_calendar]</code></p>';
        if (!get_privacy_policy_url()) echo '<p><strong>' . esc_html__('Online booking disabled:', 'sbs-kalender-assistent') . '</strong> ' . esc_html__('Select a published privacy policy under Settings → Privacy and describe online booking in it.', 'sbs-kalender-assistent') . '</p>';
        if (self::connected()) echo '<p>' . esc_html__('Business hours, staff and absences are managed in Business Assistant.', 'sbs-kalender-assistent') . '</p>';
        else SBSKAAS_Standalone::fields();
        echo '<fieldset><legend>' . esc_html__('Bookable staff', 'sbs-kalender-assistent') . '</legend>';
        foreach (self::staff() as $id=>$person) {
            if (empty($person['active'])) continue;
            echo '<label><input type="checkbox" name="staff[' . esc_attr($id) . ']" value="1" ' . checked(!empty($settings['staff'][$id]), true, false) . '> ' . esc_html($person['name']) . '</label> ';
            if (self::connected()) self::department_fields('calendar_departments[' . $id . ']', $person['departments'] ?? []);
            echo '<br>';
        }
        echo '</fieldset><table class="form-table"><tbody>';
        foreach (self::days() as $day=>$label) {
            echo '<tr><th scope="row">' . esc_html($label) . '</th><td>';
            foreach (['from'=>__('From', 'sbs-kalender-assistent'),'to'=>__('Until', 'sbs-kalender-assistent')] as $field=>$caption) {
                echo '<label>' . esc_html($caption) . ' <input type="time" name="hours[' . esc_attr($day) . '][' . esc_attr($field) . ']" value="' . esc_attr($settings['hours'][$day][$field] ?? '') . '"></label> ';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table>';
        submit_button(__('Save bookable times', 'sbs-kalender-assistent'));
        echo '</form><h2>' . esc_html__('Upcoming appointments', 'sbs-kalender-assistent') . '</h2><table class="widefat striped"><thead><tr><th>' . esc_html__('Appointment', 'sbs-kalender-assistent') . '</th><th>' . esc_html__('Staff member', 'sbs-kalender-assistent') . '</th><th>' . esc_html__('Duration', 'sbs-kalender-assistent') . '</th><th>' . esc_html__('Booked for', 'sbs-kalender-assistent') . '</th><th>' . esc_html__('Appointment reason', 'sbs-kalender-assistent') . '</th><th>' . esc_html__('Appointment type', 'sbs-kalender-assistent') . '</th><th>' . esc_html__('Contact', 'sbs-kalender-assistent') . '</th><th>' . esc_html__('Reminder', 'sbs-kalender-assistent') . '</th><th>' . esc_html__('Action', 'sbs-kalender-assistent') . '</th></tr></thead><tbody>';
        foreach ($bookings ?: [] as $booking) {
            echo '<tr><td>' . esc_html(self::label((int)$booking->starts)) . '</td><td>' . esc_html($booking->staff_name) . '</td><td>' . (int)(($booking->ends - $booking->starts) / 60) . ' ' . esc_html__('min', 'sbs-kalender-assistent') . '</td><td>' . esc_html($booking->visitor) . '</td><td>' . esc_html($booking->reason ?? '') . '</td><td>' . esc_html(self::type_label($booking->appointment_type ?? '') ?: '–') . '</td><td>' . esc_html($booking->contact ?? '') . '</td><td>' . esc_html(SBSKAAS_Reminders::status($booking)) . '</td><td><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="sbskaas_cancel"><input type="hidden" name="id" value="' . esc_attr($booking->id) . '">';
            wp_nonce_field('sbskaas_cancel');
            echo '<button class="button" type="submit">' . esc_html__('Cancel appointment', 'sbs-kalender-assistent') . '</button></form></td></tr>';
        }
        if (!$bookings) echo '<tr><td colspan="9">' . esc_html__('No upcoming appointments.', 'sbs-kalender-assistent') . '</td></tr>';
        echo '</tbody></table></div>';
    }
}

register_activation_hook(__FILE__, ['SBSKAAS_Kalender', 'install']);
register_deactivation_hook(__FILE__, ['SBSKAAS_Kalender', 'deactivate']);
add_action(SBSKAAS_Kalender::CLEANUP, ['SBSKAAS_Kalender', 'delete_expired_bookings']);
add_action('admin_menu', ['SBSKAAS_Kalender', 'menu'], 30);
add_action('admin_post_sbskaas_appointment_options', ['SBSKAAS_Kalender', 'save_appointment_options']);
add_action('admin_post_sbskaas_reasons', ['SBSKAAS_Kalender', 'save_reasons']);
add_action('admin_post_sbskaas_booking_options', ['SBSKAAS_Kalender', 'save_booking_options']);
add_action('admin_post_sbskaas_save', ['SBSKAAS_Kalender', 'save']);
add_action('admin_post_sbskaas_cancel', ['SBSKAAS_Kalender', 'cancel']);
// Companion plugin owns this integration hook.
add_filter('sbs_ba_calendar_chat', ['SBSKAAS_Kalender', 'chat'], 10, 3);

require_once __DIR__ . '/availability.php';
require_once __DIR__ . '/google-calendar.php';
require_once __DIR__ . '/reminders.php';
require_once __DIR__ . '/standalone.php';
require_once __DIR__ . '/public-calendar.php';
add_action('admin_init', ['SBSKAAS_Kalender', 'upgrade']);


// Compatibility with released versions of the companion connector.
add_action('plugins_loaded', static function () {
    if (SBSKAAS_Kalender::connected() && !class_exists('SBS_Termin_Kalender', false)) {
        class_alias(SBSKAAS_Kalender::class, 'SBS_Termin_Kalender');
    }
}, 5);

// WordPress loads the locale selected for the website or current administrator.
add_action('init', static function () {
    load_plugin_textdomain('sbs-kalender-assistent', false, dirname(plugin_basename(__FILE__)) . '/languages');
}, 0);
