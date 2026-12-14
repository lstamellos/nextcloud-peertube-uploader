(function () {
	'use strict';
	const $ = (id) => document.getElementById(id);
	document.addEventListener('DOMContentLoaded', () => {
		const btn = $('ptu-save');
		if (!btn) { return; }
		btn.addEventListener('click', async () => {
			const body = {
				users_can_connect: $('ptu-users-connect').checked,
				allowed_hosts: $('ptu-hosts').value,
				chunk_mb: $('ptu-chunk').value,
				verify_tls: $('ptu-verify').checked,
				auto_enabled: $('ptu-auto').checked,
				auto_account_id: $('ptu-auto-account').value,
				auto_privacy: $('ptu-auto-privacy').value,
				auto_folder: $('ptu-auto-folder').value,
			};
			const r = await fetch(OC.generateUrl('/apps/peertubeuploader/settings'), {
				method: 'POST',
				headers: { 'Content-Type': 'application/json', requesttoken: OC.requestToken },
				body: JSON.stringify(body),
			});
			const msg = $('ptu-msg');
			msg.textContent = r.ok ? 'Αποθηκεύτηκε' : 'Σφάλμα (HTTP ' + r.status + ')';
			msg.style.color = r.ok ? 'var(--color-success)' : 'var(--color-error)';
		});
	});
})();
