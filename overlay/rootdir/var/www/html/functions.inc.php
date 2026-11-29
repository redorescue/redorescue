<?php
#
# Redo Rescue: Backup and Recovery Made Easy <redorescue.com>
# Copyright (C) 2010-2023 Zebradots Software
#
# This program is free software: you can redistribute it and/or modify
# it under the terms of the GNU General Public License as published by
# the Free Software Foundation, either version 3 of the License, or
# (at your option) any later version.
#
# This program is distributed in the hope that it will be useful,
# but WITHOUT ANY WARRANTY; without even the implied warranty of
# MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
# GNU General Public License for more details.
#
# You should have received a copy of the GNU General Public License
# along with this program. If not, see <http://www.gnu.org/licenses/>.
#

define('TMP_DIR', '/tmp/');
define('VER_FILE', __DIR__.'/VERSION');
define('CMD_FILE', '/root/cmd.txt');
define('EXIT_FILE', TMP_DIR.'cmd.exit');
define('PID_FILE', TMP_DIR.'cmd.pid');
define('LOG_FILE', TMP_DIR.'redo.log');
define('DISKS_FILE', TMP_DIR.'disks.json');
define('STATUS_FILE', TMP_DIR.'status.json');
define('VNCPASS_FILE', TMP_DIR.'vncpasswd');
define('MOUNTPOINT', '/mnt/remote');
define('FILE_EXTENSION', 'redo');
define('BACKUP_FS_FILTER', '/fat.*|exfat|ext\d|ntfs|btrfs|f2fs|xfs/i');
define('RESTORE_FS_FILTER', '/iso9660|fat.*|exfat|ext\d|ntfs|btrfs|f2fs|xfs/i');

