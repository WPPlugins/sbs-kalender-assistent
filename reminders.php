<?php
if (!defined('ABSPATH')) exit;

final class SBSKAAS_Reminders {
    const HOOK = 'sbskaas_send_due_reminders';
    const INTERVAL = 'sbskaas_five_minutes';

    static function hours() {
        return max(1, min(168, (int)get_option('sbskaas_reminder_hours', 24)));
    }

    static function available($start) {
        return $start - self::hours() * HOUR_IN_SECONDS > time();
    }

    static function label() {
        $hours = self::hours();
        return 'Ich möchte ' . $hours . ($hours === 1 ? ' Stunde' : ' Stunden') . ' vor meinem Termin eine Erinnerung per E-Mail erhalten.';
    }

    static function prepare($input, $start) {
        $empty = ['reminder_email'=>'', 'reminder_consent_at'=>0, 'reminder_at'=>0, 'reminder_status'=>'', 'reminder_location'=>''];
        if (($input['opt_in'] ?? false) !== true) return $empty;
        if (isset($input['hours']) && (int)$input['hours'] !== self::hours()) return false;
        $email = trim($input['email'] ?? '');
        if (strlen($email) > 190 || !is_email($email) || !self::available($start)) return false;
        return [
            'reminder_email'=>$email,
            'reminder_consent_at'=>time(),
            'reminder_at'=>$start - self::hours() * HOUR_IN_SECONDS,
            'reminder_status'=>'pending',
            'reminder_location'=>SBSKAAS_Kalender::onsite_location(),
        ];
    }

    static function save() {
        if (!current_user_can('manage_options')) wp_die('Nicht berechtigt.');
        check_admin_referer('sbskaas_reminders');
        $hours = sanitize_text_field(wp_unslash($_POST['reminder_hours'] ?? ''));
        if (!preg_match('/^[1-9][0-9]{0,2}$/D', $hours) || (int)$hours > 168) {
            wp_die('Bitte geben Sie eine ganze Stundenzahl zwischen 1 und 168 ein.');
        }
        update_option('sbskaas_reminder_hours', (int)$hours, false);
        wp_safe_redirect(SBSKAAS_Kalender::url());
        exit;
    }

    static function fields() {
        echo '<h2>Freiwillige E-Mail-Erinnerung</h2><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="sbskaas_reminders">';
        wp_nonce_field('sbskaas_reminders');
        echo '<p><label>Erinnerung <input type="number" name="reminder_hours" min="1" max="168" step="1" required value="' . esc_attr(self::hours()) . '"> Stunden vor dem Termin anbieten</label></p>';
        echo '<p>Kunden wählen die Erinnerung bei jeder Buchung selbst. Das Kontrollkästchen ist nicht vorausgewählt. Eine E-Mail-Adresse ist nur für die gewählte Erinnerung zusätzlich erforderlich. Kurzfristige Buchungen bleiben ohne Erinnerung möglich.</p>';
        echo '<p>Die Einstellung gilt für neue Buchungen. Bereits gewählte Erinnerungszeitpunkte bleiben erhalten. Der Versand verwendet WordPress und Ihre bestehende E-Mail-Konfiguration. Für pünktliche Erinnerungen sollte der Hoster WP-Cron regelmäßig aufrufen.</p>';
        submit_button('Erinnerungseinstellung speichern');
        echo '</form>';
    }

    static function schedules($schedules) {
        $schedules[self::INTERVAL] = ['interval'=>5 * MINUTE_IN_SECONDS, 'display'=>'SBS Kalender: alle fünf Minuten'];
        return $schedules;
    }

    static function schedule() {
        if (!wp_next_scheduled(self::HOOK)) wp_schedule_event(time(), self::INTERVAL, self::HOOK);
    }

    static function status($booking) {
        $labels = ['pending'=>'Geplant', 'sending'=>'Versand gestartet – Status prüfen', 'sent'=>'An Mailversand übergeben', 'failed'=>'Versand fehlgeschlagen'];
        if (empty($booking->reminder_consent_at)) return 'Nicht gewünscht';
        if (($booking->reminder_status ?? '') === 'pending' && (int)$booking->starts <= time()) return 'Termin bereits begonnen – nicht versendet';
        return $labels[$booking->reminder_status ?? ''] ?? 'Nicht gewünscht';
    }

    static function chat_start($key, $state) {
        $state['reminder'] = [];
        $state['reminder_stage'] = 'choice';
        $state['reminder_hours'] = self::hours();
        $state['reminder_done'] = !self::available($state['choice']['start']);
        set_transient($key, $state, 15 * MINUTE_IN_SECONDS);
        return $state['reminder_done'] ? SBSKAAS_Kalender::confirmation_prompt($state) : self::chat_question();
    }

    static function chat_question() {
        return 'Möchten Sie ' . self::hours() . ' Stunden vor Ihrem Termin eine Erinnerung per E-Mail erhalten? Antworten Sie mit „Ja“ oder „Nein“. Die Buchung ist auch ohne Erinnerung möglich.';
    }

