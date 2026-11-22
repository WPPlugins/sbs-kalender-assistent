<?php
/**
 * Plugin Name: SBS Kalender Assistent
 * Description: Kostenlose Terminbuchung mit Monats-, Wochen- und Tagesansicht für WordPress.
 * Author: Sturm Business Solutions
 * Author URI: https://sturm-business-solutions.at/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: sbs-kalender-assistent
 * Version: 1.0.3
 * Requires at least: 6.4
 * Requires PHP: 7.4
 */
if (!defined('ABSPATH')) exit;
require_once __DIR__.'/sbs-staff-access.php';
SBS_Staff_Access::register('calendar',array('sbs_calendar_view', 'sbs_calendar_manage'),array('sbs_calendar_view'));

final class SBSKAAS_Kalender {
    const DEPARTMENTS = ['geschaeftsfuehrung'=>'Geschäftsführung', 'vertrieb'=>'Vertrieb', 'kundendienst'=>'Kundendienst'];

    static function department_labels() {
        return (array)get_option('sbskaas_department_labels', self::DEPARTMENTS);
    }

    static function durations() {
        return (array)get_option('sbskaas_durations', [30, 60]);
    }

    static function save_booking_options() {
        if (!current_user_can('manage_options')) wp_die('Nicht berechtigt.');
        check_admin_referer('sbskaas_booking_options');
        $input = sanitize_text_field(wp_unslash($_POST['durations'] ?? ''));
        $minutes = preg_split('/[ ,;]+/', trim($input), -1, PREG_SPLIT_NO_EMPTY);
        if (!$minutes) wp_die('Bitte geben Sie mindestens eine Termindauer ein.');
        foreach ($minutes as $minute) {
            if (!preg_match('/^[1-9][0-9]{0,3}$/D', $minute) || (int)$minute > 1439) {
                wp_die('Bitte geben Sie ganze Minuten zwischen 1 und 1439 ein.');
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
            if ($key === 'alle' || isset($seen[$key])) wp_die('Bitte verwenden Sie eindeutige Abteilungsnamen. „Alle“ ist reserviert.');
            $seen[$key] = true;
        }
        update_option('sbskaas_durations', $durations, false);
        update_option('sbskaas_department_labels', $labels, false);
        wp_safe_redirect(self::url());
        exit;
    }

    static function appointment_options() {
        $defaults = [
            'types'=>self::TYPES,
            'location_name'=>'',
            'location_address'=>'',
            'location_directions'=>'',
        ];
        return array_replace($defaults, (array)get_option('sbskaas_appointment_options', []));
    }

    static function appointment_types() {
        return array_intersect_key((array)self::appointment_options()['types'], self::TYPES);
    }

    static function type_label($type) {
        return self::appointment_types()[$type] ?? self::TYPES[$type] ?? '';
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
        return 'Wie möchten Sie den Termin wahrnehmen? ' . implode(', ', $choices) . '.';
    }

    static function save_appointment_options() {
        if (!current_user_can('manage_options')) wp_die('Nicht berechtigt.');
        check_admin_referer('sbskaas_appointment_options');
        $input = map_deep(wp_unslash($_POST['appointment_options'] ?? []), 'sanitize_textarea_field');
        if (!is_array($input)) wp_die('Bitte prüfen Sie die Termineinstellungen.');
        $types = [];
        foreach (self::TYPES as $type=>$default) {
            if (empty($input['enabled'][$type])) continue;
            $label = sanitize_text_field($input['labels'][$type] ?? $default);
            if ($label === '' || mb_strlen($label) > 80) wp_die('Bitte geben Sie eine Terminart mit höchstens 80 Zeichen ein.');
            $types[$type] = $label;
        }
        if (!$types) wp_die('Bitte aktivieren Sie mindestens eine Terminart.');
        $normalized = array_map('mb_strtolower', array_values($types));
        if (count(array_unique($normalized)) !== count($normalized)) wp_die('Bitte verwenden Sie eindeutige Bezeichnungen für die Terminarten.');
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
        echo '<h2>Terminarten und Standort</h2><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="sbskaas_appointment_options">';
        wp_nonce_field('sbskaas_appointment_options');
        echo '<p>Wählen Sie die angebotenen Terminarten. Die Bezeichnungen können Sie an Ihren Betrieb anpassen.</p>';
        foreach (self::TYPES as $type=>$default) {
            echo '<p><label><input type="checkbox" name="appointment_options[enabled][' . esc_attr($type) . ']" value="1" '
                . checked(isset($enabled[$type]), true, false) . '> ' . esc_html($default) . '</label> ';
            echo '<label>Bezeichnung <input maxlength="80" name="appointment_options[labels][' . esc_attr($type) . ']" value="'
                . esc_attr($enabled[$type] ?? $default) . '"></label></p>';
        }
        echo '<h3>Standort für Vor-Ort-Termine</h3>';
        echo '<p>Mit hinterlegter Adresse werden Vor-Ort-Termine direkt an diesem Standort gebucht. Ohne Adresse wird wie bisher ein Rückruf zur Ortsvereinbarung angefragt.</p>';
        echo '<p><label>Standortbezeichnung, z. B. Praxis oder Salon<br><input class="regular-text" name="appointment_options[location_name]" value="' . esc_attr($options['location_name']) . '"></label></p>';
        echo '<p><label>Vollständige Anbieteradresse<br><textarea class="large-text" rows="3" name="appointment_options[location_address]">' . esc_textarea($options['location_address']) . '</textarea></label></p>';
        echo '<p><label>Anfahrtshinweis (optional)<br><textarea class="large-text" rows="2" name="appointment_options[location_directions]">' . esc_textarea($options['location_directions']) . '</textarea></label></p>';
        submit_button('Terminarten und Standort speichern');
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
        wp_add_privacy_policy_content('SBS Kalender Assistent',
            '<p>Die Online-Terminbuchung verarbeitet den angegebenen Namen, Terminzeit, Dauer, Terminkategorie, Terminart, je nach Terminart E-Mail-Adresse, Telefonnummer oder WhatsApp-Nummer und die Zuordnung zum zuständigen Mitarbeiter. Die Angaben werden in dieser WordPress-Installation gespeichert. Bei Auswahl eines WhatsApp-Anrufs wird die ausdrückliche Zustimmung zur Kontaktaufnahme über WhatsApp für den gewählten Termin erfasst. Bei einer Buchung im Chat werden die Buchungsschritte lokal verarbeitet. Buchungen und Termingründe sind im Administrationsbereich sichtbar.</p>'
            . '<p>Nur auf ausdrücklichen Wunsch bei der Buchung wird eine E-Mail-Erinnerung versendet. Dafür werden die angegebene E-Mail-Adresse, der Zeitpunkt der Zustimmung, der gewählte Erinnerungszeitpunkt und der Versandstatus gespeichert. Bei einer Stornierung werden die Erinnerungsadresse und die Zustimmung entfernt. Bereits bestehende Buchungen erhalten keine automatische Erinnerung.</p>'
            . '<p>Die Kalendereinträge werden beim täglichen Löschlauf gelöscht, sobald seit dem Terminende oder der Stornierung 30 Tage vergangen sind. Bei einer Stornierung werden Name, Terminkategorie und Kontaktdaten bereits unmittelbar aus dem Kalendereintrag entfernt. Ergänzen Sie für Ihre Website die Rechtsgrundlage, Empfänger und gegebenenfalls zusätzliche Datenflüsse.</p>');
    }

    static function schedule_cleanup() {
        SBSKAAS_Reminders::schedule();
        if (!wp_next_scheduled(self::CLEANUP)) wp_schedule_event(time(), 'daily', self::CLEANUP);
    }

    static function deactivate() {
        wp_clear_scheduled_hook(self::CLEANUP);
        wp_clear_scheduled_hook(SBSKAAS_Reminders::HOOK);
    }

    static function delete_expired_bookings() {
        if (get_option('sbskaas_schema') !== '5') return;
        global $wpdb;
        $table = self::table();
        $cutoff = time() - self::RETENTION_DAYS * DAY_IN_SECONDS;
        $wpdb->query($wpdb->prepare(
            "DELETE FROM %i WHERE (cancelled=0 AND ends<=%d)
                OR (cancelled=1 AND cancelled_at>0 AND cancelled_at<=%d)",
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

    static function eligible($staff, $start, $settings, $duration = 30) {
        $person = self::staff()[$staff] ?? [];
        $date = wp_date('Y-m-d', $start);
        $end = $start + $duration * 60;
        if (empty($settings['staff'][$staff]) || empty($person['active']) || $start <= time()
            || wp_date('Y-m-d', $end) !== $date || wp_date('Z', $start) !== wp_date('Z', $end)) return false;
        if (!empty($person['absence_from']) && !empty($person['absence_to'])
            && $person['absence_from'] <= $date && $date <= $person['absence_to']) return false;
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
            "SELECT id FROM %i WHERE staff=%s AND cancelled=0 AND starts<%d AND ends>%d LIMIT 1",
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
                || !self::eligible($staff, $start, self::settings(), $duration) || self::busy($staff, $start, $duration)) return 'unavailable';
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
        return 'ok';
    }

    static function notify_staff($email, $start, $duration, $type) {
        if (!is_email($email)) return;
        $subject = $type === 'onsite' && !self::onsite_location() ? 'Neue Vor-Ort-Terminanfrage' : 'Neue Terminbuchung';
        $lines = [
            $subject . ' im SBS Kalender Assistenten.',
            '',
            'Zeitpunkt: ' . self::label($start),
            'Dauer: ' . $duration . ' Minuten',
            'Terminart: ' . self::type_label($type),
        ];
        if ($type === 'onsite') $lines[] = self::onsite_location() ?: 'Bitte rufen Sie zurück, um Ort und Details zu vereinbaren.';
        $lines[] = '';
        $lines[] = 'Termindetails im WordPress-Dashboard: ' . self::url();
        wp_mail($email, $subject, implode("\n", $lines));
    }

    static function label($start) {
        return wp_date('l, d.m.Y, H:i', $start) . ' Uhr';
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
        if (preg_match('/^Termin buchen #(\d{1,12}) ([1-9][0-9]{0,3})(?: ([a-z0-9_-]+|-) ([a-z0-9_-]+|-))?$/D', $message, $slot)) {
            $choice = self::public_choice((int)$slot[1], (int)$slot[2],
                ($slot[3] ?? '-') === '-' ? '' : $slot[3], ($slot[4] ?? '-') === '-' ? '' : $slot[4]);
            if (!$choice) return self::reply($row, $message, 'Dieser Termin ist nicht mehr frei. Bitte wählen Sie einen anderen Termin.');
            if ($row->dialog_state && get_privacy_policy_url()) {
                global $wpdb;
                $updated = $wpdb->update(SBS_BA_Local_Staff::table(), ['dialog_state'=>''], ['id'=>$row->id]);
                if ($updated === false) return self::reply($row, $message, 'Die Buchung konnte gerade nicht gestartet werden.');
            }
            return self::begin($row, $message, $key, $choice);
        }
        if ($state && ($messageLower === 'abbrechen' || ($messageLower === 'nein' && !(isset($state['contact']) && empty($state['reminder_done']))))) {
            delete_transient($key);
            return self::reply($row, $message, 'Der Buchungsvorgang wurde beendet.');
        }
        if ($state && isset($state['contact']) && empty($state['reminder_done'])) {
            return self::reply($row, $message, SBSKAAS_Reminders::chat_step($key, $state, $message));
        }
        if ($state && isset($state['contact']) && self::is_whatsapp($state['type']) && $messageLower !== 'whatsapp bestätigen') {
            return self::reply($row, $message, self::WHATSAPP_PROMPT);
        }
        if ($state && isset($state['contact']) && $messageLower === (self::is_whatsapp($state['type']) ? 'whatsapp bestätigen' : 'bestätigen')) {
            if (!get_privacy_policy_url()) return self::reply($row, $message, 'Die Online-Buchung ist derzeit nicht freigeschaltet.');
            $status = self::book($state['choice'], $state['name'], $state['reason'], $state['type'], $state['contact'], $state['reminder'] ?? []);
            if ($status === 'reminder_invalid') {
                $state['reminder'] = [];
                set_transient($key, $state, 15 * MINUTE_IN_SECONDS);
                return self::reply($row, $message, 'Der Erinnerungszeitpunkt ist inzwischen verstrichen. Sie können den Termin ohne Erinnerung buchen. ' . self::confirmation_prompt($state));
            }
            if ($status === 'limited') return self::reply($row, $message, self::BOOKING_LIMIT_MESSAGE);
            if ($status === 'retry') return self::reply($row, $message, 'Der Kalender konnte die Buchung gerade nicht prüfen. Bitte versuchen Sie es erneut mit „Bestätigen“.');
            delete_transient($key);
            return self::reply($row, $message, $status === 'ok'
                ? self::confirmation($state['type'], self::label($state['choice']['start']))
                : 'Dieser Termin ist inzwischen nicht mehr verfügbar. Schreiben Sie „Termin buchen“, um neue Zeiten zu sehen.');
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

        $intent = preg_match('/\b(?:termin\s+(?:buchen|vereinbaren|ausmachen|reservieren|machen)|(?:möchte|brauche|suche|will|gerne)\b.{0,40}\b(?:einen\s+)?termin|freie\s+termine)\b/ui', $message);
        $hasDate = preg_match('/\b\d{1,2}\.\d{1,2}\.\d{4}\b|\b\d{4}-\d{2}-\d{2}\b/u', $message, $matches);
        $durations = self::durations();
        $duration = $state['duration'] ?? $durations[0];
        if (!in_array($duration, $durations, true)) $duration = $durations[0];
        $hasDuration = preg_match('/\b([1-9][0-9]{0,3})\s*min(?:uten)?\b|\b(?:eine|1)\s+stunde\b/ui', $message, $length);
        if ($hasDuration) $duration = !empty($length[1]) ? (int)$length[1] : 60;
        $department = $state['department'] ?? '';
        $departmentMessage = preg_match('/^Abteilung:\s*(.+)$/iu', trim($message), $departmentMatch);
        if ($departmentMessage) $department = '';
        if ($intent || $departmentMessage) {
            foreach (self::department_labels() as $id=>$label) {
                if (($departmentMessage ? mb_strtolower(trim($departmentMatch[1])) === mb_strtolower($label) : preg_match('/(?<![\p{L}\p{N}])' . preg_quote($label, '/') . '(?![\p{L}\p{N}])/iu', $message))) {
                    $department = $id;
                    break;
                }
            }
        }
        if ($departmentMessage && $department === '' && mb_strtolower(trim($departmentMatch[1])) !== 'alle') {
            return self::reply($row, $message, 'Verfügbare Abteilungen: ' . implode(', ', self::department_labels()) . '. Mit „Abteilung: Alle“ suchen Sie ohne Abteilungsfilter.');
        }
        $departmentHint = '';
        foreach (self::booking_staff() as $person) {
            if (!empty($person['departments'])) {
                $departmentHint = "\nSchreiben Sie „Abteilung:“ und den gewünschten Namen. Zur Auswahl: " . implode(", ", self::department_labels()) . ". Mit „Abteilung: Alle“ suchen Sie wieder in allen Abteilungen.";
                break;
            }
        }
        if (!$intent && !$departmentMessage && !($state && ($hasDate || $hasDuration))) {
            if (!$state) return $result;
            if (isset($state['reason'])) $hint = 'Bitte schreiben Sie „Bestätigen“ oder „Abbrechen“.';
            elseif (isset($state['choice'])) $hint = 'Bitte schreiben Sie „Name: Ihr Name“ oder „Abbrechen“.';
            elseif (isset($state['choices'])) $hint = 'Bitte wählen Sie die Nummer eines angebotenen Termins, nennen Sie ein anderes Datum oder schreiben Sie „Abbrechen“.';
            else $hint = 'Bitte nennen Sie ein Datum im Format TT.MM.JJJJ oder schreiben Sie „Abbrechen“.';
            return self::reply($row, $message, $hint);
        }
        if (!in_array($duration, $durations, true)) {
            return self::reply($row, $message, 'Bitte wählen Sie eine angebotene Dauer in Minuten: ' . implode(', ', $durations) . '.');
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
        } elseif (preg_match('/\bübermorgen\b/ui', $message)) {
            $first = $today->modify('+2 days');
            $days = 1;
        } elseif (preg_match('/\bmorgen\b/ui', $message)) {
            $first = $today->modify('+1 day');
            $days = 1;
        } elseif (preg_match('/\bnächste[nr]?\s+woche\b/ui', $message)) {
            $first = $today->modify('next monday');
            $days = 7;
        } elseif (preg_match('/\b(?:montag|dienstag|mittwoch|donnerstag|freitag|samstag|sonntag)\b|\d{1,2}\.\s*\d{1,2}\./ui', $message)) {
            set_transient($key, ['awaiting_date'=>true, 'duration'=>$duration, 'department'=>$department], 15 * MINUTE_IN_SECONDS);
            return self::reply($row, $message, 'Bitte nennen Sie das gewünschte Datum mit Jahr, zum Beispiel im Format TT.MM.JJJJ.');
        }
        if (!$first || $first < $today || $first > $today->modify('+365 days')) {
            set_transient($key, ['awaiting_date'=>true, 'duration'=>$duration, 'department'=>$department], 15 * MINUTE_IN_SECONDS);
            return self::reply($row, $message, 'Bitte nennen Sie ein gültiges Datum innerhalb der nächsten 365 Tage im Format TT.MM.JJJJ.');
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
            return self::reply($row, $message, 'Für diesen Zeitraum sind keine Termine frei. Bitte nennen Sie ein anderes Datum im Format TT.MM.JJJJ.' . $departmentHint);
        }
        set_transient($key, ['choices'=>$choices, 'duration'=>$duration, 'date'=>$first->format('Y-m-d'), 'days'=>$days, 'department'=>$department], 15 * MINUTE_IN_SECONDS);
        $lines = [];
        foreach ($choices as $index=>$choice) $lines[] = ($index + 1) . ') ' . self::label($choice['start']);
        return self::reply($row, $message, "Diese Termine sind frei (je $duration Minuten):\n" . implode("\n", $lines) . "\nBitte antworten Sie mit der Nummer des gewünschten Termins. Verfügbare Dauer in Minuten: " . implode(", ", $durations) . "." . $departmentHint);
    }

    static function confirmation_prompt($state) {
        $choice = $state['choice'];
        $text = self::type_label($state['type']) . ' am ' . self::label($choice['start']) . ' (' . ($choice['duration'] ?? 30) . ' Minuten). ';
        if ($state['type'] === 'onsite' && self::onsite_location()) $text .= self::onsite_location() . "\n";
        if (!empty($state['reminder']['opt_in'])) $text .= 'Gewünschte E-Mail-Erinnerung an ' . $state['reminder']['email'] . '. ';
        if (self::is_whatsapp($state['type'])) return $text . self::WHATSAPP_PROMPT;
        return $text . ($state['type'] === 'onsite' && !self::onsite_location()
            ? 'Schreiben Sie „Bestätigen“, um den Vor-Ort-Termin anzufragen, oder „Abbrechen“.'
            : 'Schreiben Sie „Bestätigen“, um verbindlich zu buchen, oder „Abbrechen“.');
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
            if ($value === $key || $value === mb_strtolower($label) || $value === mb_strtolower(self::TYPES[$key])) return $key;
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
        if (self::is_whatsapp($type)) return 'Bitte geben Sie Ihre WhatsApp-Nummer mit Ländervorwahl an.';
        if ($type === 'video') return 'Bitte geben Sie Ihre E-Mail-Adresse für die Einladung zum Videocall ein.';
        if ($type === 'onsite') return self::onsite_location() ? 'Der Termin findet hier statt: ' . self::onsite_location() . "\nBitte geben Sie Ihre Telefonnummer für Rückfragen an." : 'Bitte geben Sie Ihre Telefonnummer an. Wir rufen Sie zurück, um Ort und Details persönlich zu vereinbaren.';
        return 'Bitte geben Sie die Telefonnummer an, unter der wir Sie zum Termin erreichen.';
    }

    static function confirmation($type, $label) {
        if ($type === 'onsite' && self::onsite_location()) return self::type_label($type) . ' am ' . $label . ' ist verbindlich gebucht.' . "\nStandort: " . self::onsite_location();
        if ($type === 'onsite') return 'Ihre Anfrage für einen Vor-Ort-Termin am ' . $label . ' wurde erfasst. Wir rufen Sie zurück, um Ort und Details zu vereinbaren.';
        return self::type_label($type) . ' am ' . $label . ' ist verbindlich gebucht.';
    }

    const REASONS = ['Erstgespräch', 'Beratung', 'Support', 'Sonstiges'];

    static function reasons() {
        return (array)get_option('sbskaas_reasons', self::REASONS);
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
        if (!current_user_can('manage_options')) wp_die('Nicht berechtigt.');
        check_admin_referer('sbskaas_reasons');
        $input = sanitize_textarea_field(wp_unslash($_POST['reasons'] ?? ''));
        $reasons = self::parse_reasons($input);
        if ($reasons === null) wp_die('Bitte geben Sie mindestens eine eindeutige Terminkategorie ein, mit höchstens 190 Zeichen je Kategorie.');
        update_option('sbskaas_reasons', $reasons, false);
        wp_safe_redirect(self::url());
        exit;
    }

    static function reason_fields() {
        echo '<h2>Terminkategorien</h2><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="sbskaas_reasons">';
        wp_nonce_field('sbskaas_reasons');
        echo '<p>Geben Sie eine Kategorie pro Zeile ein, zum Beispiel Massage, Haarschnitt oder Erstuntersuchung. Anzahl und Texte bestimmen Sie selbst. Mindestens eine Kategorie ist erforderlich; jede Bezeichnung darf höchstens 190 Zeichen enthalten. Die Reihenfolge gilt auch für die nummerierte Auswahl im Chat.</p>';
        echo '<p><label>Terminkategorien<br><textarea class="large-text" rows="6" name="reasons" required>' . esc_textarea(implode("\n", self::reasons())) . '</textarea></label></p>';
        submit_button('Terminkategorien speichern');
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
        return 'Worum geht es bei Ihrem Termin? ' . implode(', ', $choices) . '. Bitte nennen Sie nur die Kategorie.';
    }

    static function begin($row, $message, $key, $choice) {
        $privacy = get_privacy_policy_url();
        if (!$privacy) return self::reply($row, $message, 'Die Online-Buchung ist derzeit nicht freigeschaltet.');
        set_transient($key, ['choice'=>$choice], 15 * MINUTE_IN_SECONDS);
        $reply = self::reply($row, $message, 'Termin am ' . self::label($choice['start']) . ' (' . ($choice['duration'] ?? 30) . ' Minuten). Informationen zur Verarbeitung Ihrer Angaben finden Sie in der verlinkten Datenschutzerklärung. Bitte geben Sie Ihren Namen ein, zum Beispiel „Name: Maria Muster“.');
        $reply['sources'] = [['url'=>$privacy, 'title'=>'Datenschutzerklärung']];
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
 if(!current_user_can('manage_options') && SBS_Staff_Access::can('sbs_calendar_view')) {add_menu_page('SBS Termine','SBS Termine','sbs_calendar_view',self::menu_slug(),array(__CLASS__,'page'),'dashicons-calendar');return;}

        if (!self::connected()) {
            add_menu_page('SBS Kalender Assistent', 'SBS Kalender', 'manage_options', self::menu_slug(), [__CLASS__, 'page'], 'dashicons-calendar-alt');
            return;
        }
        add_submenu_page('sbs-ba-connector', 'Terminkalender', 'Terminkalender', 'manage_options', self::menu_slug(), [__CLASS__, 'page']);
    }

    static function save() {
        if (!current_user_can('manage_options')) wp_die('Nicht berechtigt.');
        check_admin_referer('sbskaas_save');
        $settings = ['staff'=>[], 'hours'=>[]];
        $staff = self::connected() ? self::staff() : SBSKAAS_Standalone::validated_staff();
        $businessHours = self::connected() ? null : SBSKAAS_Standalone::validated_hours();
        foreach ($staff as $id=>$person) {
            if (!empty($_POST['staff'][$id]) && !empty($person['active'])) $settings['staff'][$id] = 1;
        }
        foreach (self::DAYS as $day=>$label) {
            $from = sanitize_text_field(wp_unslash($_POST['hours'][$day]['from'] ?? ''));
            $to = sanitize_text_field(wp_unslash($_POST['hours'][$day]['to'] ?? ''));
            if ($from === '' && $to === '') continue;
            if (!self::valid_time($from) || !self::valid_time($to) || $from >= $to) {
                wp_die('Ungültiges Zeitfenster für ' . esc_html($label) . '.');
            }
            $settings['hours'][$day] = ['from'=>$from, 'to'=>$to];
        }
        if ($businessHours === null) {
            // Keep a snapshot for standalone use if the companion is deactivated later.
            $businessHours = [];
            foreach (array_keys(self::DAYS) as $day) $businessHours[$day] = self::slots($day);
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
        if (!SBS_Staff_Access::can('sbs_calendar_manage')) wp_die('Nicht berechtigt.');
        check_admin_referer('sbskaas_cancel');
        global $wpdb;
        $id = absint($_POST['id'] ?? 0);
        $lock = SBSKAAS_Reminders::lock($id);
        if ((string)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 3)', $lock)) !== '1') wp_die('Bitte versuchen Sie die Stornierung erneut.');
        try {
            $cancelled = $wpdb->update(self::table(), ['cancelled'=>1, 'cancelled_at'=>time(), 'visitor'=>'', 'reason'=>'', 'contact'=>'',
                'reminder_email'=>'', 'reminder_consent_at'=>0, 'reminder_at'=>0, 'reminder_status'=>'', 'reminder_location'=>''],
                ['id'=>$id, 'cancelled'=>0], ['%d','%d','%s','%s','%s','%s','%d','%d','%s','%s'], ['%d','%d']);
            if ($cancelled === false) wp_die('Die Stornierung konnte nicht gespeichert werden. Bitte versuchen Sie es erneut.');
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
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
        echo '<div class="wrap"><h1>SBS Termine</h1><table class="widefat striped"><tr><th>Termin</th><th>Mitarbeiter</th><th>Besucher</th><th>Grund</th><th>Kontakt</th><th>Aktion</th></tr>';
        foreach($rows as $r) {echo '<tr><td>'.esc_html(wp_date('d.m.Y H:i',(int)$r->starts)).'</td><td>'.esc_html($r->staff_name).'</td><td>'.esc_html($r->visitor).'</td><td>'.esc_html($r->reason??'').'</td><td>'.esc_html($r->contact??'').'</td><td>';
        if(SBS_Staff_Access::can('sbs_calendar_manage')) { echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="sbskaas_cancel"><input type="hidden" name="id" value="'.(int)$r->id.'">';wp_nonce_field('sbskaas_cancel');echo '<button class="button">Termin absagen</button></form>'; }
        echo '</td></tr>'; }echo '</table></div>';
    }
    static function page() {
 if(!current_user_can('manage_options')) {self::staff_bookings_page();return;}
        if (!SBS_Staff_Access::can('sbs_calendar_view')) return;
        global $wpdb;
        $settings = self::settings();
        $table = self::table();
        $bookings = $wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE cancelled=0 AND ends>%d ORDER BY starts", $table, time()));
        echo '<div class="wrap"><h1>Terminkalender</h1>';
        echo '<p>Der SBS Kalender Assistent ist kostenlos und ohne SBS-Konto nutzbar. Eine Entwicklung von <a href="https://sturm-business-solutions.at/">Sturm Business Solutions</a>.</p>';
        self::reason_fields();
        self::appointment_fields();
        SBSKAAS_Reminders::fields();
        echo '<h2>Termindauer und Abteilungen</h2><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="sbskaas_booking_options">';
        wp_nonce_field('sbskaas_booking_options');
        echo '<p><label>Termindauern in Minuten <input required name="durations" value="' . esc_attr(implode(', ', self::durations())) . '"></label> Mehrere Werte mit Komma trennen.</p>';
        foreach (self::department_labels() as $id=>$label) {
            echo '<p><label>Abteilungsname <input name="department_labels[' . esc_attr($id) . ']" value="' . esc_attr($label) . '"></label></p>';
        }
        echo '<p>Zum Entfernen einer Abteilung den Namen leeren.</p>';
        echo '<p><label>Neue Abteilungen, eine pro Zeile<br><textarea name="new_departments" rows="3"></textarea></label></p>';
        submit_button('Termindauer und Abteilungen speichern');
        echo '</form><h2>Buchbare Zeiten</h2>';
        echo '<p>Leere Buchungsfenster bleiben geschlossen.</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="sbskaas_save">';
        wp_nonce_field('sbskaas_save');
        echo '<p>Shortcode: <code>[sbskaas_calendar]</code></p>';
        if (!get_privacy_policy_url()) echo '<p><strong>Online-Buchung gesperrt:</strong> Bitte unter Einstellungen → Datenschutz eine veröffentlichte Datenschutzerklärung auswählen und die Online-Terminbuchung darin beschreiben.</p>';
        if (self::connected()) echo '<p>Geschäftszeiten, Mitarbeiter und Abwesenheiten werden im Business Assistant verwaltet.</p>';
        else SBSKAAS_Standalone::fields();
        echo '<fieldset><legend>Buchbare Mitarbeiter</legend>';
        foreach (self::staff() as $id=>$person) {
            if (empty($person['active'])) continue;
            echo '<label><input type="checkbox" name="staff[' . esc_attr($id) . ']" value="1" ' . checked(!empty($settings['staff'][$id]), true, false) . '> ' . esc_html($person['name']) . '</label> ';
            if (self::connected()) self::department_fields('calendar_departments[' . $id . ']', $person['departments'] ?? []);
            echo '<br>';
        }
        echo '</fieldset><table class="form-table"><tbody>';
        foreach (self::DAYS as $day=>$label) {
            echo '<tr><th scope="row">' . esc_html($label) . '</th><td>';
            foreach (['from'=>'Von','to'=>'Bis'] as $field=>$caption) {
                echo '<label>' . esc_html($caption) . ' <input type="time" name="hours[' . esc_attr($day) . '][' . esc_attr($field) . ']" value="' . esc_attr($settings['hours'][$day][$field] ?? '') . '"></label> ';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table>';
        submit_button('Buchbare Zeiten speichern');
        echo '</form><h2>Anstehende Termine</h2><table class="widefat striped"><thead><tr><th>Termin</th><th>Mitarbeiter</th><th>Dauer</th><th>Gebucht für</th><th>Termingrund</th><th>Terminart</th><th>Kontakt</th><th>Erinnerung</th><th>Aktion</th></tr></thead><tbody>';
        foreach ($bookings ?: [] as $booking) {
            echo '<tr><td>' . esc_html(self::label((int)$booking->starts)) . '</td><td>' . esc_html($booking->staff_name) . '</td><td>' . (int)(($booking->ends - $booking->starts) / 60) . ' Min.</td><td>' . esc_html($booking->visitor) . '</td><td>' . esc_html($booking->reason ?? '') . '</td><td>' . esc_html(self::type_label($booking->appointment_type ?? '') ?: '–') . '</td><td>' . esc_html($booking->contact ?? '') . '</td><td>' . esc_html(SBSKAAS_Reminders::status($booking)) . '</td><td><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="sbskaas_cancel"><input type="hidden" name="id" value="' . esc_attr($booking->id) . '">';
            wp_nonce_field('sbskaas_cancel');
            echo '<button class="button" type="submit">Termin stornieren</button></form></td></tr>';
        }
        if (!$bookings) echo '<tr><td colspan="9">Keine anstehenden Termine.</td></tr>';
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
