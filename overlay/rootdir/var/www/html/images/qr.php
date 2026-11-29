<?php
include('phpqrcode/phpqrcode.php');

// Get requested data
$data = isset($_REQUEST['q']) ? trim((string) $_REQUEST['q']) : '';
if ($data === '' || strlen($data) > 512) {
	http_response_code(400);
	exit;
}

// Output SVG stream with safe headers
header('Content-Type: image/svg+xml; charset=utf-8');
header('X-Content-Type-Options: nosniff');
echo QRcode::svg($data);
?>
