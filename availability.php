<?php
if (!defined('ABSPATH')) exit;

final class SBSKAAS_Availability {
    const OPTION = 'sbskaas_availability';
    static $team_cache = [];
    static function data() {
        static $data;
        if ($data === null) $data = json_decode(file_get_contents(__DIR__.'/holidays.json'), true) ?: [];
        return $data;
    }
    static function options() {
        return array_replace(['region'=>'AT|', 'holidays'=>1, 'closures'=>[], 'users'=>[]], (array)get_option(self::OPTION, []));
    }
    static function holiday($date) {
        $o = self::options();
        if (isset($o['closures'][$date])) return $o['closures'][$date];
        if (!$o['holidays']) return '';
        [$country, $region] = array_pad(explode('|', $o['region'], 2), 2, '');
        $data = self::data();
        if ((int)substr($date,0,4) < $data['years'][0] || (int)substr($date,0,4) > $data['years'][1]) return __('Holiday data unavailable', 'sbs-kalender-assistent');
        return $data['countries'][$country]['dates'][$region][$date] ?? '';
    }
    static function team_absent($staff, $date) {
        $uid = (int)(self::options()['users'][$staff] ?? 0);
        if (!$uid || !class_exists('SBS_Team_Assistant', false)) return false;
        $key = $uid.':'.$date;
        if (array_key_exists($key, self::$team_cache)) return self::$team_cache[$key];
        global $wpdb;
        if (get_option('sbs_ta_leave_schema') !== '1' || get_option('sbs_ta_sickness_schema') !== '1') return self::$team_cache[$key] = true;
        $leave = $wpdb->get_var($wpdb->prepare('SELECT id FROM %i WHERE user_id=%d AND status IN (\'approved\',\'cancel_pending\') AND since_date<=%s AND until_date>=%s LIMIT 1', $wpdb->prefix.'sbs_ta_leave', $uid, $date, $date));
        if ($leave || $wpdb->last_error) return self::$team_cache[$key] = true;
        $sick = $wpdb->get_var($wpdb->prepare('SELECT id FROM %i WHERE user_id=%d AND since_date<=%s AND (until_date=\'\' OR until_date>=%s) LIMIT 1', $wpdb->prefix.'sbs_ta_sickness', $uid, $date, $date));
        return self::$team_cache[$key] = (bool)($sick || $wpdb->last_error);
    }
    static function allowed($staff, $start, $duration, $fresh = false, $exclude_event = '') {
        $date = wp_date('Y-m-d', $start);
        if (self::holiday($date)) return false;
        if ($fresh) self::$team_cache = [];
        if (self::team_absent($staff, $date)) return false;
        return SBSKAAS_Google::available($staff, $start, $start + $duration*60, $fresh, $exclude_event);
    }
    static function save() {
        if (!current_user_can('manage_options')) wp_die(__('Permission denied.', 'sbs-kalender-assistent'));
        check_admin_referer('sbskaas_availability');
        $region = sanitize_text_field(wp_unslash($_POST['region'] ?? ''));
        [$country,$sub] = array_pad(explode('|',$region,2),2,'');
        if (!isset(self::data()['countries'][$country]['regions'][$sub])) wp_die(__('Please select a country and region.', 'sbs-kalender-assistent'));
        $closures = [];
        foreach (preg_split('/\R/u', sanitize_textarea_field(wp_unslash($_POST['closures'] ?? ''))) as $line) {
            if (!trim($line)) continue;
            [$date,$label] = array_pad(explode('|',$line,2),2,__('Closed', 'sbs-kalender-assistent'));$date=trim($date);$label=trim($label);
            if (!SBSKAAS_Kalender::date($date) || !$label || mb_strlen($label)>190) wp_die(__('Please enter closure dates as YYYY-MM-DD | Label.', 'sbs-kalender-assistent'));
            $closures[$date] = $label;
        }
        $users = map_deep(wp_unslash($_POST['team_users'] ?? []), 'absint');$mapping=[];
        foreach (SBSKAAS_Kalender::staff() as $id=>$person) {
            $uid = (int)($users[$id] ?? 0);
            if ($uid && !get_user_by('id',$uid)) wp_die(__('Invalid staff assignment.', 'sbs-kalender-assistent'));
            $mapping[$id]=$uid;
        }
        update_option(self::OPTION, ['region'=>$region,'holidays'=>empty($_POST['holidays'])?0:1,'closures'=>$closures,'users'=>$mapping],false);
        wp_safe_redirect(SBSKAAS_Kalender::url());exit;
    }
    static function fields() {
        $o=self::options();
        echo '<h2>' . esc_html__('Public holidays and team absences', 'sbs-kalender-assistent') . '</h2><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="sbskaas_availability">';
        wp_nonce_field('sbskaas_availability');
        echo '<p><label><input type="checkbox" name="holidays" value="1" '.checked($o['holidays'],1,false).'> ' . esc_html__('Mark public holidays and block bookings on those dates', 'sbs-kalender-assistent') . '</label></p><p><label>' . esc_html__('Country and region', 'sbs-kalender-assistent') . ' ' . '<select name="region">';
        foreach (self::data()['countries'] as $country=>$data) {
            echo '<optgroup label="'.esc_attr(['AT'=>__('Austria', 'sbs-kalender-assistent'),'DE'=>__('Germany', 'sbs-kalender-assistent'),'CH'=>__('Switzerland', 'sbs-kalender-assistent')][$country]).'">';
            foreach ($data['regions'] as $id=>$label) { $value=$country.'|'.$id;echo '<option value="'.esc_attr($value).'" '.selected($o['region'],$value,false).'>'.esc_html($label).'</option>'; }
            echo '</optgroup>';
        }
        echo '</select></label></p><p>' . esc_html__('Local holiday data for 2026–2040. Add municipal and business-specific exceptions as closure dates. Austrian patron saint days are not general statutory public holidays.', 'sbs-kalender-assistent') . '</p>';
        $lines=[];foreach($o['closures'] as $date=>$label)$lines[]=$date.' | '.$label;
        echo '<p><label>' . esc_html__('Additional closure dates: one line per date, e.g. 2027-12-24 | Company holiday', 'sbs-kalender-assistent') . '<br><textarea name="closures" rows="3" class="large-text">'.esc_textarea(implode("\n",$lines)).'</textarea></label></p>';
        echo '<p>' . esc_html__('Assign each calendar staff member to their WordPress user in Team Assistant. Approved leave (including pending cancellation) and reported sick leave block the period. Pending leave requests do not block bookings. Sick leave without an end date blocks bookings until an end date is entered. Calendar absences also apply. Only unavailability is shown publicly.', 'sbs-kalender-assistent') . '</p>';
        $users=get_users(['fields'=>['ID','display_name']]);
        foreach(SBSKAAS_Kalender::staff() as $id=>$person) {
            echo '<p><label>'.esc_html($person['name']).' – ' . esc_html(__('Team user', 'sbs-kalender-assistent')) . ' <select name="team_users['.esc_attr($id).']"><option value="0">' . esc_html__('No assignment', 'sbs-kalender-assistent') . '</option>';
            foreach($users as $u)echo '<option value="'.(int)$u->ID.'" '.selected((int)($o['users'][$id]??0),(int)$u->ID,false).'>'.esc_html($u->display_name).' (#'.(int)$u->ID.')</option>';
            echo '</select></label></p>';
        }
        submit_button(__('Save holidays and absences', 'sbs-kalender-assistent'));echo '</form>';
    }
}
add_action('admin_post_sbskaas_availability',['SBSKAAS_Availability','save']);
