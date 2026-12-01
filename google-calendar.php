<?php
/** Google integration is deliberately unavailable in this public release. */
if (!defined('ABSPATH')) exit;

final class SBSKAAS_Google {
    const PREFIX = 'sbskaas_google_';
    const HOOK = 'sbskaas_google_sync';

    static function connection_key($staff) {
        return self::PREFIX . 'account_' . hash('sha256', (string)$staff);
    }

    static function connection($staff) {
        return (array)get_option(self::connection_key($staff), []);
    }

    static function install() {
        // Stop any sync event left by an earlier private test build.
        wp_clear_scheduled_hook(self::HOOK);
    }

    static function available($staff, $start, $end, $fresh = false, $exclude_event = '') {
        $connection = self::connection($staff);
        // Never offer slots based on a Google calendar that cannot be checked.
        return empty($connection['refresh']) && empty($connection['access']);
    }

    static function booked($offer) {}
    static function sync_one($id) {}
    static function run() {}

    static function disconnect() {
        if (!current_user_can('manage_options')) wp_die(__('Permission denied.', 'sbs-kalender-assistent'));
        check_admin_referer('sbskaas_google_remove_test');
        $staff = sanitize_text_field(wp_unslash($_POST['staff'] ?? ''));
        if (!array_key_exists($staff, SBSKAAS_Kalender::staff())) wp_die(__('Invalid staff member.', 'sbs-kalender-assistent'));
        delete_option(self::connection_key($staff));
        wp_safe_redirect(SBSKAAS_Kalender::url());
        exit;
    }

    static function fields() {
        echo '<h2>' . esc_html__('Google Calendar connection', 'sbs-kalender-assistent') . '</h2><p>' . esc_html__('The Google integration is undergoing Google\'s verification and is unavailable in this release. No Google connections are established and no Google Calendar data is retrieved or transferred.', 'sbs-kalender-assistent') . '</p>';
        foreach (SBSKAAS_Kalender::staff() as $id=>$person) {
            if (self::available($id, 0, 0)) continue;
            echo '<div class="notice notice-warning inline"><p><strong>' . esc_html($person['name'] ?? $id) . '</strong></p><p>' . esc_html__('An earlier Google test connection is stored. Bookings for this staff member are blocked because their Google availability cannot be checked. Remove the local test connection to continue without Google synchronization. Existing Google events remain. You can revoke access in your Google account.', 'sbs-kalender-assistent') . '</p><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
            wp_nonce_field('sbskaas_google_remove_test');
            echo '<input type="hidden" name="action" value="sbskaas_google_remove_test"><input type="hidden" name="staff" value="' . esc_attr($id) . '">';
            submit_button(__('Remove local Google test connection', 'sbs-kalender-assistent'), 'secondary', 'submit', false);
            echo '</form></div>';
        }
    }
}
add_action('init', ['SBSKAAS_Google', 'install']);
add_action('admin_post_sbskaas_google_remove_test', ['SBSKAAS_Google', 'disconnect']);
