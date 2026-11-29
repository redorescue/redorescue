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

// Check for fatal errors
if (empty($status->image->id)) ajax_abort('Invalid image ID specified');

// Prepare return array with basic information
$return = array(
	'status' => TRUE,
);

// Begin the restore if we haven't already
if (!property_exists($status, 'progress')) {
	$error = restore_init();
	if ($error) ajax_abort($error);
	$status = get_status();
}

// Cast parts and progress lists as arrays
$status->parts = (array) ($status->parts ?? array());
foreach ($status->progress as &$x) $x = array_values((array) $x);
unset($x);

// Is a partition currently marked for processing?
if (count($status->progress->exec) > 0) {
	parse_partclone_log($status, $return, 'restore');
} else {
	// No partitions currently processing
	if (count($status->progress->wait) > 0) {
		// At least one is waiting to be processed
		$src = $status->progress->wait[0];
		$dst = $status->parts[$src] ?? '';
		$return['details'] = 'Preparing to restore image of '.$src.' to '.$dst;
		$status->progress->exec[] = array_shift($status->progress->wait);
		set_status($status);
		$res = restore_part($src, $dst);
		if (!$res['ok']) ajax_abort($res['error']);
		$return['target'] = $dst;
		$return['part_pct'] = '0.00%';
	} else {
		// No partitions waiting; see if we're finished
		if (count($status->progress->done) === count($status->parts)) {
			$secs = max(0, time() - intval($status->start_time));
			$elapsed = floor($secs / 3600).gmdate(":i:s", $secs % 3600);
			$elapsed = preg_replace('/^0+\:/', '', $elapsed);
			beep('done');
			$return['details'] = "Restore completed successfully in $elapsed.";
			$return['done'] = "Restore completed successfully in $elapsed.";
			$return['overall_pct'] = "100.00";
		}
	}
}

// Print return data to be parsed by AJAX script
print json_encode($return);
?>
