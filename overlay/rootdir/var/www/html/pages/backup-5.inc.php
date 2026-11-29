<?php
// Load status
$status = get_status();

// Save the posted directory
if (array_key_exists('dir', $_REQUEST)) $status->dir = (string) $_REQUEST['dir'];
if (!property_exists($status, 'dir')) $status->dir = '';

// Make sure the path exists
if (!is_dir(sane_path($status->dir))) crash('Not a valid path: '.sane_path($status->dir), 'backup-4');

// Save status
set_status($status);

$suggested_name = date('Ymd');
if (!empty($status->hostname)) {
	$clean_host = preg_replace('/[^a-zA-Z0-9\-\_]/', '-', (string) $status->hostname);
	$clean_host = trim(preg_replace('/-+/', '-', $clean_host), '-');
	if ($clean_host !== '') $suggested_name .= '-'.$clean_host;
}
?>

<h1>Backup</h1>
<h3>Step 5: Name the backup</h3>
<p>Enter a name to identify this backup image:</p>

<form id="redo_form" class="form-horizontal">

  <div class="form-group">
    <label class="col-sm-2 control-label">Name <a data-toggle="tooltip" title="Your name should contain only letters, numbers, dashes and underscores"><i class="fas fa-info-circle text-info"></i></a></label>
    <div class="col-sm-10">
      <input class="form-control" id="name" name="name" placeholder="<?php print h($suggested_name); ?>" value="<?php print h($suggested_name); ?>" type="text">
    </div>
  </div>

  <div class="form-group">
    <label class="col-sm-2 control-label">Notes <a data-toggle="tooltip" title="Optionally add a note describing your backup image"><i class="fas fa-info-circle text-info"></i></a></label>
    <div class="col-sm-10">
      <input class="form-control" id="notes" name="notes" placeholder="Optional description of this backup" value="" type="text">
    </div>
  </div>

  <div class="form-group">
    <div class="col-sm-12 text-right">
      <button type="reset" class="btn btn-default" onClick="$('#content').load('action.php?page=backup-4');">&lt; Back</button>
      <button type="submit" class="btn btn-warning">Next &gt;</button>
    </div>
  </div>

</form>

<script>
$("#redo_form").submit(function(event) {
	event.preventDefault();
	var name = $('#name').val();
	var notes = $('#notes').val();
	$.ajax({
		url: '/ajax/save-id.php',
		type: 'POST',
		dataType: 'json',
		data: { type: 'backup', name: name, notes: notes }
	})
	.done(function(r) {
		if (r && r.status) {
			$('#content').load('action.php?page=backup-progress');
		} else {
			var err = (r && r.error) ? r.error : 'Invalid backup name';
			bootbox.alert('<h3>Invalid backup name</h3><div class="alert alert-danger"><p><i class="fas fa-exclamation-triangle"></i> <b>Error: ' + escapeHtml(err) + '</b></p></div><p>Check your settings and try again.</p>');
		}
	})
	.fail(function(xhr) {
		bootbox.alert('<h3>Error</h3><p>' + escapeHtml(xhr.statusText || 'Failed to save backup name') + '</p>');
	});
});
</script>
