<?php
// Load the template and begin making timed AJAX calls
?>

<h1>Backup</h1>
<h3>Creating backup image</h3>
<p>Saving system snapshot to the destination drive.</p>

<div class="row">
  <div class="col-sm-12">
    <div class="progress progress-striped active">
      <div id="overall_bar" class="progress-bar" style="width: 0%">
        <span id="overall_pct">Loading...</span>
      </div>
    </div>
  </div>
</div>

<table id="progress-details" class="table table-striped">
  <thead>
    <tr>
      <th>Part</th>
      <th>Done</th>
      <th>Size/Used</th>
      <th>Elapsed</th>
      <th>Remaining</th>
      <th>Speed</th>
      <th>Destination used</th>
      <th>Free</th>
    </tr>
  </thead>
  <tbody>
    <tr>
      <td><span id="part_num"><span class="text-muted">0 of 0</span></span></td>
      <td><span id="part_pct"><span class="text-muted">0.00%</span></span></td>
      <td>
        <span id="part_size"><span class="text-muted">0GB</span></span>
        <span id="part_used"><span class="text-muted">/ 0GB</span></span>
        <span id="part_mode"><span class="text-muted">raw</span></span>
      </td>
      <td><span id="time_elapsed"><span class="text-muted">00:00:00</span></span></td>
      <td><span id="time_remaining"><span class="text-muted">00:00:00</span></span></td>
      <td><span id="speed"><span class="text-muted">0GB/min</span></span></td>
      <td>
        <div class="progress">
          <div id="dest_bar" class="progress-bar progress-bar-success" style="width: 0%">
            <span id="dest_used">0GB (0%)</span>
          </div>
        </div>
      </td>
      <td><span id="dest_free">0GB</span></td>
    </tr>
  </tbody>
</table>

<!-- Detailed log box -->
<section id="log">
  <div class="row">
    <div class="col-sm-10 col-sm-offset-1 text-center">
      <p id="details" class="text-muted">Please wait...</p>
    </div>
    <div class="col-sm-1 text-right">
      <span data-toggle="tooltip" title="Toggle details">
        <i id="log-toggle" class="fas fa-ellipsis-h icon-button text-primary" data-toggle="collapse" data-target="#log-area"></i>
      </span>
    </div>
  </div>
  <p id="log-area" class="collapse">
    <textarea class="form-control" rows="4" id="log-box" readonly></textarea>
    <button class="btn btn-default btn-block btn-sm" onClick="copyLog();"><i class="fas fa-clipboard-check"></i> Copy to clipboard</button>
  </p>
</section>
<!-- End of log box -->

<div class="row">
  <div class="col-sm-12 text-center">
    <button id="cancel" type="reset" class="btn btn-danger" onClick="cancel();"><i class="fas fa-times-circle"></i> Cancel</button>
    <button style="display: none;" id="again" type="button" class="btn btn-default" onClick="again();"><i class="fas fa-redo"></i> Start again</button>
    <button style="display: none;" id="exit" type="button" class="btn btn-primary" onClick="exit();"><i class="fas fa-check-circle"></i> Exit</button>
  </div>
</div>

<script>

var pollTimer = null;
var pollStopped = false;
var consecutiveErrors = 0;

function stopPolling() {
	pollStopped = true;
	if (pollTimer !== null) {
		clearTimeout(pollTimer);
		pollTimer = null;
	}
}

function exit() {
	stopPolling();
	$('#content').load('/ajax/exit.php');
}

function again() {
	stopPolling();
	location.replace('/');
}

function cancel() {
	bootbox.confirm({
		message: '<h3>Are you sure?</h3><p>Canceling will abort and the image will be incomplete!</p>',
		buttons: {
			confirm: {
				label: 'Yes, I\'m sure!',
				className: 'btn-danger'
			},
			cancel: {
				label: 'No',
				className: 'btn-default'
			}
		},
		callback: function(result) {
			if (result) {
				stopPolling();
				$('#content').load('/ajax/exit.php');
			}
		}
	});
}

function copyLog() {
	copyTextToClipboard('#log-box');
}

function pollBackup() {
	if (pollStopped) return;
	$.ajax({
		url: '/ajax/execute-backup.php',
		type: 'GET',
		dataType: 'json'
	})
	.done(function(r) {
		if (pollStopped) return;
		consecutiveErrors = 0;
		if (r && r.status) {
			$('#dest_used').text(r.dest_used);
			$('#dest_free').text(r.dest_free);
			$('#dest_bar').width(parseFloat(r.dest_pct) + '%');
			var dp = parseFloat(r.dest_pct);
			if (dp >= 85 && dp < 95) {
				$('#dest_bar').removeClass('progress-bar-success progress-bar-danger').addClass('progress-bar-warning');
			} else if (dp >= 95) {
				$('#dest_bar').removeClass('progress-bar-success progress-bar-warning').addClass('progress-bar-danger');
			}
			if (r.overall_pct != null) {
				$('#overall_pct').text(r.overall_pct + '%');
				$('#overall_bar').width(parseFloat(r.overall_pct) + '%');
			}
			if (r.part_pct != null) $('#part_pct').text(r.part_pct);
			if (r.part_num != null) $('#part_num').text(r.part_num);
			if (r.part_size != null) $('#part_size').text(r.part_size);
			if (r.part_used != null) $('#part_used').text(' / ' + r.part_used);
			if (r.part_mode != null) $('#part_mode').text(' ' + r.part_mode);
			if (r.time_elapsed != null) $('#time_elapsed').text(r.time_elapsed);
			if (r.time_remaining != null) $('#time_remaining').text(r.time_remaining);
			if (r.speed != null) $('#speed').text(r.speed);
			if (r.details != null) $('#details').text(r.details);
			if (r.log_msg != null) {
				var $lb = $('#log-box');
				$lb.val($lb.val() + r.log_msg + "\n").scrollTop($lb[0].scrollHeight);
			}
			if (r.done != null) {
				stopPolling();
				$('#overall_pct').text('100%');
				$('#overall_bar').width('100%').parent().removeClass('active');
				$('#cancel').hide();
				$('#again').show();
				$('#exit').show();
				bootbox.alert("<h3><i class='fas fa-check-circle text-success'></i> Backup complete</h3><p>All done! " + escapeHtml(r.done) + "</p>");
				return;
			}
			pollTimer = setTimeout(pollBackup, 1000);
		} else {
			stopPolling();
			$('#overall_bar').addClass('progress-bar-danger').parent().removeClass('active');
			var msg = (r && r.log_msg) ? r.log_msg : 'Unknown error';
			bootbox.alert("<h3><i class='fas fa-times-circle text-danger'></i> Fatal error</h3><p>Operation failed and must be canceled. The error given was:</p><p><code>" + escapeHtml(msg) + "</code></p>");
		}
	})
	.fail(function(xhr, status) {
		if (pollStopped) return;
		consecutiveErrors++;
		if (consecutiveErrors >= 5) {
			stopPolling();
			$('#overall_bar').addClass('progress-bar-danger').parent().removeClass('active');
			bootbox.alert("<h3><i class='fas fa-times-circle text-danger'></i> Connection error</h3><p>Lost communication with the backend service (" + escapeHtml(status) + ").</p>");
		} else {
			pollTimer = setTimeout(pollBackup, 1500);
		}
	});
}

$(document).ready(function() {
	pollBackup();
});

</script>
