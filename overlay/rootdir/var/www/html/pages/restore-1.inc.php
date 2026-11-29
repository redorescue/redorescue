<?php
// Load status
$status = get_status();

// Set operation type
$status->op = 'restore';

// Clear previous restore selection state
unset($status->file);
unset($status->drive);
unset($status->parts);
unset($status->type);
unset($status->progress);
set_status($status);

// Force refresh the list of disks
$disks = get_disks(TRUE);

// Get partition options (includes exfat, f2fs, xfs, btrfs, etc.)
$options = get_part_options($disks, array(), RESTORE_FS_FILTER);

$mount_cfg = array(
	'local_tooltip'   => 'The backup image is located on a drive connected directly to this computer',
	'empty_local_msg' => 'There are no available local partitions to restore from.',
	'checking_msg'    => 'Checking source drive...',
	'allow_close'     => TRUE,
	'back_page'       => 'welcome',
	'next_page'       => 'restore-2',
);
?>

<h1>Restore</h1>
<h3>Step 1: Select source drive</h3>
<p>Select the source drive that contains the saved backup image:</p>

<?php require(__DIR__.'/partials/mount-form.inc.php'); ?>
