// Context-menu action «Upload to PeerTube» για την εφαρμογή Files (NC 32+, @nextcloud/files 4.x).
import { registerFileAction, Permission } from '@nextcloud/files'

const APP = 'peertubeuploader'
const api = (p) => window.OC.generateUrl('/apps/' + APP + p)
const headers = () => ({ 'Content-Type': 'application/json', requesttoken: window.OC.requestToken })

const ICON = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path fill="currentColor" d="M11 16V7.8l-2.6 2.6L7 9l5-5 5 5-1.4 1.4L13 7.8V16h-2M5 18h14v2H5z"/></svg>'

async function getJson(path) {
	const r = await fetch(api(path), { headers: headers() })
	const j = await r.json().catch(() => ({}))
	if (!r.ok) { throw new Error(j.message || ('HTTP ' + r.status)) }
	return j
}

function el(tag, props = {}, ...children) {
	const e = document.createElement(tag)
	for (const [k, v] of Object.entries(props)) {
		if (k === 'class') { e.className = v } else if (k.startsWith('on')) { e.addEventListener(k.slice(2), v) } else { e[k] = v }
	}
	e.append(...children)
	return e
}

function field(label, input, hint) {
	return el('label', { class: 'ptu-field' }, el('span', { class: 'ptu-label', textContent: label }), input, hint ? el('small', { textContent: hint }) : '')
}

function select(options, { empty } = {}) {
	const s = el('select')
	if (empty !== undefined) { s.append(el('option', { value: '', textContent: empty })) }
	for (const o of options) { s.append(el('option', { value: o.id, textContent: o.label })) }
	return s
}

function fillSelect(s, options, { empty, selected } = {}) {
	s.replaceChildren()
	if (empty !== undefined) { s.append(el('option', { value: '', textContent: empty })) }
	for (const o of options) { s.append(el('option', { value: o.id, textContent: o.label })) }
	if (selected !== undefined) { s.value = selected }
}