//
// Escape string for safe HTML output
//
function h($str) {
	return htmlspecialchars((string) $str, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

//
// Return version number
//
function get_version() {
	if (!file_exists(VER_FILE)) return 'unknown';
	return trim((string) file_get_contents(VER_FILE));
}

//
// Determine partition prefix ('p' for devices ending in a digit, e.g. nvme0n1, mmcblk0)
//
function part_prefix($drive) {
	return preg_match('/\d$/', (string) $drive) ? 'p' : '';
}

//
// Determine tool for the given filesystem
//
function get_fs_tool($fs) {
	$fs = (string) $fs;
	if ($fs === '') return 'dd';
	if (preg_match('/btrfs/i', $fs)) return 'btrfs';
	if (preg_match('/exfat/i', $fs)) return 'exfat';
	if (preg_match('/ext/i', $fs)) return 'extfs';
	if (preg_match('/f2fs/i', $fs)) return 'f2fs';
	if (preg_match('/fat/i', $fs)) return 'fat';
	if (preg_match('/hfs/i', $fs)) return 'hfsp';
	if (preg_match('/jfs/i', $fs)) return 'jfs';
	if (preg_match('/minix/i', $fs)) return 'minix';
	if (preg_match('/nilfs/i', $fs)) return 'nilfs2';
	if (preg_match('/ntfs/i', $fs)) return 'ntfs';
	if (preg_match('/reiser4/i', $fs)) return 'reiser4';
	if (preg_match('/reiser/i', $fs)) return 'reiserfs';
	if (preg_match('/xfs/i', $fs)) return 'xfs';
	return 'dd';
}

//
// Retrieve current status and variables (with shared file lock)
//
function get_status() {
	$fp = @fopen(STATUS_FILE, 'r');
	if ($fp === FALSE) die('Unable to read status file');
	flock($fp, LOCK_SH);
	$contents = stream_get_contents($fp);
	flock($fp, LOCK_UN);
	fclose($fp);
	$status = json_decode((string) $contents);
	if (!is_object($status)) die('Unable to read status file');
	return $status;
}

//
// Save current status and variables (with exclusive file lock)
//
function set_status($status) {
	$json = json_encode($status);
	if ($json === FALSE) die('Unable to encode status file');
	$fp = @fopen(STATUS_FILE, 'c');
	if ($fp === FALSE) die('Unable to save status file');
	flock($fp, LOCK_EX);
	ftruncate($fp, 0);
	rewind($fp);
	$written = fwrite($fp, $json);
	fflush($fp);
	flock($fp, LOCK_UN);
	fclose($fp);
	if ($written === FALSE) die('Unable to save status file');
	return TRUE;
}

//
// Fetch disk details (from cache if available)
//
function get_disks($force_refresh=FALSE) {
	if ( (file_exists(DISKS_FILE)) && (!$force_refresh) ) {
		$cached = json_decode((string) file_get_contents(DISKS_FILE));
		if (is_object($cached)) return $cached;
	}
	$disks = (string) shell_exec('lsblk -JO 2>/dev/null');
	$list = json_decode($disks);
	if (!is_object($list) || !property_exists($list, 'blockdevices')) {
		die("Unable to read device list.");
	}

	// Normalize properties so PHP 8.2 never warns on missing/null fields
	foreach ($list->blockdevices as &$l) {
		foreach (array('vendor', 'model', 'tran', 'type', 'size', 'fstype', 'label', 'parttype', 'parttypename') as $prop) {
			if (!property_exists($l, $prop) || is_null($l->$prop)) $l->$prop = '';
		}
		if (!property_exists($l, 'ptdesc')) $l->ptdesc = $l->parttypename;
		if (!property_exists($l, 'os')) $l->os = '';
		if (property_exists($l, 'children') && is_array($l->children)) {
			foreach ($l->children as &$c) {
				foreach (array('vendor', 'model', 'tran', 'type', 'size', 'fstype', 'label', 'parttype', 'parttypename') as $prop) {
					if (!property_exists($c, $prop) || is_null($c->$prop)) $c->$prop = '';
				}
				if (!property_exists($c, 'ptdesc')) $c->ptdesc = $c->parttypename;
				if (!property_exists($c, 'os')) $c->os = '';
			}
			unset($c);
		}
	}
	unset($l);

	$osraw = trim((string) shell_exec('os-prober 2>/dev/null'));
	if ($osraw !== '') {
		$oslist = explode(PHP_EOL, $osraw);
		foreach ($oslist as $line) {
			$osd = explode(':', $line);
			if (count($osd) > 2) {
				$part = str_replace('/dev/', '', $osd[0]);
				$os = $osd[1];
				foreach ($list->blockdevices as &$l) {
					if (property_exists($l, 'children') && is_array($l->children)) {
						foreach ($l->children as &$c) {
							if ($c->name == $part) {
								$c->os = $os;
								$l->os = $os;
							}
						}
						unset($c);
					}
				}
				unset($l);
			}
		}
	}

	// Supplement partition type descriptions from fdisk when lsblk lacks parttypename
	$typeraw = trim((string) shell_exec('fdisk -l -o Device,Type 2>/dev/null'));
	if ($typeraw !== '') {
		$typelist = explode(PHP_EOL, $typeraw);
		foreach ($typelist as $t) {
			if (!preg_match('/^\/dev\//', $t)) continue;
			$cols = preg_split('/\s+/', trim($t), 2);
			if (count($cols) < 2) continue;
			$part = str_replace('/dev/', '', $cols[0]);
			$type = trim($cols[1]);
			if ((strlen($part) > 2) && (strlen($type) > 0)) {
				foreach ($list->blockdevices as &$l) {
					if (property_exists($l, 'children') && is_array($l->children)) {
						foreach ($l->children as &$c) {
							if ($c->name == $part && $c->ptdesc === '') {
								$c->ptdesc = $type;
							}
						}
						unset($c);
					}
				}
				unset($l);
			}
		}
	}

	file_put_contents(DISKS_FILE, json_encode($list));
	return $list;
}

//
// Get list of disks for dropdown
//
function get_disk_options($disks, $type_filter='/(^disk)/') {
	$options = array();
	if (!is_object($disks) || !property_exists($disks, 'blockdevices') || !is_array($disks->blockdevices)) {
		return $options;
	}
	foreach ($disks->blockdevices as $d) {
		$type = (string) ($d->type ?? '');
		if (!preg_match($type_filter, $type)) continue;
		$vendor = trim((string) ($d->vendor ?? ''));
		$model = trim((string) ($d->model ?? ''));
		// Prevent redundant vendor names
		if ($vendor !== '') $model = trim(str_replace($vendor, '', $model));
		$tran = strtoupper((string) ($d->tran ?? ''));
		if ($type === 'rom') $type = 'CD/DVD';
		$os = (string) ($d->os ?? '');
		$desc = (string) ($d->size ?? '');
		$desc .= ($tran === '' ? '' : " $tran");
		$desc .= ($type === '' ? '' : " $type");
		$vm = trim("$vendor $model");
		$desc .= ($vm === '' ? '' : ", $vm");
		$options[$d->name] = $d->name.': '.$desc.($os === '' ? '' : ", $os");
	}
	return $options;
}

//
// Get list of partitions for dropdown
//
function get_part_options($disks, $exclude=array(), $fstype_filter=BACKUP_FS_FILTER) {
	$options = array();
	if (!is_object($disks) || !property_exists($disks, 'blockdevices') || !is_array($disks->blockdevices)) {
		return $options;
	}
	foreach ($disks->blockdevices as $d) {
		// First check for children (partitions)
		if (property_exists($d, 'children') && is_array($d->children)) {
			foreach ($d->children as $c) {
				if (in_array($c->name, $exclude)) continue;
				$fstype = (string) ($c->fstype ?? '');
				if (!preg_match($fstype_filter, $fstype)) continue;
				$p = array(
					'name'   => (string) ($c->name ?? ''),
					'vendor' => (string) ($d->vendor ?? ''),
					'model'  => (string) ($d->model ?? ''),
					'size'   => (string) ($c->size ?? ''),
					'type'   => (string) ($c->type ?? ''),
					'tran'   => (string) ($c->tran ?? ''),
					'fstype' => $fstype,
					'ptdesc' => (string) ($c->ptdesc ?? ''),
					'label'  => (string) ($c->label ?? ''),
					'os'     => (string) ($c->os ?? ''),
				);
				$options[$c->name] = clean_part_desc($p);
			}
		}
		// Then check the device itself for a valid filesystem
		if (in_array($d->name, $exclude)) continue;
		$fstype = (string) ($d->fstype ?? '');
		if (!preg_match($fstype_filter, $fstype)) continue;
		$p = array(
			'name'   => (string) ($d->name ?? ''),
			'vendor' => (string) ($d->vendor ?? ''),
			'model'  => (string) ($d->model ?? ''),
			'size'   => (string) ($d->size ?? ''),
			'type'   => (string) ($d->type ?? ''),
			'tran'   => (string) ($d->tran ?? ''),
			'fstype' => $fstype,
			'ptdesc' => (string) ($d->ptdesc ?? ''),
			'label'  => (string) ($d->label ?? ''),
			'os'     => (string) ($d->os ?? ''),
		);
		$options[$d->name] = clean_part_desc($p);
	}
	return $options;
}

//
// Return a well-formatted partition description
//
function clean_part_desc($d=array()) {
	$name   = (string) ($d['name'] ?? '');
	$size   = (string) ($d['size'] ?? '');
	$tran   = (string) ($d['tran'] ?? '');
	$type   = (string) ($d['type'] ?? '');
	$fstype = (string) ($d['fstype'] ?? '');
	$ptdesc = (string) ($d['ptdesc'] ?? '');
	$vendor = trim(preg_replace('/\s+/', ' ', (string) ($d['vendor'] ?? '')));
	$model  = trim(preg_replace('/\s+/', ' ', (string) ($d['model'] ?? '')));
	if ($vendor !== '') $model = trim(str_replace($vendor, '', $model));
	$vm     = trim($vendor.' '.$model);
	$label  = (string) ($d['label'] ?? '');
	$os     = (string) ($d['os'] ?? '');

	$desc = $name.': '.$size;
	$desc .= ($tran === '' ? '' : ' '.strtoupper($tran));
	$desc .= ($type === '' ? '' : ' '.$type);
	$desc .= ($fstype === '' ? '' : ' ('.$fstype.')');
	$desc .= ($ptdesc === '' ? '' : ' '.$ptdesc);
	$desc .= ($vm === '' ? '' : " on $vm");
	$desc .= ($label === '' ? '' : ', '.$label);
	$desc .= ($os === '' ? '' : ', '.$os);
	return $desc;
}

//
// Mount a given drive
//
function mount_drive($vars) {
	if (!is_dir(MOUNTPOINT)) @mkdir(MOUNTPOINT, 0755, true);
	if (!unmount()) return array('status'=>FALSE, 'error'=>'Mountpoint busy or unable to be unmounted');
	$error = 'Failed to mount drive';
	$log_cmd = '';
	$type = (string) ($vars['type'] ?? '');
	switch ($type) {
	case 'local':
		$dev = sane_dev($vars['local_part'] ?? '');
		if ($dev === '') return array('status'=>FALSE, 'error'=>'No local partition specified');
		$cmd = 'mount '.escapeshellarg('/dev/'.$dev).' '.escapeshellarg(MOUNTPOINT).' 2>&1';
		$log_cmd = $cmd;
		$error = (string) shell_exec($cmd);
		$status = get_status();
		$status->source = $dev;
		set_status($status);
		break;
	case 'nfs':
		$host = preg_replace('/[^a-zA-Z0-9\.\-\_\:]/', '', (string) ($vars['nfs_host'] ?? ''));
		$path = preg_replace('/[^a-zA-Z0-9\.\-\_ \/]/', '', (string) ($vars['nfs_share'] ?? ''));
		if ($host === '' || $path === '') return array('status'=>FALSE, 'error'=>'Missing NFS host or share path');
		$cmd = 'mount -t nfs '.escapeshellarg("$host:$path").' '.escapeshellarg(MOUNTPOINT).' 2>&1';
		$log_cmd = $cmd;
		$error = (string) shell_exec($cmd);
		break;
	case 'cifs':
		$loc = trim(preg_replace('/\\\+|\/+/', '|', (string) ($vars['cifs_location'] ?? '')), '|');
		$parts = explode('|', $loc, 2);
		if (count($parts) < 2) return array('status'=>FALSE, 'error'=>'Invalid network share location (expected \\\\host\\share)');
		$host = preg_replace('/[^a-zA-Z0-9\.\-\_]/', '', $parts[0]);
		$path = str_replace('|', '/', $parts[1]);
		$path = preg_replace('/[^a-zA-Z0-9\.\-\_ \/]/', '', $path);
		if ($host === '' || $path === '') return array('status'=>FALSE, 'error'=>'Invalid network share host or folder');
		$domain = preg_replace('/[^a-zA-Z0-9\.\-\_]/', '', (string) ($vars['cifs_domain'] ?? ''));
		$user = trim(preg_replace('/[^a-zA-Z0-9\.\-\_\@]/', '', (string) ($vars['cifs_username'] ?? '')));
		$pass = (string) ($vars['cifs_password'] ?? '');
		$cred_file = NULL;
		if ($user === '' && $pass === '') {
			$opt = 'guest';
			$log_opt = 'guest';
		} else {
			$cred_file = tempnam(TMP_DIR, 'cifs_');
			chmod($cred_file, 0600);
			$creds = "username=".str_replace(array("\r", "\n"), '', $user)."\n";
			$creds .= "password=".str_replace(array("\r", "\n"), '', $pass)."\n";
			if ($domain !== '') $creds .= "domain=".str_replace(array("\r", "\n"), '', $domain)."\n";
			file_put_contents($cred_file, $creds);
			$opt = 'credentials='.$cred_file;
			$log_opt = 'credentials=[redacted]';
		}
		$share_arg = escapeshellarg("//$host/$path");
		$cmd = 'mount.cifs '.$share_arg.' '.escapeshellarg(MOUNTPOINT).' -o '.escapeshellarg($opt).' 2>&1';
		$log_cmd = 'mount.cifs '.$share_arg.' '.escapeshellarg(MOUNTPOINT).' -o '.$log_opt;
		$error = (string) shell_exec($cmd);
		if ($cred_file !== NULL) @unlink($cred_file);
		break;
	case 'ssh':
		$host = trim(preg_replace('/[^a-zA-Z0-9\.\-\_]/', '', (string) ($vars['ssh_host'] ?? '')));
		$user = trim(preg_replace('/[^a-zA-Z0-9\.\-\_]/', '', (string) ($vars['ssh_username'] ?? '')));
		$pass = (string) ($vars['ssh_password'] ?? '');
		$dir = trim((string) ($vars['ssh_folder'] ?? ''));
		if ($host === '' || $user === '' || $pass === '') return array('status'=>FALSE, 'error'=>'Missing host, username or password');
		$remote = "$user@$host:$dir";
		$cmd = 'sshfs -o StrictHostKeyChecking=no,password_stdin '.escapeshellarg($remote).' '.escapeshellarg(MOUNTPOINT);
		$log_cmd = $cmd;
		$error = (string) open_pipe_command($cmd, $pass."\n");
		break;
	default:
		return array('status'=>FALSE, 'error'=>'Unknown or unsupported mount type');
	}
	// Log sanitized command used to mount filesystem
	if ($log_cmd !== '') file_put_contents(LOG_FILE, "Executing: $log_cmd\n", FILE_APPEND);
	// Confirm drive is mounted and return result in an array
	$m = trim((string) shell_exec('mount | grep -F '.escapeshellarg(' '.MOUNTPOINT.' ')));
	if (strlen($m) < 16) return array('status'=>FALSE, 'error'=>nl2br(h(trim($error) !== '' ? $error : 'Failed to mount drive')));
	$u = get_usage();
	if (count($u) < 7) return array('status'=>FALSE, 'error'=>nl2br(h(trim($error) !== '' ? $error : 'Unable to read drive usage')));
	$u['status'] = TRUE;
	return $u;
}

//
// Get size of block device in bytes
//
function get_dev_bytes($drive) {
	$drive = sane_dev($drive);
	if ($drive === '') return 0;
	return intval(trim((string) shell_exec('blockdev --getsize64 '.escapeshellarg('/dev/'.$drive).' 2>/dev/null')));
}

//
// Get usage summary of mounted filesystem
//
function get_usage() {
	$mnt_arg = escapeshellarg(MOUNTPOINT);
	$free_bytes = intval(trim((string) shell_exec('df --block-size=1 --output=avail '.$mnt_arg.' 2>/dev/null | sed 1d')));
	$df = trim((string) shell_exec('df -HT '.$mnt_arg.' 2>/dev/null | tail -n 1'));
	if ($df === '' || strpos($df, MOUNTPOINT) === FALSE) return array();
	$df = preg_replace('/\s+/', ' ', $df);
	$list = explode(' ', $df);
	if (count($list) < 7) return array();
	// Pop columns from the right so device names containing any number of spaces are preserved
	$mnt  = array_pop($list);
	$pct  = array_pop($list);
	$free = array_pop($list);
	$used = array_pop($list);
	$size = array_pop($list);
	$fs   = array_pop($list);
	$dev  = implode(' ', $list);
	if (preg_match('/%/', $pct)) return array(
		'dev'        => $dev,
		'fs'         => $fs,
		'size'       => $size,
		'used'       => $used,
		'free'       => $free,
		'free_bytes' => $free_bytes,
		'pct'        => preg_replace('/[^0-9\.]/', '', $pct),
		'mnt'        => $mnt,
	);
	return array();
}

//
// Open directory selector dialog
//
function choose_dir($start=NULL, $message='Select destination folder') {
	if (is_null($start)) $start = '/'.trim(MOUNTPOINT, '/').'/';
	$cmd = 'yad --display=:0 --center --maximized --file-selection --directory'
		.' --filename='.escapeshellarg($start)
		.' --title='.escapeshellarg($message)
		.' --window-icon=folder --timeout=300 --close-on-unfocus 2>/dev/null';
	return trim((string) shell_exec($cmd));
}

//
// Open file selector dialog
//
function choose_file($start=NULL, $message='Select backup file') {
	if (is_null($start)) $start = '/'.trim(MOUNTPOINT, '/').'/';
	$cmd = 'yad --display=:0 --center --maximized --file-selection --file-filter="*.redo *.backup"'
		.' --filename='.escapeshellarg($start)
		.' --title='.escapeshellarg($message)
		.' --window-icon=folder-documents --timeout=300 --close-on-unfocus 2>/dev/null';
	return trim((string) shell_exec($cmd));
}

//
// Return absolute path under mountpoint with no trailing slash
//
function sane_path($path) {
	$path = str_replace('\\', '/', trim((string) $path));
	$path = preg_replace('/\.\.+/', '', $path);
	$path = preg_replace('#/+#', '/', $path);
	$path = preg_replace('#^'.preg_quote(MOUNTPOINT, '#').'/?#', '', $path);
	$path = trim($path, '/');
	$path = MOUNTPOINT.($path === '' ? '' : "/$path");
	return $path;
}

//
// Get IP and try to fetch hostname via rDNS
//
function get_host_details() {
	$cmd = 'hostname -I 2>/dev/null | awk \'{print $1}\'';
	$ip = trim((string) shell_exec($cmd));
	$name = '';
	if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP)) {
		$resolved = @gethostbyaddr($ip);
		if (is_string($resolved) && $resolved !== $ip) $name = $resolved;
	}
	return array(
		'ip'   => $ip,
		'name' => $name,
	);
}

