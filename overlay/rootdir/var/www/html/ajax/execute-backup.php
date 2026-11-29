<?php
#
# Redo Rescue: Backup and Recovery Made Easy <redorescue.com>
# Copyright (C) 2010-2023 Zebradots Software
#
# This program is free software: you can redistribute it and/or modify
# it under the terms of the GNU General Public License as published by
# the Free Software Foundation, either version 3 of the License, or
# (at your option) any later version.
#
# This program is distributed in the hope that it will be useful,
# but WITHOUT ANY WARRANTY; without even the implied warranty of
# MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
# GNU General Public License for more details.
#
# You should have received a copy of the GNU General Public License
# along with this program. If not, see <http://www.gnu.org/licenses/>.
#

require_once('../functions.inc.php');

header('Content-Type: application/json; charset=utf-8');

// Load status
$status = get_status();
$usage = get_usage();
if (count($usage) === 0) ajax_abort('Destination drive disconnected');
if (intval($usage['free_bytes'] ?? 0) <= 0) ajax_abort('Destination drive is full');

// Prepare return array with basic information
$return = array(
	'status'    => TRUE,
	'dest_pct'  => $usage['pct'],
	'dest_used' => $usage['used'].' ('.$usage['pct'].'%)',
	'dest_free' => $usage['free'],
);

// Begin the backup if we haven't already
if (!property_exists($status, 'progress')) {
	$error = backup_init();
	if ($error) ajax_abort($error);
	$status = get_status();
}

// Normalize parts and progress lists as arrays
$status->parts = array_values((array) ($status->parts ?? array()));
foreach ($status->progress as &$x) $x = array_values((array) $x);
unset($x);

// Is a partition currently marked for processing?
if (count($status->progress->exec) > 0) {
	parse_partclone_log($status, $return, 'backup');
} else {
	// No partitions currently processing
	if (count($status->progress->wait) > 0) {
		// At least one is waiting to be processed
		$next_part = $status->progress->wait[0];
		$return['details'] = 'Preparing to save image of '.$next_part;
		$status->progress->exec[] = array_shift($status->progress->wait);
		set_status($status);
		$res = backup_part($next_part);
		if (!$res['ok']) ajax_abort($res['error']);
		$return['part_pct'] = '0.00%';
	} else {
		// No partitions waiting; see if we're finished
		if (count($status->progress->done) === count($status->parts)) {
			$secs = max(0, time() - intval($status->start_time));
			$elapsed = floor($secs / 3600).gmdate(":i:s", $secs % 3600);
			$elapsed = preg_replace('/^0+\:/', '', $elapsed);
			beep('done');
			$return['details'] = "Backup completed successfully in $elapsed.";
			$return['done'] = "Backup completed successfully in $elapsed.";
			$return['overall_pct'] = "100.00";
		}
	}
}

// Print return data to be parsed by AJAX script
print json_encode($return);
?>
