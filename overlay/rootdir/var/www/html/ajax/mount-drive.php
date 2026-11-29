<?php
require_once('../functions.inc.php');

header('Content-Type: application/json; charset=utf-8');

// Parse form variables
$vars = array();
parse_str((string) ($_REQUEST['vars'] ?? ''), $vars);
$vars['type'] = preg_replace('/[^a-z]/', '', (string) ($_REQUEST['type'] ?? ''));

// Attempt to mount given partition
set_time_limit(20);
$result = mount_drive($vars);

// Return JSON-formatted result
print json_encode($result);
?>