//
// Show libnotify notice
//
function system_notice($title=NULL, $message="Welcome!", $icon='dialog-information') {
	$cmd = 'DISPLAY=:0 notify-send '.escapeshellarg((string) $title).' '.escapeshellarg((string) $message).' -i '.escapeshellarg((string) $icon).' 2>/dev/null';
	@exec($cmd);
}

//
// Unmount remote filesystem or partition
//
function unmount($loc=MOUNTPOINT, $force=TRUE) {
	$val = (string) shell_exec('umount '.($force ? '--force ' : '').escapeshellarg($loc).' 2>&1');
	if (preg_match('/busy/i', $val)) return FALSE;
	return TRUE;
}

//
// Unmount all mounted partitions belonging to a block device (e.g. 'sda', 'nvme0n1')
//
function unmount_drive($drive) {
	$drive = sane_dev($drive);
	if ($drive === '') return FALSE;
	$targets = glob('/dev/'.$drive.'*');
	if (!is_array($targets)) return TRUE;
	foreach ($targets as $dev) {
		if (!unmount($dev, TRUE)) return FALSE;
	}
	return TRUE;
}

//
// Exit application
//
function exit_app() {
	killall_ops();
	sync_drives();
	unmount();
	// Save empty status
	set_status(new stdClass());
	@exec('killall chromium 2>/dev/null');
}