async function openDialog(node) {
	const previouslyFocused = document.activeElement
	const title = el('h2', { id: 'ptu-title', textContent: 'Upload to PeerTube' })
	const status = el('p', { class: 'ptu-status', role: 'status' })
	const body = el('div', { class: 'ptu-body' })
	const dialog = el('div', { class: 'ptu-dialog', role: 'dialog', 'aria-modal': 'true' }, title, body, status)
	dialog.setAttribute('aria-labelledby', 'ptu-title')
	const overlay = el('div', { class: 'ptu-overlay' }, dialog)
	const close = () => {
		document.removeEventListener('keydown', onKey, true)
		overlay.remove()
		previouslyFocused?.focus?.()
	}
	const onKey = (e) => { if (e.key === 'Escape') { e.stopPropagation(); close() } }
	document.addEventListener('keydown', onKey, true)
	document.body.append(overlay)

	const setStatus = (text, ok) => { status.textContent = text; status.className = 'ptu-status ' + (ok ? 'ok' : 'err') }
	const closeBtn = el('button', { type: 'button', textContent: 'Κλείσιμο', onclick: close })

	body.append(el('p', { textContent: 'Φόρτωση λογαριασμών…' }))
	let accounts
	try {
		accounts = await getJson('/accounts')
	} catch (e) {
		body.replaceChildren(el('p', { textContent: e.message }), closeBtn)
		return
	}
	if (!accounts.length) {
		body.replaceChildren(
			el('p', { textContent: 'Δεν έχεις συνδέσει λογαριασμό PeerTube.' }),
			el('a', { class: 'button primary', href: window.OC.generateUrl('/settings/user/' + APP), textContent: 'Σύνδεση λογαριασμού' }),
			' ', closeBtn,
		)
		return
	}

	// --- φόρμα ---
	const f = {}
	f.account = select(accounts.map((a) => ({ id: a.id, label: a.label + ' (' + a.url.replace(/^https?:\/\//, '') + ')' })))
	f.name = el('input', { type: 'text', maxLength: 120, required: true, value: node.basename.replace(/\.[^.]+$/, '') })
	f.description = el('textarea', { rows: 4, maxLength: 10000 })
	f.channel = el('select', { required: true })
	f.privacy = el('select')
	f.category = el('select')
	f.language = el('select')
	f.licence = el('select')
	f.tags = el('input', { type: 'text', placeholder: 'tag1, tag2 (έως 5)' })
	f.support = el('textarea', { rows: 2, maxLength: 1000 })
	f.comments = select([{ id: '0', label: 'Ενεργά' }, { id: '1', label: 'Απενεργοποιημένα' }, { id: '2', label: 'Με έγκριση' }])
	f.download = el('input', { type: 'checkbox', checked: true })
	f.wait = el('input', { type: 'checkbox', checked: true })
	f.nsfw = el('input', { type: 'checkbox' })
	f.orig = el('input', { type: 'datetime-local' })
	f.publishAt = el('input', { type: 'datetime-local' })

	const checkbox = (input, text) => el('label', { class: 'ptu-check' }, input, ' ' + text)
	const advanced = el('details', {},
		el('summary', { textContent: 'Περισσότερες επιλογές' }),
		field('Άδεια χρήσης', f.licence),
		field('Υποστήριξη (support)', f.support),
		field('Σχόλια', f.comments),
		field('Αρχική ημερομηνία δημοσίευσης', f.orig),
		field('Προγραμματισμένη δημοσίευση', f.publishAt, 'Το video ανεβαίνει ως ιδιωτικό και αλλάζει στο επιλεγμένο privacy την ώρα αυτή.'),
		checkbox(f.download, 'Να επιτρέπεται η λήψη'),
		checkbox(f.wait, 'Δημοσίευση μετά το transcoding'),
		checkbox(f.nsfw, 'Περιεχόμενο ακατάλληλο για ανηλίκους (NSFW)'),
	)
	const submit = el('button', { type: 'submit', class: 'primary', textContent: 'Upload', disabled: true })
	const cancel = el('button', { type: 'button', textContent: 'Άκυρο', onclick: close })
	const form = el('form', { class: 'ptu-form' },
		field('Λογαριασμός', f.account),
		field('Τίτλος *', f.name),
		field('Περιγραφή', f.description),
		field('Κανάλι *', f.channel),
		field('Privacy', f.privacy),
		field('Κατηγορία', f.category),
		field('Γλώσσα', f.language),
		field('Tags', f.tags),
		advanced,
		el('div', { class: 'ptu-actions' }, cancel, submit),
	)
	body.replaceChildren(form)
	f.name.focus()

	let optionsToken = 0
	async function loadOptions() {
		const token = ++optionsToken
		submit.disabled = true
		setStatus('Φόρτωση επιλογών από το PeerTube…', true)
		try {
			const o = await getJson('/accounts/' + f.account.value + '/options')
			if (token !== optionsToken) { return }
			fillSelect(f.channel, o.channels.map((c) => ({ id: c.id, label: c.displayName + ' (@' + c.name + ')' })))
			fillSelect(f.privacy, o.privacies, { selected: '3' })
			fillSelect(f.category, o.categories, { empty: '—' })
			fillSelect(f.language, o.languages, { empty: '—' })
			fillSelect(f.licence, o.licences, { empty: '—' })
			submit.disabled = !o.channels.length
			setStatus(o.channels.length ? '' : 'Ο λογαριασμός δεν έχει κανάλι.', !o.channels.length ? false : true)
		} catch (e) {
			if (token === optionsToken) { setStatus(e.message, false) }
		}
	}
	f.account.addEventListener('change', loadOptions)
	loadOptions()

	form.addEventListener('submit', async (ev) => {
		ev.preventDefault()
		submit.disabled = true
		setStatus('Αποστολή…', true)
		const params = {
			name: f.name.value, description: f.description.value, channelId: Number(f.channel.value),
			privacy: Number(f.privacy.value), category: f.category.value, language: f.language.value,
			licence: f.licence.value, tags: f.tags.value, support: f.support.value,
			commentsPolicy: Number(f.comments.value), downloadEnabled: f.download.checked,
			waitTranscoding: f.wait.checked, nsfw: f.nsfw.checked,
			originallyPublishedAt: f.orig.value ? new Date(f.orig.value).toISOString() : '',
			publishAt: f.publishAt.value ? new Date(f.publishAt.value).toISOString() : '',
		}
		try {
			const r = await fetch(api('/uploads'), {
				method: 'POST', headers: headers(),
				body: JSON.stringify({ fileId: Number(node.fileid), accountId: Number(f.account.value), params }),
			})
			const j = await r.json().catch(() => ({}))
			if (!r.ok) { throw new Error(j.message || ('HTTP ' + r.status)) }
			body.replaceChildren(el('p', { textContent: 'Το upload μπήκε στην ουρά και θα ολοκληρωθεί στο παρασκήνιο. Η πρόοδος φαίνεται στις Προσωπικές ρυθμίσεις, PeerTube.' }), closeBtn)
			setStatus('Στάλθηκε.', true)
			closeBtn.focus()
		} catch (e) {
			submit.disabled = false
			setStatus(e.message, false)
		}
	})
}

registerFileAction({
	id: APP + '-upload',
	displayName: () => 'Upload to PeerTube',
	iconSvgInline: () => ICON,
	enabled: ({ nodes, view }) => {
		if (nodes.length !== 1 || view?.id === 'trashbin') { return false }
		const n = nodes[0]
		return typeof n.mime === 'string' && n.mime.startsWith('video/') && (n.permissions & Permission.READ) !== 0
	},
	exec: async ({ nodes }) => {
		await openDialog(nodes[0])
		return null
	},
	order: 60,
})
