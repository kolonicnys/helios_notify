<?php
namespace local_helios_notify;
defined('MOODLE_INTERNAL') || die();

class observer {

    public static function course_completed(\core\event\course_completed $event): bool {
        $userid   = (int)$event->relateduserid;
        $courseid = (int)$event->courseid;

        if (!$userid || !$courseid) {
            return true;
        }

        $task = new \local_helios_notify\task\notify_helios_task();
        $task->set_custom_data(['userid' => $userid, 'courseid' => $courseid]);
        \core\task\manager::queue_adhoc_task($task, true);

        return true;
    }
}