//
// Kill all backup/restore operations
//
function killall_ops() {
	@unlink(CMD_FILE);
	if (file_exists(PID_FILE)) {
		$pid = intval(trim((string) file_get_contents(PID_FILE)));
		if ($pid > 1) {
			@exec('kill -9 -- -'.$pid.' 2>/dev/null');
		}
		@unlink(PID_FILE);
	}
	@exec('pkill -9 -f '.escapeshellarg('^partclone\.').' 2>/dev/null');
	unmount();
}

//
// Execute a piped process we can write data to
//
function open_pipe_command($cmd, $data) {
	$descriptorspec = array(
		0 => array("pipe", "r"), // STDIN: Pipe the child will read from
		1 => array("pipe", "w"), // STDOUT: Pipe the child will write to
		2 => array("pipe", "w"), // STDERR: Pipe the child writes errors to
	);
	$process = proc_open($cmd, $descriptorspec, $pipes);
	if (is_resource($process)) {
		fwrite($pipes[0], $data);
		fclose($pipes[0]);
		$output = (string) stream_get_contents($pipes[1]);
		fclose($pipes[1]);
		$error = (string) stream_get_contents($pipes[2]);
		fclose($pipes[2]);
		$return_value = proc_close($process);
		if ($return_value !== 0) return trim($error.PHP_EOL.$output);
		return NULL;
	}
	return 'Failed to execute command';
}

//
// Scan network for shared drives (CIFS)
//
function search_network_shares() {
	$sharelist = array();
	$has_smbtree = trim((string) shell_exec('command -v smbtree 2>/dev/null'));
	if ($has_smbtree === '') return $sharelist;
	$raw = trim((string) shell_exec('smbtree -N 2>/dev/null'));
	if ($raw === '') return $sharelist;
	$sharedata = explode(PHP_EOL, $raw);
	$domain = '';
	foreach ($sharedata as $sd) {
		if (preg_match('/^(\w*)$/', $sd)) $domain = trim($sd);
		$matches = array();
		if (preg_match('/\\\\\\\(\w*)\\\\(\w| )*  */', $sd, $matches)) {
			list($location, $host, $path) = $matches;
			$sharelist[] = array(
				'domain'   => trim($domain),
				'location' => trim($location),
				'host'     => $host,
				'path'     => $path,
			);
		}
	}
	return $sharelist;
}

