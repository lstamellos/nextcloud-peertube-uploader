<?php
/** @var array $_ */
/** @var \OCP\IL10N $l */
?>
<div id="peertubeuploader-settings" class="section">
	<h2>PeerTube Uploader</h2>
	<p class="settings-hint">Οι χρήστες συνδέουν τους λογαριασμούς PeerTube από τις Προσωπικές ρυθμίσεις και ανεβάζουν video από το context menu του Files («Upload to PeerTube»).</p>

	<p><label><input type="checkbox" id="ptu-users-connect" <?php if ($_['usersCanConnect']) { echo 'checked'; } ?>> Οι χρήστες μπορούν να συνδέουν δικούς τους λογαριασμούς</label></p>
	<p><label>Επιτρεπτά instances (hostnames χωρισμένα με κόμμα· κενό = οποιοδήποτε instance)<br>
		<input type="text" id="ptu-hosts" size="50" placeholder="video.example.com" value="<?php p($_['allowedHosts']); ?>"></label></p>
	<p><label>Μέγεθος chunk (MB)<br><input type="number" min="1" max="256" id="ptu-chunk" value="<?php p($_['chunkMb']); ?>"></label></p>
	<p><label><input type="checkbox" id="ptu-verify" <?php if ($_['verifyTls']) { echo 'checked'; } ?>> Έλεγχος πιστοποιητικού TLS</label></p>

	<h3>Αυτόματο upload (προαιρετικό)</h3>
	<p class="settings-hint">Ανεβάζει όλα τα νέα video (όλων των χρηστών, ή του φακέλου-φίλτρου) στον λογαριασμό που διαλέγεις, με τίτλο το όνομα αρχείου και το πρώτο κανάλι του λογαριασμού. Ο λογαριασμός πρέπει να είναι συνδεδεμένος στο δικό σου προφίλ.</p>
	<p><label><input type="checkbox" id="ptu-auto" <?php if ($_['autoEnabled']) { echo 'checked'; } ?>> Ενεργοποίηση αυτόματου upload</label></p>
	<p><label>Λογαριασμός<br>
		<select id="ptu-auto-account">
			<option value="0">—</option>
			<?php foreach ($_['accounts'] as $a) { ?>
				<option value="<?php p($a['id']); ?>" <?php if ($_['autoAccountId'] === $a['id']) { echo 'selected'; } ?>><?php p($a['label']); ?></option>
			<?php } ?>
		</select></label></p>
	<p><label>Privacy<br>
		<select id="ptu-auto-privacy">
			<?php foreach ([1 => 'Δημόσιο', 2 => 'Μη καταχωρημένο', 3 => 'Ιδιωτικό', 4 => 'Εσωτερικό'] as $v => $t) { ?>
				<option value="<?php p($v); ?>" <?php if ($_['autoPrivacy'] === $v) { echo 'selected'; } ?>><?php p($t); ?></option>
			<?php } ?>
		</select></label></p>
	<p><label>Φάκελος-φίλτρο (σχετικά με τον home κάθε χρήστη, κενό = όλα)<br><input type="text" id="ptu-auto-folder" value="<?php p($_['autoFolder']); ?>"></label></p>

	<p><button id="ptu-save" class="primary">Αποθήκευση</button> <span id="ptu-msg" role="status"></span></p>
</div>
