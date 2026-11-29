<?php
// Load status
$status = get_status();

// Set drive name (prefer newly submitted value; fall back to saved value on Back)
$req_drive = isset($_REQUEST['drive']) ? $_REQUEST['drive'] : ($status->drive ?? '');
$status->drive = sane_dev($req_drive);

// Save status
set_status($status);

// Load cached list of disks
$disks = get_disks();
$disk = NULL;
foreach ($disks->blockdevices as $d) {
	if ($d->name == $status->drive) {
		$disk = $d;
		break;
	}
}
if ($disk === NULL) crash('Unable to read information for selected drive.', 'backup-1');
if (!property_exists($disk, 'children') || !is_array($disk->children) || count($disk->children) === 0) {
	crash('No partitions found on the selected drive.', 'backup-1');
}
?>

<h1>Backup</h1>
<h3>Step 2: Select parts to save</h3>
<p>Select which parts of the drive to include in the backup:</p>

<form id="redo_form" class="form-horizontal">

  <table class="table table-striped table-hover">
    <thead>
      <tr>
        <th><input type="checkbox" id="toggle" onClick="$('#redo_form input[name=\'parts[]\']').prop('checked', $(this).prop('checked'));"></th>
        <th>ID</th>
        <th>Size</th>
        <th>Type</th>
        <th>Filesystem</th>
        <th>Details</th>
      </tr>
    </thead>
    <tbody>
<?php
$saved_parts = isset($status->parts) ? (array) $status->parts : NULL;
foreach ($disk->children as $p) {
	if (($p->parttype ?? '') === '0x5') continue;
	$fstype = (string) ($p->fstype ?? '');
	$notice = '';
	if (get_fs_tool($fstype) === 'dd') {
		$notice = ' <a data-toggle="tooltip" title="This filesystem requires imaging the entire partition, rather than simply the saved data on it."><i class="fas fa-info-circle text-info"></i></a>';
	}
	if (substr($fstype, 0, 6) === 'crypto') {
		$notice .= ' <a data-toggle="tooltip" title="This partition is encrypted."><i class="fas fa-lock text-success"></i></a>';
	}
	$checked = '';
	if ($fstype === 'swap') {
		$notice = ' <a data-toggle="tooltip" title="In most cases it is not necessary to image a swap partition."><i class="fas fa-info-circle text-info"></i></a>';
	}
	if ($saved_parts !== NULL) {
		if (in_array($p->name, $saved_parts)) $checked = 'checked';
	} else {
		if ($fstype !== 'swap') $checked = 'checked';
	}
	$desc = array();
	if (!empty($p->label)) $desc[] = $p->label;
	if (!empty($p->os)) $desc[] = $p->os;
	$desc = trim(implode(' ', $desc));
	$pname = h($p->name);
	print "<tr".($notice === '' ? '' : ' class="info"').">";
	print "  <td><input type='checkbox' $checked name='parts[]' id='part_$pname' value='$pname'></td>";
	print "  <td>$pname</td>";
	print "  <td>".h($p->size)."</td>";
	print "  <td nowrap>".h($p->ptdesc)."</td>";
	print "  <td nowrap>".h($fstype)."$notice</td>";
	print "  <td>".h($desc)."</td>";
	print "</tr>";
}
?>
    </tbody>
  </table>

  <div class="form-group">
    <div class="col-sm-12 text-right">
      <button type="reset" class="btn btn-default" onClick="$('#content').load('action.php?page=backup-1');">&lt; Back</button>
      <button type="submit" class="btn btn-warning">Next &gt;</button>
    </div>
  </div>

</form>

<script>
$("#redo_form").submit(function(event) {
	event.preventDefault();
	var url = 'action.php?page=backup-3';
	var formdata = $('#redo_form').serializeArray();
	// Include unchecked boxes
	formdata = formdata.concat(
		$('#redo_form input[name="parts[]"]:not(:checked)').map(
			function() {
				return { name: this.name, value: false };
			}).get()
	);
	$.post(url, formdata)
		.done(function(data) {
			$("#content").html(data);
		})
		.fail(function(xhr) {
			bootbox.alert('<h3>Error</h3><p>' + escapeHtml(xhr.statusText || 'Failed to load next step') + '</p>');
		});
});
</script>