//
// Insert javascript snippet to activate tooltips
//
function activate_tooltips() {
	print '
	<script>
	$("body").off("click.redotooltip").on("click.redotooltip", "*", function(){ $(\'[data-toggle="tooltip"]\').tooltip("hide"); });
	$(document).ready(function() {
		$(\'[data-toggle="tooltip"]\').tooltip({
			container: "body",
			placement: "auto right",
			trigger: "hover",
			html: true
		});
	});
	</script>';
}

//
// Show a fatal error message and optional back button
//
function crash($message="Something went wrong!", $page=NULL) {
	print "<div class='alert alert-danger'><p><i class='fas fa-exclamation-triangle'></i> <b>".h($message)."</b></p></div>";
	$safe_page = preg_replace('/[^a-z0-9\-]/', '', (string) $page);
	if ($safe_page !== '') {
		print "<div class='row'>";
		print "  <div class='col-xs-12 text-center'>";
		print "    <button class='btn btn-default' onClick='$(\"#content\").load(\"action.php?page=".$safe_page."\");'>&lt; Back</button>";
		print "  </div>";
		print "</div>";
	}
	beep('warning');
	die();
}

//
// Convert encoded data
//
function convert_data($data) {
	return convert_uudecode(base64_decode($data));
}

//
// Show debug information for development
//
function debug() {
	return;
}

//
// Play specified beep sound
//
function beep($type='error') {
	switch ($type) {
	case 'done':
		$a = '-l 100 -f 1200 -n -l 100 -f 1800 -n -l 100 -f 2400';
		break;
	case 'warning':
		$a = '-f 250 -r 3 -l 50';
		break;
	case 'error':
	default:
		$a = '-l 1000 -f 100';
	}
	@exec('beep '.$a.' 2>/dev/null');
}

//
// Atomically write a command for redo-monitor
//
function queue_command($cmd) {
	@unlink(EXIT_FILE);
	$tmp = CMD_FILE.'.tmp';
	file_put_contents($tmp, $cmd);
	rename($tmp, CMD_FILE);
}

//
// Return last command exit code from redo-monitor, or NULL if not finished
//
function get_cmd_exit_code() {
	if (!file_exists(EXIT_FILE)) return NULL;
	return intval(trim((string) file_get_contents(EXIT_FILE)));
}

//
// Initialize a new backup, return any errors
//
function backup_init() {
	global $status;
	if (empty($status->id)) return 'Invalid backup name';
	$parts = array_values((array) ($status->parts ?? array()));
	if (count($parts) < 1) return 'No partitions selected';
	$status->parts = $parts;
	$status->progress = array(
		'wait' => $parts,
		'exec' => array(),
		'done' => array(),
	);
	$status->start_time = time();
	$status->details = array();
	$status->bytes_total = 0;
	$status->bytes_done = 0;
	$disks = get_disks();
	foreach ($parts as $p) {
		$part_bytes = get_dev_bytes($p);
		$status->bytes_total += $part_bytes;
		foreach ($disks->blockdevices as $d) {
			if ($d->name != $status->drive || !property_exists($d, 'children') || !is_array($d->children)) continue;
			foreach ($d->children as $c) {
				if ($c->name != $p) continue;
				$da = array();
				if (!empty($c->label)) $da[] = $c->label;
				if (!empty($c->os)) $da[] = $c->os;
				$desc = trim(implode(' ', $da));
				$status->details[$p] = array(
					'bytes' => $part_bytes,
					'size'  => (string) ($c->size ?? ''),
					'type'  => (string) ($c->ptdesc ?? ''),
					'fs'    => (string) ($c->fstype ?? ''),
					'desc'  => $desc,
				);
			}
		}
	}
	$json_data = array(
		'id'          => $status->id,
		'version'     => get_version(),
		'timestamp'   => date('r'),
		'notes'       => (string) ($status->notes ?? ''),
		'drive_bytes' => get_dev_bytes($status->drive),
		'parts'       => $status->details,
		'mbr_bin'     => base64_encode(extract_mbr($status->drive)),
		'sfd_bin'     => base64_encode(extract_sfd($status->drive)),
	);
	$json_file = sane_path($status->dir ?? '').'/'.$status->id.'.'.FILE_EXTENSION;
	if (file_exists($json_file)) return 'File already exists ('.$json_file.')';
	$written = file_put_contents($json_file, json_encode($json_data));
	if ($written === FALSE) return 'Unable to write file ('.$json_file.')';
	$status->logline = 0;
	set_status($status);
	@unlink(EXIT_FILE);
	@file_put_contents(LOG_FILE, '');
	return NULL;
}

//
// Initialize a new restore, return any errors
//
function restore_init() {
	global $status;
	if (empty($status->type)) return 'Invalid restore operation type';
	$parts = (array) ($status->parts ?? array());
	if (count($parts) < 1) return 'No partitions selected';
	$status->progress = array(
		'wait' => array_keys($parts),
		'exec' => array(),
		'done' => array(),
	);
	$status->start_time = time();
	$status->bytes_total = 0;
	$status->bytes_done = 0;
	foreach ($parts as $sp => $tp) {
		$status->bytes_total += intval($status->image->parts->$sp->bytes ?? 0);
	}
	$status->logline = 0;
	set_status($status);
	@unlink(EXIT_FILE);
	@file_put_contents(LOG_FILE, '');
	if ($status->type === 'baremetal') {
		$drive = sane_dev($status->drive ?? '');
		if ($drive === '') return 'Invalid target drive';
		$dev_arg = escapeshellarg('/dev/'.$drive);
		// Restore MBR and partition table
		$mbr = tempnam(TMP_DIR, 'mbr_');
		file_put_contents($mbr, base64_decode((string) ($status->image->mbr_bin ?? '')));
		$sfd = tempnam(TMP_DIR, 'sfd_');
		file_put_contents($sfd, base64_decode((string) ($status->image->sfd_bin ?? '')));
		if (!unmount_drive($drive)) {
			@unlink($mbr);
			@unlink($sfd);
			return "Target partition busy or unable to be unmounted";
		}
		$log  = (string) shell_exec("wipefs --all --force $dev_arg 2>&1");
		usleep(500000);
		$log .= (string) shell_exec("dd if=".escapeshellarg($mbr)." of=$dev_arg bs=32768 count=1 2>&1");
		$log .= (string) shell_exec("sync 2>&1");
		usleep(500000);
		$log .= (string) shell_exec("sfdisk --force $dev_arg < ".escapeshellarg($sfd)." 2>&1");
		$log .= (string) shell_exec("sync 2>&1");
		usleep(500000);
		$log .= (string) shell_exec("partprobe $dev_arg 2>&1");
		usleep(500000);
		@unlink($mbr);
		@unlink($sfd);
		file_put_contents(LOG_FILE, $log, FILE_APPEND);
		if (!empty($status->source)) {
			$vars = array('type'=>'local', 'local_part'=>$status->source);
			mount_drive($vars);
		}
	}
	foreach ($parts as $src => $dst) {
		// Make sure the destination partitions exist and are large enough
		$dst_size = get_dev_bytes($dst);
		$src_bytes = intval($status->image->parts->$src->bytes ?? 0);
		if ($dst_size <= 0) {
			return "Destination partition $dst does not exist or could not be read";
		}
		if ($dst_size < $src_bytes) {
			return "Original partition $src ($src_bytes bytes) will not fit on destination $dst ($dst_size bytes)";
		}
	}
	return NULL;
}

//
// Initialize verification of a backup image, return any errors
//
function verify_init() {
	global $status;
	if (empty($status->type)) return 'Invalid verify operation type';
	$parts = (array) ($status->parts ?? array());
	if (count($parts) < 1) return 'No partitions selected';
	$status->progress = array(
		'wait' => array_keys($parts),
		'exec' => array(),
		'done' => array(),
	);
	$status->start_time = time();
	$status->bytes_total = 0;
	$status->bytes_done = 0;
	foreach ($parts as $sp => $tp) {
		$status->bytes_total += intval($status->image->parts->$sp->bytes ?? 0);
	}
	$status->logline = 0;
	set_status($status);
	@unlink(EXIT_FILE);
	@file_put_contents(LOG_FILE, '');
	return NULL;
}

//
// Retrieve backup image information from .redo file
//
function get_image_info() {
	global $status;
	if ( !property_exists($status, 'file') || empty($status->file) )
		return 'No backup file specified';
	$real_file = sane_path($status->file);
	if (!file_exists($real_file))
		return 'Backup file not found ('.$status->file.')';
	if (preg_match('/\.backup$/', $status->file)) {
		// Old .backup format from version 1.0.4 or earlier
		$legacy = get_legacy_image_info();
		$data = json_decode($legacy);
		if (!is_object($data)) return is_string($legacy) ? $legacy : 'Unable to interpret legacy backup file';
	} else {
		// New .redo format from version 2.0.0 or later
		$data = json_decode((string) file_get_contents($real_file));
	}
	if (!is_object($data))
		return 'Unable to interpret backup file: '.gettype($data);
	return $data;
}

//
// Retrieve legacy backup image information from old .backup file (v1.0.x)
//
function get_legacy_image_info() {
	global $status;
	$prefix_path = sane_path(preg_replace('/\.backup$/', '', $status->file));
	$drive_size = @file_get_contents($prefix_path.'.size');
	if ($drive_size === FALSE || intval(trim($drive_size)) === 0)
		return 'Unable to get original drive size of legacy image';
	$mbr_data = @file_get_contents($prefix_path.'.mbr');
	if ($mbr_data === FALSE || strlen($mbr_data) < 32768)
		return 'Unable to open MBR data of legacy image';
	$sfd_file = @file($prefix_path.'.sfdisk');
	if ($sfd_file === FALSE)
		return 'Unable to open sfdisk data of legacy image';
	// Reformat legacy sfdisk data to ignore extraneous lines that cause errors
	$sfd_data = '';
	foreach ($sfd_file as $l) {
		if (!preg_match('/^$|^    \-/', $l)) $sfd_data .= $l;
	}
	if (strlen($sfd_data) < 128)
		return 'Unable to open sfdisk data of legacy image';
	$timestamp = date('r', filemtime($prefix_path.'.backup'));
	$img_parts = explode("\n", trim((string) file_get_contents($prefix_path.'.backup')));
	$parts = array();
	foreach ($img_parts as $p) {
		$p = sane_dev(trim($p));
		if ($p === '') continue;
		$part_num = preg_replace('/[^0-9]/', '', $p);
		$info_file = TMP_DIR.$p.'.info';
		$part_img = $prefix_path.'_part'.$part_num.'.000';
		$cmd = 'cat '.escapeshellarg($part_img)
			.' | pigz --decompress --stdout'
			.' | partclone.info --logfile '.escapeshellarg($info_file).' --source - 2>/dev/null';
		shell_exec($cmd);
		$details = (string) @file_get_contents($info_file);
		@unlink($info_file);
		// Get blocksize
		$blocksize = preg_match('/Block size:\s+(\d+) Byte/', $details, $matches) ? intval($matches[1]) : 0;
		// Get size
		$blocks = preg_match('/Device size:\s+(.*) = (\d+) Blocks/', $details, $matches) ? intval($matches[2]) : 0;
		$size_mb = ($blocks * $blocksize) / (1024 ** 2);
		if ($size_mb > 1000) {
			$size = round($size_mb / 1024, 2).'G';
		} else {
			$size = round($size_mb, 2).'M';
		}
		// Get filesystem
		$fs = preg_match('/File system:\s+(.*)/', $details, $matches) ? trim($matches[1]) : 'raw';
		$parts[$p] = array(
			'bytes' => $blocks * $blocksize,
			'size'  => $size,
			'type'  => strtoupper($fs),
			'fs'    => strtolower($fs),
			'desc'  => '',
		);
	}
	$data = array(
		'id'          => basename($prefix_path),
		'version'     => '1.0.x',
		'timestamp'   => $timestamp,
		'notes'       => 'Legacy backup image',
		'drive_bytes' => intval(trim($drive_size)),
		'parts'       => $parts,
		'mbr_bin'     => base64_encode($mbr_data),
		'sfd_bin'     => base64_encode($sfd_data),
	);
	return json_encode($data);
}

//
// Build safe shell glob for partition image files
//
function get_image_glob($file, $version, $src) {
	$src = sane_dev($src);
	if (is_legacy($version)) {
		$prefix_path = sane_path(preg_replace('/\.backup$/', '', $file));
		$part_num = preg_replace('/[^0-9]/', '', $src);
		return escapeshellarg($prefix_path.'_part'.$part_num.'.').'???';
	}
	$prefix_path = sane_path(preg_replace('/\.redo$/', '', $file));
	return escapeshellarg($prefix_path.'_'.$src.'_').'??*.img';
}

//
// Backup the given partition
//
function backup_part($dev) {
	global $status;
	if (process_running())
		return array('ok' => FALSE, 'error' => 'A process is already running!');
	$dev = sane_dev($dev);
	if ($dev === '') return array('ok' => FALSE, 'error' => 'Invalid partition specified');
	@unlink(TMP_DIR.$dev.'.log');
	$fs = (string) ($status->details->$dev->fs ?? '');
	$fs_tool = get_fs_tool($fs);
	$fs_mode = ($fs_tool !== 'dd') ? '--clone' : '';
	$out_prefix = sane_path($status->dir ?? '').'/'.preg_replace('/[^a-zA-Z0-9\-\_]/', '', (string) $status->id).'_'.$dev.'_';
	$cmd = "partclone.$fs_tool $fs_mode --force --UI-fresh 1 --logfile ".escapeshellarg(TMP_DIR.$dev.'.log')
		." --source ".escapeshellarg('/dev/'.$dev)." --no_block_detail"
		." | pigz --stdout"
		." | split --numeric-suffixes=1 --suffix-length=3 --additional-suffix=.img --bytes=4096M - "
		.escapeshellarg($out_prefix);
	queue_command($cmd);
	return array('ok' => TRUE, 'cmd' => $cmd);
}

//
// Restore the given partition to the given target
//
function restore_part($src, $dst=NULL) {
	global $status;
	if ($dst === NULL) $dst = $src;
	if (process_running())
		return array('ok' => FALSE, 'error' => 'A process is already running!');
	$src = sane_dev($src);
	$dst = sane_dev($dst);
	if ($src === '' || $dst === '') return array('ok' => FALSE, 'error' => 'Invalid source or destination partition');
	@unlink(TMP_DIR.$src.'.log');
	if (!unmount('/dev/'.$dst))
		return array('ok' => FALSE, 'error' => 'Unable to unmount target partition /dev/'.$dst);
	$image_files = get_image_glob($status->file, $status->image->version, $src);
	// Use of partclone.restore deprecated; use filesystem-specific binary with "--restore"
	$fs_tool = get_fs_tool($status->image->parts->$src->fs ?? '');
	$cmd = "cat $image_files"
		." | pigz --decompress --stdout"
		." | partclone.$fs_tool --restore --force --UI-fresh 1"
		." --logfile ".escapeshellarg(TMP_DIR.$src.'.log')
		." --overwrite ".escapeshellarg('/dev/'.$dst)." --no_block_detail";
	queue_command($cmd);
	return array('ok' => TRUE, 'cmd' => $cmd);
}

//
// Verify the integrity of the given image
//
function verify_part($src) {
	global $status;
	if (process_running())
		return array('ok' => FALSE, 'error' => 'A process is already running!');
	$src = sane_dev($src);
	if ($src === '') return array('ok' => FALSE, 'error' => 'Invalid partition specified');
	@unlink(TMP_DIR.$src.'.log');
	$image_files = get_image_glob($status->file, $status->image->version, $src);
	$cmd = "cat $image_files"
		." | pigz --decompress --stdout"
		." | partclone.chkimg --force --UI-fresh 1 --source -"
		." --logfile ".escapeshellarg(TMP_DIR.$src.'.log')." --no_block_detail";
	queue_command($cmd);
	return array('ok' => TRUE, 'cmd' => $cmd);
}

//
// Shared partclone log parser for backup, restore, and verify AJAX endpoints
//
function parse_partclone_log(&$status, &$return, $mode) {
	$part_name = $status->progress->exec[0];
	$part_details = ($mode === 'backup') ? ($status->details->$part_name ?? NULL) : ($status->image->parts->$part_name ?? NULL);
	$part_bytes = intval($part_details->bytes ?? 0);
	$part_count = count((array) $status->parts);
	$part_num = count($status->progress->done) + 1;
	if ($part_num > $part_count) $part_num = $part_count;
	$return['part_num'] = $part_num.' of '.$part_count;

	$log_lines = get_log_lines();
	if (count($log_lines) > 0) $return['log_msg'] = implode("\n", $log_lines);

	$part_pct = NULL;
	$last_err = '';
	$verb_map = array(
		'backup'  => array('ing' => 'Saving image of device',   'done' => "Finished imaging $part_name",          'match' => '/^Cloned successfully\.$/'),
		'restore' => array('ing' => 'Restoring image of device', 'done' => "Finished restoring image of $part_name", 'match' => '/^Cloned successfully\.$/'),
		'verify'  => array('ing' => 'Verifying image of device', 'done' => "Finished verifying $part_name",        'match' => '/^Checked successfully\.$/'),
	);
	$cfg = $verb_map[$mode];

	foreach ($log_lines as $l) {
		$matches = array();
		if (preg_match('/^(Starting|Reading|Calculating|Syncing)/', $l))
			$return['details'] = $l;
		if (preg_match('/^Elapsed.*%$/', $l))
			$return['details'] = 'Finding areas with data... '.trim($l, ',');
		if (preg_match('/^File system:\s+(.*)$/', $l, $matches))
			$return['part_mode'] = $matches[1];
		if (preg_match('/^Device size:\s+(.*) =/', $l, $matches))
			$return['part_size'] = str_replace(' ', '', $matches[1]);
		if (preg_match('/^Space in use:\s+(.*) =/', $l, $matches))
			$return['part_used'] = str_replace(' ', '', $matches[1]);
		if (preg_match('/^Elapsed.*min,$/', $l)) {
			$secs = max(0, time() - intval($status->start_time));
			$elapsed = floor($secs / 3600).gmdate(":i:s", $secs % 3600);
			$elapsed = preg_replace('/^0+\:/', '', $elapsed);
			$return['details'] = $cfg['ing'].' '.$part_name.'... Total time elapsed: '.$elapsed;
			$cols = explode(', ', $l);
			if (count($cols) >= 4) {
				list($e, $r, $p, $s) = $cols;
				$return['time_elapsed'] = trim(preg_replace('/[^0-9\:]/', '', $e), ':');
				$return['time_remaining'] = trim(preg_replace('/[^0-9\:]/', '', $r), ':');
				$return['speed'] = preg_replace('/Rate\:\s+|,/', '', $s);
				$return['part_pct'] = preg_replace('/[^0-9\.\%]/', '', $p);
				// Ignore partclone's initial report of 1.00% complete when speed is "0.00byte/min"
				if (preg_match('/0\.00byte/', $return['speed']) && $return['part_pct'] === '1.00%') {
					$return['part_pct'] = '0.00%';
				}
				$part_pct = floatval($return['part_pct']);
			}
		}
		if (preg_match('/ERROR|WARNING|fail|No such file/i', $l)) {
			$last_err = $l;
			if ($mode === 'verify' && preg_match('/ERROR|WARNING/i', $l)) {
				ajax_abort($l);
			}
			$return['details'] = $l;
		}
		if ($mode === 'restore') {
			if (preg_match('/is smaller than source/', $l))
				ajax_abort('The target partition is too small');
			if (preg_match('/abort|No space left on device/', $l))
				ajax_abort('No space left on device or target partition does not exist');
			if (preg_match('/^This is not partclone image/', $l))
				ajax_abort('Invalid or corrupted partition image');
		}
		if (preg_match('/Input\/output error/i', $l))
			ajax_abort('Read/write error. Common causes: Drive failure, bad sectors, network disconnection, filesystem errors');
		if (preg_match('/broken pipe/i', $l))
			ajax_abort($mode === 'backup'
				? 'Error saving backup: Target drive or network may have disconnected'
				: 'Error reading image: Source drive may have disconnected');
		if (preg_match($cfg['match'], $l)) {
			$return['details'] = $cfg['done'];
			$part_pct = 100.0;
			$status->progress->done[] = array_shift($status->progress->exec);
			set_status($status);
		}
		if (count($status->progress->exec) > 0 && !is_null($part_pct)) {
			$status->bytes_done = 0;
			foreach ($status->progress->done as $d) {
				$d_info = ($mode === 'backup') ? ($status->details->$d ?? NULL) : ($status->image->parts->$d ?? NULL);
				$status->bytes_done += intval($d_info->bytes ?? 0);
			}
			$status->bytes_done += intval(($part_pct / 100.0) * $part_bytes);
			$overall_pct = ($status->bytes_total > 0)
				? min(100, round((100 * $status->bytes_done) / $status->bytes_total, 2))
				: 0;
			$return['overall_pct'] = $overall_pct;
			set_status($status);
		}
	}

	// Detect unexpected exit/failure of the background pipeline so UI never hangs indefinitely
	if (count($status->progress->exec) > 0 && !process_running()) {
		$rc = get_cmd_exit_code();
		if ($rc !== NULL) {
			$msg = ($last_err !== '')
				? $last_err
				: "Operation failed unexpectedly while processing $part_name (exit code $rc)";
			ajax_abort($msg);
		}
	}
}

//
// Determine if the image version is older than this release
//
function is_legacy($ver) {
	if (version_compare((string) $ver, '2.0', '<')) return TRUE;
	return FALSE;
}

//
// Return an array of new lines from the process log
//
function get_log_lines() {
	global $status;
	if (!file_exists(LOG_FILE)) return array();
	$data = trim((string) file_get_contents(LOG_FILE));
	if ($data === '') return array();
	$data = preg_replace('/\r/', "\n", $data);
	$data = preg_replace('/\n\s+\n/', "\n", $data);
	$lines = explode("\n", $data);
	$offset = intval($status->logline ?? 0);
	$status->logline = count($lines);
	set_status($status);
	return array_slice($lines, $offset);
}

//
// Abort AJAX processing and return an error to the AJAX call
//
function ajax_abort($error) {
	killall_ops();
	beep('error');
	$return = array(
		'log_msg' => (string) $error,
		'status'  => FALSE,
	);
	header('Content-Type: application/json; charset=utf-8');
	exit(json_encode($return));
}

//
// Check if a backup/restore process is currently queued or running
//
function process_running() {
	if (file_exists(CMD_FILE)) return TRUE;
	if (file_exists(PID_FILE)) {
		$pid = intval(trim((string) file_get_contents(PID_FILE)));
		if ($pid > 1 && is_dir('/proc/'.$pid)) return TRUE;
	}
	$procs = intval(trim((string) shell_exec('pgrep --count partclone 2>/dev/null')));
	return ($procs > 0);
}

//
// Sync drives to flush all writes
//
function sync_drives() {
	shell_exec('sync');
}

//
// Sanitize a device identifier (e.g. 'sda', 'sda1', 'nvme0n1p1')
//
function sane_dev($dev) {
	return preg_replace('/[^a-zA-Z0-9\-\_]/', '', (string) $dev);
}

//
// Fetch sfdisk-formatted partition table data
//
function extract_sfd($dev) {
	$dev = sane_dev($dev);
	if ($dev === '') return '';
	$sf_file = tempnam(TMP_DIR, 'sfd_');
	@exec('sfdisk --dump '.escapeshellarg('/dev/'.$dev).' > '.escapeshellarg($sf_file).' 2>/dev/null');
	$data = (string) @file_get_contents($sf_file);
	@unlink($sf_file);
	return $data;
}

//
// Fetch MBR from drive
//
function extract_mbr($dev) {
	$dev = sane_dev($dev);
	if ($dev === '') return '';
	$mbr_file = tempnam(TMP_DIR, 'mbr_');
	@exec('dd if='.escapeshellarg('/dev/'.$dev).' of='.escapeshellarg($mbr_file).' bs=32k count=1 2>/dev/null');
	$data = (string) @file_get_contents($mbr_file);
	@unlink($mbr_file);
	return $data;
}

?>