    static function chat_step($key, $state, $message) {
        if (!self::available($state['choice']['start'])) return self::chat_start($key, $state);
        $answer = mb_strtolower(trim($message));
        if ($answer === 'nein') {
            $state['reminder'] = [];
            $state['reminder_done'] = true;
        } elseif (($state['reminder_stage'] ?? 'choice') === 'choice') {
            if ($answer !== 'ja') return self::chat_question();
            $state['reminder_stage'] = 'email';
            if ($state['type'] === 'video' && is_email($state['contact'])) {
                $state['reminder'] = ['opt_in'=>true, 'email'=>$state['contact'], 'hours'=>$state['reminder_hours'] ?? self::hours()];
                $state['reminder_done'] = true;
            }
        } else {
            $email = trim($message);
            if (strlen($email) > 190 || !is_email($email)) return 'Bitte geben Sie eine gültige E-Mail-Adresse für die gewünschte Erinnerung ein oder schreiben Sie „Nein“, um ohne Erinnerung fortzufahren.';
            $state['reminder'] = ['opt_in'=>true, 'email'=>$email, 'hours'=>$state['reminder_hours'] ?? self::hours()];
            $state['reminder_done'] = true;
        }
        set_transient($key, $state, 15 * MINUTE_IN_SECONDS);
        return !empty($state['reminder_done']) ? SBSKAAS_Kalender::confirmation_prompt($state)
            : 'Bitte geben Sie Ihre E-Mail-Adresse für die gewünschte Erinnerung ein. Mit „Nein“ können Sie ohne Erinnerung fortfahren.';
    }

    static function run() {
        if (get_option('sbskaas_schema') !== '5') return;
        global $wpdb;
        $table = SBSKAAS_Kalender::table();
        $now = time();
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT id FROM %i WHERE cancelled=0 AND reminder_consent_at>0 AND reminder_status=%s
            AND reminder_at<=%d AND reminder_retry_at<=%d AND starts>%d ORDER BY reminder_at LIMIT 50",
            $table, 'pending', $now, $now, $now
        ));
        foreach ($ids as $id) self::send((int)$id);
    }

    static function lock($id) {
        return 'sbskaas_reminder_' . sha1(DB_NAME . ':' . SBSKAAS_Kalender::table() . ':' . $id);
    }

    static function send($id) {
        global $wpdb;
        $table = SBSKAAS_Kalender::table();
        $lock = self::lock($id);
        if ((string)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock)) !== '1') return;
        try {
            $now = time();
            $booking = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM %i WHERE id=%d AND cancelled=0 AND reminder_consent_at>0 AND reminder_status=%s
                AND reminder_at<=%d AND reminder_retry_at<=%d AND starts>%d",
                $table, $id, 'pending', $now, $now, $now
            ));
            if (!$booking || !is_email($booking->reminder_email)) return;
            $attempt = (int)$booking->reminder_attempts + 1;
            // A claimed send is never retried after an interruption with unknown delivery status.
            $claimed = $wpdb->update($table, ['reminder_status'=>'sending', 'reminder_attempts'=>$attempt],
                ['id'=>$id, 'reminder_status'=>'pending', 'cancelled'=>0], ['%s','%d'], ['%d','%s','%d']);
            if ($claimed !== 1) return;
            $site = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
            $lines = [
                'Guten Tag ' . $booking->visitor . ',', '',
                'Sie haben bei der Buchung um diese Terminerinnerung gebeten.', '',
                'Termin bei: ' . $site,
                'Zeitpunkt: ' . SBSKAAS_Kalender::label((int)$booking->starts),
                'Dauer: ' . (int)(($booking->ends - $booking->starts) / 60) . ' Minuten',
                'Terminart: ' . SBSKAAS_Kalender::type_label($booking->appointment_type),
            ];
            if ($booking->appointment_type === 'onsite' && !empty($booking->reminder_location)) {
                $lines[] = 'Standort: ' . $booking->reminder_location;
            }
            $lines[] = '';
            $lines[] = 'Freundliche Grüße';
            $lines[] = $site;
            $sent = wp_mail($booking->reminder_email, 'Erinnerung an Ihren Termin – ' . $site, implode("\n", $lines));
            $status = $sent ? 'sent' : ($attempt < 3 ? 'pending' : 'failed');
            $wpdb->update($table, ['reminder_status'=>$status, 'reminder_sent_at'=>$sent ? time() : 0,
                'reminder_retry_at'=>$sent ? 0 : time() + 15 * MINUTE_IN_SECONDS], ['id'=>$id], ['%s','%d','%d'], ['%d']);
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }
}

add_filter('cron_schedules', ['SBSKAAS_Reminders', 'schedules']);
add_action(SBSKAAS_Reminders::HOOK, ['SBSKAAS_Reminders', 'run']);
add_action('admin_post_sbskaas_reminders', ['SBSKAAS_Reminders', 'save']);
