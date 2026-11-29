<?php
// Load status
$status = get_status();

// Unmount destination drive, if mounted
if (!unmount()) crash('Mountpoint busy or unable to be released', 'backup-2');

// Set partition list
$err = "No partitions selected. Go back and select the parts to save.";
$err_link = "backup-2";

// Check if parts are selected; if so, assign them and then use $_REQUEST to override
if (array_key_exists('parts', $_REQUEST) && is_array($_REQUEST['parts'])) {
	$status->parts = array();
	foreach ($_REQUEST['parts'] as $p) {
		if ($p === 'false' || $p === false) continue;
		$clean = sane_dev($p);
		if ($clean !== '') $status->parts[] = $clean;
	}
}
$selected_parts = isset($status->parts) ? (array) $status->parts : array();
if (count($selected_parts) === 0) crash($err, $err_link);

// Save status
set_status($status);

// Load cached list of disks
$disks = get_disks();
$disk = NULL;
foreach ($disks->blockdevices as $d) {
	if ($d->name == ($status->drive ?? '')) {
		$disk = $d;
		break;
	}
}
if ($disk === NULL) crash('Unable to read information for selected drive.', 'backup-1');

// Get partition options
$options = get_part_options($disks, $selected_parts, BACKUP_FS_FILTER);

$mount_cfg = array(
	'local_tooltip'   => 'Save to a drive connected directly to this computer',
	'empty_local_msg' => 'There are no available local partitions to save to.',
	'checking_msg'    => 'Checking destination drive...',
	'allow_close'     => FALSE,
	'back_page'       => 'backup-2',
	'next_page'       => 'backup-4',
);
?>

<h1>Backup</h1>
<h3>Step 3: Select destination drive</h3>
<p>Choose a location to save the backup to:</p>

<?php require(__DIR__.'/partials/mount-form.inc.php'); ?>
