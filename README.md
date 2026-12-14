# PeerTube Uploader (Nextcloud app)

Ανεβάζει αρχεία video του Nextcloud σε PeerTube. Συμβατότητα: Nextcloud 32–35.

## Χρήση
1. Προσωπικές ρυθμίσεις > PeerTube: σύνδεση λογαριασμού σε οποιοδήποτε instance.
2. Files: δεξί κλικ (ή μενού «…») σε αρχείο video > **Upload to PeerTube**. Ανοίγει πλαίσιο με λογαριασμό, τίτλο, περιγραφή, κανάλι, privacy, κατηγορία, γλώσσα, tags, άδεια, support, σχόλια, λήψη, NSFW, αρχική ημερομηνία και προγραμματισμένη δημοσίευση.
3. Το upload γίνεται σε background job (cron) με resumable chunked upload και συνεχίζεται αν διακοπεί. Έως 5 προσπάθειες. Η κατάσταση φαίνεται στις προσωπικές ρυθμίσεις.

## Τρόποι σύνδεσης λογαριασμού
- **Username και κωδικός**: OAuth password grant. Αν ο λογαριασμός έχει 2FA, η φόρμα ζητά τον κωδικό μίας χρήσης (header `x-peertube-otp`). Με 2FA ο κωδικός δεν αποθηκεύεται, μόνο τα tokens.
- **SSO**: χρησιμοποιεί το `externalRedirectUri` του plugin `auth-openid-connect` του instance. Ο διαχειριστής του PeerTube προσθέτει στα «Allowed external redirect URIs» τη διεύθυνση `https://<nextcloud>/apps/peertubeuploader/sso-callback`. Προεπιλεγμένο instance: `occ config:app:set peertubeuploader default_url --value=https://video.example.com`.
- **Refresh token (χειροκίνητα)**: για λογαριασμούς με SSO/LDAP/OIDC/εξωτερικό auth plugin, όπου δεν υπάρχει password grant. Αντιγράφεται από το Local Storage του instance μετά από κανονικό login στον browser.
- Όλα τα μυστικά αποθηκεύονται κρυπτογραφημένα (`ICrypto`), ανανεώνονται αυτόματα, και ο λογαριασμός σημαίνεται «χρειάζεται νέα σύνδεση» αν η ανανέωση αποτύχει.

## Ρυθμίσεις διαχειριστή
Επιτρεπτά instances (κενό = οποιοδήποτε), αν οι χρήστες μπορούν να συνδέουν λογαριασμούς, μέγεθος chunk, έλεγχος TLS, και προαιρετικό αυτόματο upload όλων των νέων video (λογαριασμός, privacy, φάκελος-φίλτρο).

Οι κλήσεις προς το instance περνούν από τον HTTP client του Nextcloud, που μπλοκάρει τοπικές διευθύνσεις (SSRF). Για PeerTube σε LAN χρειάζεται `'allow_local_remote_servers' => true` στο config.php.

## Ανάπτυξη
    composer install && vendor/bin/phpunit -c phpunit.xml        # PHP τεστ
    npm install && npm run build                                 # js/files-action.js (esbuild + @nextcloud/files 4)

Το `js/files-action.js` είναι commit-αρισμένο ως έτοιμο bundle. Εγκατάσταση: αντιγραφή (χωρίς `vendor/`, `node_modules/`, `tests/`, `src/`) ως `apps/peertubeuploader` και `occ app:enable peertubeuploader`. Απαιτείται background jobs mode Cron.

## Γνωστά όρια
- Τα αυτόματα τεστ είναι unit με mocks. Σε πραγματικό περιβάλλον έχει δοκιμαστεί σύνδεση με SSO και χειροκίνητο upload (Nextcloud 35, PeerTube 9).
- Το context menu βασίζεται στο `registerFileAction` του `@nextcloud/files` 4.x (NC 33+). Δεν έχει επιβεβαιωθεί σε NC 32.

## Άδεια
AGPL-3.0-or-later (βλ. LICENSE).
