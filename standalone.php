<?php
if (!defined('ABSPATH')) exit;

final class SBSKAAS_Standalone {
    static function validated_staff() {
        $staff = SBSKAAS_Kalender::staff();
        check_admin_referer('sbskaas_save');
        $input = map_deep(wp_unslash($_POST['calendar_staff'] ?? []), 'sanitize_text_field');
        foreach (array_keys($staff + ['new'=>[]]) as $id) {
            if (!isset($input[$id]) || !is_array($input[$id])) continue;
            $fields = $input[$id];
            if ($id !== 'new' && !empty($fields['delete'])) {
                unset($staff[$id]);
                continue;
            }
            $name = sanitize_text_field($fields['name'] ?? '');
            if ($id === 'new' && !$name) continue;
            if (!$name) wp_die('Bitte geben Sie einen Mitarbeiternamen ein.');
            $from = sanitize_text_field($fields['absence_from'] ?? '');
            $to = sanitize_text_field($fields['absence_to'] ?? '');
            if (($from || $to) && (!SBSKAAS_Kalender::date($from) || !SBSKAAS_Kalender::date($to) || $from > $to)) {
                wp_die('Bitte geben Sie einen gültigen Abwesenheitszeitraum ein.');
            }
            $email = trim(sanitize_text_field($fields['email'] ?? ''));
            if ($email !== '' && !is_email($email)) wp_die('Bitte geben Sie eine gültige Mitarbeiter-E-Mail-Adresse ein.');
            $person = $staff[$id] ?? ['role'=>'','email'=>'','phone'=>'','notify'=>0,'absence_reason'=>''];
            if ($id === 'new') $id = wp_generate_uuid4();
            $staff[$id] = array_replace($person, ['name'=>$name, 'departments'=>SBSKAAS_Kalender::departments($fields['departments'] ?? []), 'email'=>$email, 'active'=>empty($fields['active']) ? 0 : 1, 'absence_from'=>$from, 'absence_to'=>$to]);
        }
        return $staff;
    }

    static function validated_hours() {
        check_admin_referer('sbskaas_save');
        $input = map_deep(wp_unslash($_POST['calendar_hours'] ?? []), 'sanitize_text_field');
        $hours = [];
        foreach (SBSKAAS_Kalender::DAYS as $day=>$label) {
            $hours[$day] = [];
            $previous = '';
            for ($i = 0; $i < 2; $i++) {
                $from = $input[$day][$i]['from'] ?? '';
                $to = $input[$day][$i]['to'] ?? '';
                if ($from === '' && $to === '') continue;
                if (!SBSKAAS_Kalender::valid_time($from) || !SBSKAAS_Kalender::valid_time($to)
                    || $from >= $to || ($previous && $from < $previous)) {
                    wp_die('Ungültige oder überlappende Geschäftszeiten für ' . esc_html($label) . '.');
                }
                $hours[$day][] = ['from'=>$from, 'to'=>$to];
                $previous = $to;
            }
        }
        return $hours;
    }

    static function fields() {
        echo '<h2>Geschäftszeiten</h2><table class="form-table"><tbody>';
        foreach (SBSKAAS_Kalender::DAYS as $day=>$label) {
            echo '<tr><th scope="row">' . esc_html($label) . '</th><td>';
            $slots = SBSKAAS_Kalender::slots($day);
            for ($i = 0; $i < 2; $i++) {
                foreach (['from'=>'Von', 'to'=>'Bis'] as $field=>$caption) {
                    echo '<label>' . esc_html(($i + 1) . '. ' . $caption) . ' <input type="time" name="calendar_hours[' . esc_attr($day) . '][' . esc_attr($i) . '][' . esc_attr($field) . ']" value="' . esc_attr($slots[$i][$field] ?? '') . '"></label> ';
                }
            }
            echo '</td></tr>';
        }
        echo '</tbody></table><h2>Mitarbeiter und Abwesenheiten</h2><p>Neue Mitarbeiter nach dem Speichern unten für Buchungen freigeben.</p>';
        foreach (SBSKAAS_Kalender::staff() + ['new'=>['active'=>1]] as $id=>$person) {
            $field = 'calendar_staff[' . $id . ']';
            echo '<fieldset><legend>' . esc_html($person['name'] ?? 'Neuer Mitarbeiter') . '</legend>';
            echo '<label>Name <input type="text" maxlength="120" name="' . esc_attr($field) . '[name]" value="' . esc_attr($person['name'] ?? '') . '"></label> ';
            echo '<label>E-Mail <input type="email" name="' . esc_attr($field) . '[email]" value="' . esc_attr($person['email'] ?? '') . '"></label> ';
            foreach (['absence_from'=>'Abwesend von','absence_to'=>'Abwesend bis'] as $key=>$label) {
                echo '<label>' . esc_html($label) . ' <input type="date" name="' . esc_attr($field) . '[' . esc_attr($key) . ']" value="' . esc_attr($person[$key] ?? '') . '"></label> ';
            }
            echo '<label><input type="checkbox" name="' . esc_attr($field) . '[active]" value="1" ' . checked(!empty($person['active']), true, false) . '> Aktiv</label> ';
            SBSKAAS_Kalender::department_fields($field . '[departments]', $person['departments'] ?? []);
            if ($id !== 'new') echo '<label><input type="checkbox" name="' . esc_attr($field) . '[delete]" value="1"> Entfernen</label>';
            echo '</fieldset><br>';
        }
    }
}
