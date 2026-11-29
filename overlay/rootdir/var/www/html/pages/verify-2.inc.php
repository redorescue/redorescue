<?php
// Load status
$status = get_status();

// Nothing gets posted here. The drive should have been mounted
// in the previous step.
?>

<h1>Verify</h1>
<h3>Step 2: Select backup image</h3>
<p>Select a backup file to verify its integrity:</p>

<form id="redo_form" class="form-horizontal">

  <div class="form-group">
    <label class="col-sm-2 control-label">Image file <a data-toggle="tooltip" title="Name of the backup image to verify"><i class="fas fa-info-circle text-info"></i></a></label>
    <div class="col-sm-10">
      <div class="input-group">
        <input class="form-control" id="file" name="file" placeholder="mybackup.redo" type="text" value="<?php if (property_exists($status, 'file')) print h($status->file); ?>">
        <span class="input-group-btn">
          <button class="btn btn-info" type="button" onClick="chooseFile();"><i class="fas fa-folder-open"></i> Select</button>
        </span>
      </div>
    </div>
  </div>

  <div class="form-group">
    <div class="col-sm-12 text-right">
      <button type="reset" class="btn btn-default" onClick="$('#content').load('action.php?page=verify-1');">&lt; Back</button>
      <button type="submit" class="btn btn-warning">Next &gt;</button>
    </div>
  </div>

</form>

<script>

function chooseFile() {
	bootbox.dialog({
		message: '<div class="text-center"><i class="fas fa-spin fa-circle-notch text-primary"></i><br>Waiting for file selection...</div>',
		closeButton: true
	});
	$.ajax({
		url: '/ajax/open-dialog.php',
		type: 'POST',
		dataType: 'json',
		data: { type: 'file', file: $('#file').val() }
	})
	.done(function(r) {
		bootbox.hideAll();
		if (r && r.cancelled) return;
		if (r && typeof r.file !== 'undefined') $('#file').val(r.file);
		if (r && r.error) {
			bootbox.alert('<h3>Invalid image file</h3><p>' + escapeHtml(r.error) + '. Please select a valid backup image.</p>');
		}
	})
	.fail(function() {
		bootbox.hideAll();
		bootbox.alert('<h3>Error</h3><p>Unable to open file selection dialog.</p>');
	});
}

$("#redo_form").submit(function(event) {
	event.preventDefault();
	var file = $('#file').val();
	$.ajax({
		url: '/ajax/save-id.php',
		type: 'POST',
		dataType: 'json',
		data: { type: 'verify', file: file }
	})
	.done(function(r) {
		if (r && r.status) {
			$('#content').load('action.php?page=verify-3');
		} else {
			var err = (r && r.error) ? r.error : 'Invalid image file';
			bootbox.alert('<h3>Invalid image file</h3><div class="alert alert-danger"><p><i class="fas fa-exclamation-triangle"></i> <b>Error: ' + escapeHtml(err) + '</b></p></div><p>Check your settings and try again.</p>');
		}
	})
	.fail(function(xhr) {
		bootbox.alert('<h3>Error</h3><p>' + escapeHtml(xhr.statusText || 'Failed to validate image file') + '</p>');
	});
});

</script>
