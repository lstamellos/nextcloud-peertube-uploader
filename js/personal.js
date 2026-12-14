(function () {
	'use strict';
	const $ = (id) => document.getElementById(id);
	const api = (p) => OC.generateUrl('/apps/peertubeuploader' + p);
	const H = { 'Content-Type': 'application/json', requesttoken: OC.requestToken };
	const STATUS = { pending: 'Σε αναμονή', uploading: 'Ανεβαίνει', retry: 'Νέα προσπάθεια', done: 'Ολοκληρώθηκε', failed: 'Απέτυχε' };

	function msg(text, ok, id) {
		const m = $(id || 'ptu-msg');
		if (!m) { return; }
		m.textContent = text;
		m.style.color = ok ? 'var(--color-success)' : 'var(--color-error)';
	}

	function el(tag, text, attrs) {
		const e = document.createElement(tag);
		if (text !== undefined) { e.textContent = text; }
		Object.assign(e, attrs || {});
		return e;
	}

	async function loadAccounts() {
		const ul = $('ptu-accounts');
		const accounts = await (await fetch(api('/accounts'), { headers: H })).json();
		ul.replaceChildren();
		if (!accounts.length) { ul.append(el('li', 'Κανένας λογαριασμός ακόμα.')); }
		for (const a of accounts) {
			const li = el('li', a.label + ' (' + a.username + ' @ ' + a.url + ')' + (a.status !== 'ok' ? ' — χρειάζεται νέα σύνδεση' : '') + ' ');
			const del = el('button', 'Αποσύνδεση');
			del.addEventListener('click', async () => {
				if (!confirm('Αποσύνδεση του λογαριασμού ' + a.label + ';')) { return; }
				await fetch(api('/accounts/' + a.id), { method: 'DELETE', headers: H });
				loadAccounts();
			});
			li.append(del);
			ul.append(li);
		}
	}

	async function loadUploads() {
		const body = $('ptu-uploads').tBodies[0];
		const rows = await (await fetch(api('/uploads'), { headers: H })).json();
		body.replaceChildren();
		for (const u of rows) {
			const tr = el('tr');
			tr.append(el('td', u.title), el('td', STATUS[u.status] || u.status), el('td', u.error || ''));
			body.append(tr);
		}
	}

	// Αποτέλεσμα της επιστροφής από το SSO (?ptu=...).
	function showSsoResult() {
		const result = new URLSearchParams(location.search).get('ptu');
		if (!result) { return; }
		history.replaceState(null, '', location.pathname);
		const text = {
			ok: 'Ο λογαριασμός συνδέθηκε.',
			expired: 'Η σύνδεση δεν ξεκίνησε από εδώ ή έληξε. Δοκίμασε ξανά.',
			failed: 'Η σύνδεση SSO απέτυχε. Δοκίμασε ξανά ή δες το log του Nextcloud.',
		}[result];
		if (text) { msg(text, result === 'ok', 'ptu-sso-msg'); }
	}

	function setupSso() {
		$('ptu-sso').addEventListener('click', async () => {
			msg('Μετάβαση στο SSO…', true, 'ptu-sso-msg');
			const r = await fetch(api('/sso-start'), { method: 'POST', headers: H, body: JSON.stringify({ url: $('ptu-sso-url').value }) });
			const j = await r.json().catch(() => ({}));
			if (r.ok) { location.assign(j.redirect); } else { msg(j.message || ('HTTP ' + r.status), false, 'ptu-sso-msg'); }
		});
	}

	document.addEventListener('DOMContentLoaded', () => {
		if (!$('ptu-accounts')) { return; }
		loadAccounts();
		loadUploads();
		const method = $('ptu-method');
		if (!method) { return; }
		setupSso();
		showSsoResult();
		method.addEventListener('change', () => {
			$('ptu-pw-fields').hidden = method.value !== 'password';
			$('ptu-token-fields').hidden = method.value !== 'token';
		});
		$('ptu-connect').addEventListener('click', async () => {
			msg('Σύνδεση…', true);
			const r = await fetch(api('/accounts'), {
				method: 'POST',
				headers: H,
				body: JSON.stringify({
					url: $('ptu-url').value, method: method.value, label: $('ptu-label').value,
					username: $('ptu-username').value, password: $('ptu-password').value,
					otp: $('ptu-otp').value, refresh_token: $('ptu-refresh').value,
				}),
			});
			const j = await r.json().catch(() => ({}));
			if (r.ok) {
				['ptu-password', 'ptu-otp', 'ptu-refresh'].forEach((i) => { $(i).value = ''; });
				$('ptu-otp-row').hidden = true;
				msg('Ο λογαριασμός συνδέθηκε.', true);
				loadAccounts();
			} else {
				if (j.needsOtp) { $('ptu-otp-row').hidden = false; $('ptu-otp').focus(); }
				msg(j.message || ('HTTP ' + r.status), false);
			}
		});
	});
})();
