<?php
require_once('../functions.inc.php');

header('Content-Type: application/json; charset=utf-8');

// How long to wait
set_time_limit(300);

$type = (string) ($_REQUEST['type'] ?? '');
$result = array();

switch ($type) {
case 'dir':
	$result = array('dir' => '');
	$dir = sane_path($_REQUEST['dir'] ?? '');
	$sel = choose_dir($dir.'/');
	if ($sel === '') {
		$result['cancelled'] = TRUE;
		break;
	}
	if (strpos($sel, MOUNTPOINT) !== 0) {
		// Oops, a folder outside the mountpoint was selected
		$result['error'] = 'Folder not located on destination drive';
	} elseif (!is_dir($sel)) {
		$result['error'] = 'Not a folder';
	} else {
		// Remove the mountpoint prefix
		$result['dir'] = preg_replace('#^'.preg_quote(MOUNTPOINT, '#').'#', '', $sel);
		if ($result['dir'] === '') $result['dir'] = '/';
	}
	break;
case 'file':
	$result = array('file' => '');
	$file = sane_path($_REQUEST['file'] ?? '');
	$sel = choose_file($file);
	if ($sel === '') {
		$result['cancelled'] = TRUE;
		break;
	}
	if (strpos($sel, MOUNTPOINT) !== 0) {
		// Oops, a file outside the mountpoint was selected
		$result['error'] = 'File not located on source drive';
	} elseif (!is_file($sel)) {
		$result['error'] = 'Not a file';
	} else {
		// Remove the mountpoint prefix
		$result['file'] = preg_replace('#^'.preg_quote(MOUNTPOINT, '#').'#', '', $sel);
	}
	break;
default:
	$result['error'] = 'Invalid dialog type';
	break;
}

// Return JSON-formatted result
print json_encode($result);
?>
