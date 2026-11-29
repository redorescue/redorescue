<?php
require_once('../functions.inc.php');

header('Content-Type: application/json; charset=utf-8');

// Load status
$status = get_status();

// Load image details
$image = get_image_info();
if (is_string($image)) {
	print json_encode(array(
		'status' => FALSE,
		'error'  => $image,
	));
	exit;
}
$status->image = $image;

// Parse request to build src->target map
$status->type = preg_replace('/[^a-z]/', '', (string) ($_REQUEST['type'] ?? ''));
$status->parts = array();
unset($status->progress);
$error = '';

switch ($status->type) {
case 'verify':
	$verify_parts = isset($_REQUEST['verify_parts']) && is_array($_REQUEST['verify_parts']) ? $_REQUEST['verify_parts'] : array();
	foreach ($verify_parts as $part) {
		$part = sane_dev($part);
		if ($part === '' || !property_exists($status->image->parts, $part)) continue;
		// We don't need to specify a target; use the same device ID
		$status->parts[$part] = $part;
	}
	break;
case 'baremetal':
	$baremetal_parts = isset($_REQUEST['baremetal_parts']) && is_array($_REQUEST['baremetal_parts']) ? $_REQUEST['baremetal_parts'] : array();
	$part_pre = part_prefix($status->drive ?? '');
	foreach ($baremetal_parts as $part) {
		$part = sane_dev($part);
		if ($part === '' || !property_exists($status->image->parts, $part)) continue;
		if (!preg_match('/(.+\D+)(\d+)$/', $part, $m)) {
			if ($error === '') $error = 'Invalid partition identifier: '.$part;
			continue;
		}
		$part_num = $m[2];
		$status->parts[$part] = $status->drive.$part_pre.$part_num;
	}
	$size_diff = intval($status->drive_bytes ?? 0) - intval($status->image->drive_bytes ?? 0);
	if ($size_diff < 0 && $error === '') {
		$error = 'Target drive is '.number_format(abs($size_diff / (1024 ** 2))).'MB smaller than original';
	}
	break;
case 'selective':
	$selective_parts = isset($_REQUEST['selective_parts']) && is_array($_REQUEST['selective_parts']) ? $_REQUEST['selective_parts'] : array();
	foreach ($selective_parts as $part) {
		$src = trim(sane_dev($part));
		$dst = trim(sane_dev($_REQUEST['map_'.$src] ?? ''));
		if ($src === '' || !property_exists($status->image->parts, $src)) {
			if ($error === '') $error = 'Invalid partition specified';
			continue;
		}
		if ($dst === '') {
			if ($error === '') $error = 'Partition '.$src.' selected but no target specified';
			continue;
		}
		$status->parts[$src] = $dst;
		$size_diff = get_dev_bytes($dst) - intval($status->image->parts->$src->bytes ?? 0);
		if ($size_diff < 0 && $error === '') {
			$error = 'Target partition '.$dst.' is '.number_format(abs($size_diff / (1024 ** 2))).'MB smaller than original';
		}
	}
	break;
default:
	$error = 'Invalid operation type requested';
	break;
}

// Make sure a partition is selected
if (count((array) $status->parts) === 0 && $error === '') {
	$error = 'No partitions selected';
}

// Stop if there was an error
if ($error !== '') {
	print json_encode(array(
		'status' => FALSE,
		'error'  => $error,
	));
	exit;
}

// Success
set_status($status);
print json_encode(array(
	'status' => TRUE,
));
?>
