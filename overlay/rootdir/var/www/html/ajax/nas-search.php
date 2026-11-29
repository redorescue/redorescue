<?php
require_once('../functions.inc.php');

$sharelist = search_network_shares();
$found = count($sharelist);
if ($found === 0) {
	print "<h2>No shared drives found</h2>";
	print "<p>You will need to enter the network share details manually.</p>";
	die();
}
?>

<h3>Found <?php print "$found shared drive".($found === 1 ? '' : 's'); ?></h3>
<p>Select a network share from the list below:</p>
<div class="list-group" id="nas-share-list">
	<?php
	foreach ($sharelist as $s) {
		$loc = h($s['location']);
		$dom = h($s['domain']);
		print "  <button type='button' class='list-group-item nas-share-btn' data-location='$loc' data-domain='$dom'>$loc</button>";
	}
	?>
</div>

<script>
$('#nas-share-list').on('click', '.nas-share-btn', function() {
	$('#cifs_location').val($(this).data('location'));
	$('#cifs_domain').val($(this).data('domain'));
	bootbox.hideAll();
});
</script>
