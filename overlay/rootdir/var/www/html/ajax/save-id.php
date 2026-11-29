<?php
require_once('../functions.inc.php');

header('Content-Type: application/json; charset=utf-8');

$status = get_status();
$type = (string) ($_REQUEST['type'] ?? '');

switch ($type) {

case 'backup':
	// Parse and save name of backup
	$maxlen = 128;
	$name = preg_replace('/[^a-zA-Z0-9\-\_]/', '', (string) ($_REQUEST['name'] ?? ''));
	if ($name === '') {
		print json_encode(array(
			'status' => FALSE,
			'error'  => 'Invalid backup name (use only letters, numbers, dashes, and underscores)',
		));
		exit;
	}
	$json_file = sane_path($status->dir ?? '').'/'.$name.'.'.FILE_EXTENSION;
	if (file_exists($json_file)) {
		print json_encode(array(
			'status' => FALSE,
			'error'  => 'A backup with that name already exists in the destination folder',
		));
		exit;
	}
	$status->id = $name;
	$status->notes = strip_tags((string) ($_REQUEST['notes'] ?? ''));
	if (strlen($status->notes) > $maxlen) {
		$status->notes = substr($status->notes, 0, $maxlen - 3).'...';
	}
	unset($status->progress);
	break;

case 'restore':
case 'verify':
	// Save path of image to restore or verify
	$file = trim((string) ($_REQUEST['file'] ?? ''));
	if ($file === '' || !is_file(sane_path($file))) {
		print json_encode(array(
			'status' => FALSE,
			'error'  => 'Invalid image file',
		));
		exit;
	}
	$status->file = $file;
	unset($status->progress);
	break;

default:
	print json_encode(array(
		'status' => FALSE,
		'error'  => 'Invalid request type',
	));
	exit;
}

set_status($status);
print json_encode(array(
	'status' => TRUE,
));
?>
