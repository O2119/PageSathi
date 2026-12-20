<?php
namespace PageSathi\Modules\Notifications;
defined('ABSPATH') || exit;
class Options {
 public static function has_unread_notifications():bool{return self::get_unread_count()>0;}
 public static function get_notifications_dismissed(){return (array)(get_user_meta(get_current_user_id(),'_pagesathi_news_seen',true)?:[]);}
 public static function get_unread_count():int{return count(array_diff(wp_list_pluck(API::get_notifications_by_conditions(),'id'),self::get_notifications_dismissed()));}
 public static function mark_notification_read($notifications):bool{
  if(!get_current_user_id())return false;
  $seen=array_unique(array_merge(self::get_notifications_dismissed(),wp_list_pluck($notifications,'id')));
  update_user_meta(get_current_user_id(),'_pagesathi_news_seen',array_slice($seen,-100));
  return true;
 }
}
