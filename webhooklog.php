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

/**
 * Lists webhook_called and webhook_failed events from the standard log, and shows the details of one.
 *
 * @package    local_trigger
 * @copyright  2026 Justin Hunt
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$context = context_system::instance();

require_login();
require_capability('local/trigger:canviewsettings', $context);

$id = optional_param('id', 0, PARAM_INT);
$datefrom = optional_param('datefrom', 0, PARAM_INT);
$dateto = optional_param('dateto', 0, PARAM_INT);
$page = optional_param('page', 0, PARAM_INT);
$perpage = 50;

$PAGE->set_context($context);
$PAGE->set_url('/local/trigger/webhooklog.php');
$PAGE->set_title(get_string('webhooklog', 'local_trigger'));
$PAGE->set_heading(get_string('webhooklog', 'local_trigger'));
$PAGE->set_pagelayout('admin');

$backurl = new moodle_url('/local/trigger/webhooks.php');
$eventnames = ['\local_trigger\event\webhook_called', '\local_trigger\event\webhook_failed'];

/**
 * Decode the "other" column of a log row (JSON, or serialized on very old sites).
 *
 * @param string|null $other
 * @return array
 */
function local_trigger_decode_other($other) {
    if ($other === null || $other === '') {
        return [];
    }
    $decoded = json_decode($other, true);
    if (!is_array($decoded)) {
        $decoded = @unserialize($other, ['allowed_classes' => false]);
    }
    return is_array($decoded) ? $decoded : [];
}

echo $OUTPUT->header();

if (!$DB->get_manager()->table_exists('logstore_standard_log')) {
    echo $OUTPUT->notification(get_string('nologstore', 'local_trigger'), 'warning');
    echo $OUTPUT->footer();
    die;
}

if ($id) {
    // Detail view of one event.
    [$insql, $inparams] = $DB->get_in_or_equal($eventnames, SQL_PARAMS_NAMED);
    $row = $DB->get_record_select(
        'logstore_standard_log',
        "id = :id AND eventname $insql",
        ['id' => $id] + $inparams,
        '*',
        MUST_EXIST
    );
    $other = local_trigger_decode_other($row->other);
    $failed = strpos($row->eventname, 'webhook_failed') !== false;

    echo $OUTPUT->heading(get_string('logdetails', 'local_trigger'), 3);

    $table = new html_table();
    $table->attributes['class'] = 'generaltable';
    $table->data[] = [get_string('logid', 'local_trigger'), $row->id];
    $table->data[] = [get_string('time'), userdate($row->timecreated, get_string('strftimedatetimeaccurate', 'langconfig'))];
    $table->data[] = [get_string('logresult', 'local_trigger'),
        get_string($failed ? 'logfailed' : 'logcalled', 'local_trigger')];
    $table->data[] = [get_string('event', 'local_trigger'), s($other['eventname'] ?? '')];
    $table->data[] = [get_string('webhook', 'local_trigger'), s($other['webhook'] ?? '')];
    $table->data[] = [get_string('relateduserid', 'local_trigger'), (int)$row->relateduserid];
    if ($failed) {
        $table->data[] = [get_string('attemptcount', 'local_trigger'), (int)($other['attemptcount'] ?? 0)];
        $table->data[] = [get_string('failreason', 'local_trigger'), s($other['reason'] ?? '')];
    }
    $table->data[] = [get_string('origin', 'local_trigger'), s($row->origin)];
    echo html_writer::table($table);

    // Pretty print the payload that was (or was to be) sent.
    $payload = $other['eventdata'] ?? '';
    $payloaddecoded = json_decode($payload);
    if ($payloaddecoded !== null) {
        $payload = json_encode($payloaddecoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
    echo $OUTPUT->heading(get_string('logpayload', 'local_trigger'), 4);
    echo html_writer::tag('pre', s($payload), ['class' => 'border p-3 bg-light', 'style' => 'white-space: pre-wrap;']);

    $listurl = new moodle_url('/local/trigger/webhooklog.php', ['datefrom' => $datefrom, 'dateto' => $dateto]);
    echo html_writer::link($listurl, get_string('backtolog', 'local_trigger'));
    echo $OUTPUT->footer();
    die;
}

// List view with date search.
$form = new \local_trigger\webhook\logfilterform(null, null, 'get');
if ($data = $form->get_data()) {
    $datefrom = $data->datefrom ?? 0;
    $dateto = $data->dateto ?? 0;
} else {
    $form->set_data(['datefrom' => $datefrom, 'dateto' => $dateto]);
}

[$insql, $params] = $DB->get_in_or_equal($eventnames, SQL_PARAMS_NAMED);
$where = "eventname $insql";
if ($datefrom) {
    $where .= ' AND timecreated >= :datefrom';
    $params['datefrom'] = $datefrom;
}
if ($dateto) {
    // Include the whole of the end day.
    $where .= ' AND timecreated < :dateto';
    $params['dateto'] = $dateto + DAYSECS;
}

echo html_writer::link($backurl, get_string('webhooksandactions', 'local_trigger'));
$form->display();

$total = $DB->count_records_select('logstore_standard_log', $where, $params);
$rows = $DB->get_records_select(
    'logstore_standard_log',
    $where,
    $params,
    'timecreated DESC, id DESC',
    'id, eventname, timecreated, relateduserid, other',
    $page * $perpage,
    $perpage
);

if (!$rows) {
    echo $OUTPUT->notification(get_string('noitems', 'local_trigger'), 'info');
} else {
    $table = new html_table();
    $table->attributes['class'] = 'generaltable';
    $table->head = [
        get_string('time'),
        get_string('logresult', 'local_trigger'),
        get_string('event', 'local_trigger'),
        get_string('webhook', 'local_trigger'),
        get_string('relateduserid', 'local_trigger'),
        '',
    ];
    foreach ($rows as $row) {
        $other = local_trigger_decode_other($row->other);
        $failed = strpos($row->eventname, 'webhook_failed') !== false;
        $viewurl = new moodle_url(
            '/local/trigger/webhooklog.php',
            ['id' => $row->id, 'datefrom' => $datefrom, 'dateto' => $dateto]
        );
        $table->data[] = [
            userdate($row->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
            html_writer::span(
                get_string($failed ? 'logfailed' : 'logcalled', 'local_trigger'),
                'badge ' . ($failed ? 'bg-danger text-white' : 'bg-success text-white')
            ),
            s($other['eventname'] ?? ''),
            s($other['webhook'] ?? ''),
            (int)$row->relateduserid,
            html_writer::link($viewurl, get_string('view')),
        ];
    }
    echo html_writer::table($table);
    $pagingurl = new moodle_url('/local/trigger/webhooklog.php', ['datefrom' => $datefrom, 'dateto' => $dateto]);
    echo $OUTPUT->paging_bar($total, $page, $perpage, $pagingurl);
}

echo $OUTPUT->footer();
