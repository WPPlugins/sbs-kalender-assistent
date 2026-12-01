<?php
if (!defined('ABSPATH')) exit;
if (!class_exists('SBS_Staff_Access', false)) {
 final class SBS_Staff_Access {
  static $groups=array();
  static function register($key,$caps,$lead=array()) {
   self::$groups[$key]=array($caps,$lead);
   add_action('init',array(__CLASS__,'install'),30);
  }
  static function can($cap) { return current_user_can('manage_options') || current_user_can($cap); }
  static function require_cap($cap) { if(!self::can($cap)) wp_die(__('You do not have permission for this SBS action.', 'sbs-kalender-assistent'), '', array('response'=>403)); }
  static function install() {
   foreach(self::$groups as $key=>$config) {
    $option='sbs_staff_caps_v1_'.$key;if(get_option($option))continue;
    $admin=get_role('administrator');if(!$admin)continue;
    foreach($config[0] as $cap)$admin->add_cap($cap);
    $lead=get_role('editor');if($lead)foreach($config[1] as $cap)$lead->add_cap($cap);
    if($key==='suite') {
     foreach(wp_roles()->roles as $slug=>$role) {
      if($slug!=='editor' && !empty($role['capabilities']['sbs_manage_suite'])) {
       $r=get_role($slug);if($r){$r->add_cap('sbs_view_suite');$r->add_cap('sbs_edit_changes');if($slug!=='administrator')$r->remove_cap('sbs_manage_suite');}
      }
     }
     if($lead){$lead->remove_cap('sbs_manage_suite');$lead->remove_cap('sbs_edit_changes');$lead->remove_cap('sbs_finalize_changes');}
    }
    update_option($option,1,false);
   }
  }
  static function backend_access() {
   if(current_user_can('manage_options') || current_user_can('edit_posts')) return true;
   foreach(array('sbs_view_suite','sbs_chat_view','sbs_ticket_view','sbs_calendar_view') as $cap) if(current_user_can($cap)) return true;
   return false;
  }
  static function dependencies($all,$caps,$args,$user) {
   $map=array('sbs_chat_view'=>array('sbs_chat_take','sbs_chat_reply'), 'sbs_ticket_view'=>array('sbs_ticket_edit','sbs_ticket_reply'), 'sbs_calendar_view'=>array('sbs_calendar_manage'), 'sbs_view_suite'=>array('sbs_edit_changes','sbs_finalize_changes','sbs_manage_suite'));
   foreach($map as $view=>$actions)foreach($actions as $action)if(!empty($all[$action]))$all[$view]=true;
   return $all;
  }
 }
 add_filter('user_has_cap',array('SBS_Staff_Access','dependencies'),10,4);
}
