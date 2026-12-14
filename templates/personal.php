<?php
/** @var array $_ */
?>
<div id="peertubeuploader-personal" class="section">
	<h2>PeerTube</h2>
	<p class="settings-hint">Σύνδεσε έναν ή περισσότερους λογαριασμούς PeerTube (οποιοδήποτε instance). Μετά, από το context menu ενός αρχείου video στο Files διάλεξε «Upload to PeerTube».</p>

	<h3>Συνδεδεμένοι λογαριασμοί</h3>
	<ul id="ptu-accounts"></ul>

	<?php if ($_['canConnect']) { ?>
	<h3>Σύνδεση με SSO</h3>
	<p class="settings-hint">Για λογαριασμούς που μπαίνουν στο PeerTube με SSO. Αν είσαι ήδη συνδεδεμένος στο SSO, δεν θα σου ζητηθεί τίποτα.</p>
	<p><label>URL instance<br><input type="url" id="ptu-sso-url" size="45" placeholder="https://video.example.com" value="<?php p($_['defaultUrl']); ?>"></label></p>
	<p><button id="ptu-sso" class="primary">Σύνδεση με SSO</button> <span id="ptu-sso-msg" role="status"></span></p>

	<h3>Νέα σύνδεση</h3>
	<p><label>URL instance<br><input type="url" id="ptu-url" size="45" placeholder="https://video.example.com"></label></p>
	<p><label>Τρόπος σύνδεσης<br>
		<select id="ptu-method">
			<option value="password">Username και κωδικός (προαιρετικά με κωδικό 2FA)</option>
			<option value="token">Refresh token (για SSO, LDAP, OIDC ή άλλη εξωτερική ταυτοποίηση)</option>
		</select></label></p>
	<div id="ptu-pw-fields">
		<p><label>Username ή email<br><input type="text" id="ptu-username" autocomplete="off"></label></p>
		<p><label>Κωδικός<br><input type="password" id="ptu-password" autocomplete="new-password"></label></p>
		<p id="ptu-otp-row" hidden><label>Κωδικός 2FA (6 ψηφία)<br><input type="text" id="ptu-otp" inputmode="numeric" autocomplete="one-time-code"></label></p>
	</div>
	<div id="ptu-token-fields" hidden>
		<p class="settings-hint">Συνδέσου στο PeerTube από τον browser, άνοιξε τα εργαλεία προγραμματιστή, Storage, Local Storage του instance και αντίγραψε την τιμή του <code>refresh_token</code>. Το Nextcloud θα κρατά και θα ανανεώνει τα tokens.</p>
		<p><label>Refresh token<br><input type="password" id="ptu-refresh" size="50" autocomplete="off"></label></p>
	</div>
	<p><label>Όνομα λογαριασμού (προαιρετικό)<br><input type="text" id="ptu-label"></label></p>
	<p><button id="ptu-connect">Σύνδεση</button> <span id="ptu-msg" role="status"></span></p>
	<?php } ?>

	<h3>Πρόσφατα uploads</h3>
	<table class="grid" id="ptu-uploads"><thead><tr><th>Τίτλος</th><th>Κατάσταση</th><th>Σφάλμα</th></tr></thead><tbody></tbody></table>
</div>
