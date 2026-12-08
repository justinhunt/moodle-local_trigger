<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_trigger\event;

defined('MOODLE_INTERNAL') || die();

/**
 * The local_trigger webhook failed event class. Fired when a webhook could not be delivered.
 *
 * @property-read array $other {
 *      Extra information about event: eventname, webhook, eventdata (json), attemptcount, reason.
 * }
 *
 * @package    local_trigger
 * @copyright  2026 Justin Hunt
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class webhook_failed extends \core\event\base {
    /**
     * Create instance of event.
     *
     * @param \stdClass $webhookdata the webhook record
     * @param array $eventdata the event data we tried to send
     * @param int $attemptcount how many delivery attempts were made
     * @param string $reason why the delivery failed
     * @return webhook_failed
     */
    public static function create_event($webhookdata, $eventdata, $attemptcount = 1, $reason = '') {
        $data = [
            'context' => \context_system::instance(),
            'userid' => -1, // System.
            'relateduserid' => 0,
            'other' => [
                'eventname' => $eventdata['eventname'],
                'webhook' => $webhookdata->webhook,
                'eventdata' => json_encode($eventdata, JSON_INVALID_UTF8_SUBSTITUTE),
                'attemptcount' => (int)$attemptcount,
                'reason' => (string)$reason,
            ],
        ];
        if (!empty($eventdata['userid'])) {
            $data['relateduserid'] = $eventdata['userid'];
        }
        return self::create($data);
    }

    /**
     * Init method.
     */
    protected function init() {
        $this->data['edulevel'] = self::LEVEL_PARTICIPATING;
        $this->data['crud'] = 'r';
    }

    /**
     * Returns description of what happened.
     *
     * @return string
     */
    public function get_description() {
        return "The webhook '{$this->other['webhook']}' failed for '{$this->other['eventname']}' for the user of id "
            . $this->relateduserid . " after {$this->other['attemptcount']} attempt(s): {$this->other['reason']}";
    }

    /**
     * Returns localised general event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventtriggerwebhookfailed', 'local_trigger');
    }
}
