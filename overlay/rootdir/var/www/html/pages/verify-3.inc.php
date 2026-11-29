<?php
// Load status
$status = get_status();

// Load image details
$image = get_image_info();
if (is_string($image)) crash($image, 'verify-2');
?>

<h1>Verify</h1>
<h3>Step 3: Choose parts to verify</h3>
<p>Select which parts of the backup image to verify:</p>

<form id="redo_form" class="form-horizontal">

  <table class="table table-striped table-hover">
    <thead>
      <tr>
        <th><input type="checkbox" id="toggle" checked onClick="$('#redo_form input[name=\'verify_parts[]\']:not(:disabled)').prop('checked', $(this).prop('checked'));"></th>
        <th>Part</th>
        <th>Size</th>
        <th>Type</th>
        <th>Filesystem</th>
        <th>Details</th>
      </tr>
    </thead>
    <tbody>
	<?php
	foreach ($image->parts as $name => $p) {
		$fs = trim((string) ($p->fs ?? ''));
		$is_raw = ($fs === '' || strtolower($fs) === 'raw');
		$attr = $is_raw ? 'disabled' : 'checked';
		$hname = h($name);
		print "<tr".($is_raw ? ' class="text-muted"' : '').">";
		print "  <td><input type='checkbox' $attr name='verify_parts[]' id='verify_$hname' value='$hname'></td>";
		print "  <td>$hname</td>";
		print "  <td>".h($p->size ?? '')."</td>";
		print "  <td nowrap>".h($p->type ?? '')."</td>";
		print "  <td nowrap>".($is_raw ? 'raw <i class="fas fa-info-circle text-danger" data-toggle="tooltip" title="This partition was cloned in raw mode and can be restored, but only valid filesystems can be verified"></i>' : h($fs))."</td>";
		print "  <td>".h($p->desc ?? '')."</td>";
		print "</tr>";
	}
	?>
    </tbody>
  </table>

  <div class="form-group">
    <div class="col-sm-12">
      <div class="panel panel-info">
        <div id="details-toggle" class="panel-heading" style="cursor: pointer;"><i class="fas fa-angle-down" style="margin-right: 0.5ex;"></i> Image details</div>
        <div id="details" class="panel-body collapse small">
	<?php
	$drive_bytes = intval($image->drive_bytes ?? 0);
	$fields = array(
		'Name'       => h($image->id ?? ''),
		'Version'    => h($image->version ?? ''),
		'Created'    => h($image->timestamp ?? ''),
		'Notes'      => '<i>'.h($image->notes ?? '').'</i>',
		'Drive size' => round($drive_bytes / (1024 ** 3), 2).'G ('.number_format($drive_bytes).' bytes)',
	);

	if (is_legacy($image->version ?? '')) {
		$fields['Version'] .= ' <i class="fas fa-info-circle text-warning" data-toggle="tooltip" title="Backup created by a previous version of Redo Rescue; compatibility not guaranteed"></i>';
	}
	foreach ($fields as $k => $v) {
	?>
          <div class="row">
            <div class="col-sm-2"><p class="text-right"><b><?php print h($k); ?></b></p></div>
              <div class="col-sm-10"><p>
		<?php
		print $v;
		?>
              </p></div>
          </div>
	<?php
	}
	?>
        </div>
      </div>
    </div>
  </div>

  <div class="form-group">
    <div class="col-sm-12 text-right">
      <button type="reset" class="btn btn-default" onClick="$('#content').load('action.php?page=verify-2');">&lt; Back</button>
      <button type="submit" class="btn btn-warning">Next &gt;</button>
    </div>
  </div>

</form>

<script>

<?php if (isset($status->type) && $status->type === 'verify') { ?>
	// Restore previous selection options
	$(document).ready(function() {
		$('#redo_form input[name="verify_parts[]"]:not(:disabled)').prop('checked', false);
		<?php
		if (isset($status->parts)) foreach ((array) $status->parts as $s => $d) {
			$js_s = json_encode((string) $s);
			print '$("#verify_" + '.$js_s.').not(":disabled").prop("checked", true);';
		}
		?>
	});
<?php } ?>

$("#redo_form").submit(function(event) {
	event.preventDefault();
	var vars = $('#redo_form').serializeArray();
	vars.push({ name: 'type', value: 'verify' });
	$.ajax({
		url: '/ajax/save-target.php',
		type: 'POST',
		dataType: 'json',
		data: vars
	})
	.done(function(r) {
		if (r && r.status) {
			$('#content').load('action.php?page=verify-progress');
		} else {
			var err = (r && r.error) ? r.error : 'Invalid selection';
			bootbox.alert('<h3>Uh-oh!</h3><div class="alert alert-danger"><p><i class="fas fa-exclamation-triangle"></i> <b>Error: ' + escapeHtml(err) + '</b></p></div><p>Check your settings and try again.</p>');
		}
	})
	.fail(function(xhr) {
		bootbox.alert('<h3>Error</h3><p>' + escapeHtml(xhr.statusText || 'Failed to save verification options') + '</p>');
	});
});

$('#details-toggle').click(function() {
	$('#details').toggle();
	$('i', this).toggleClass("fa-angle-up fa-angle-down");
});

</script>
