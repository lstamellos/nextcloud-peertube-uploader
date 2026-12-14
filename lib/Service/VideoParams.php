<?php

declare(strict_types=1);

namespace OCA\PeerTubeUploader\Service;

/** Έλεγχος και κανονικοποίηση των μεταδεδομένων video που ορίζει ο χρήστης ανά upload. */
class VideoParams {
	/**
	 * @param array<string,mixed> $in
	 * @return array<string,mixed>
	 * @throws \InvalidArgumentException
	 */
	public static function normalize(array $in): array {
		$name = trim((string)($in['name'] ?? ''));
		if ($name === '' || mb_strlen($name) < 3) {
			throw new \InvalidArgumentException('Ο τίτλος πρέπει να έχει τουλάχιστον 3 χαρακτήρες.');
		}
		$out = [
			'name' => mb_substr($name, 0, 120),
			'channelId' => (int)($in['channelId'] ?? 0),
			'privacy' => (int)($in['privacy'] ?? 3),
			'nsfw' => !empty($in['nsfw']),
			'downloadEnabled' => !array_key_exists('downloadEnabled', $in) || !empty($in['downloadEnabled']),
			'waitTranscoding' => !array_key_exists('waitTranscoding', $in) || !empty($in['waitTranscoding']),
			'commentsPolicy' => (int)($in['commentsPolicy'] ?? 0),
		];
		if ($out['channelId'] <= 0) {
			throw new \InvalidArgumentException('Επίλεξε κανάλι.');
		}
		if (!in_array($out['privacy'], [1, 2, 3, 4], true)) {
			throw new \InvalidArgumentException('Μη έγκυρο privacy.');
		}
		if (!in_array($out['commentsPolicy'], [0, 1, 2], true)) {
			throw new \InvalidArgumentException('Μη έγκυρη πολιτική σχολίων.');
		}
		$desc = trim((string)($in['description'] ?? ''));
		if ($desc !== '') {
			$out['description'] = mb_substr($desc, 0, 10000);
		}
		$support = trim((string)($in['support'] ?? ''));
		if ($support !== '') {
			$out['support'] = mb_substr($support, 0, 1000);
		}
		foreach (['category', 'licence'] as $k) {
			if (isset($in[$k]) && $in[$k] !== '' && $in[$k] !== null) {
				$out[$k] = (int)$in[$k];
			}
		}
		$lang = trim((string)($in['language'] ?? ''));
		if ($lang !== '') {
			if (!preg_match('/^[a-z]{2,3}(-[A-Za-z0-9]{2,8})?$/', $lang)) {
				throw new \InvalidArgumentException('Μη έγκυρος κωδικός γλώσσας.');
			}
			$out['language'] = $lang;
		}
		$tags = $in['tags'] ?? [];
		if (is_string($tags)) {
			$tags = explode(',', $tags);
		}
		$tags = array_values(array_unique(array_filter(array_map(fn ($t) => trim((string)$t), (array)$tags), fn ($t) => $t !== '')));
		foreach ($tags as $t) {
			if (mb_strlen($t) < 2 || mb_strlen($t) > 30) {
				throw new \InvalidArgumentException("Το tag '$t' πρέπει να έχει 2 έως 30 χαρακτήρες.");
			}
		}
		if (count($tags) > 5) {
			throw new \InvalidArgumentException('Το PeerTube επιτρέπει έως 5 tags.');
		}
		if ($tags !== []) {
			$out['tags'] = $tags;
		}
		$orig = trim((string)($in['originallyPublishedAt'] ?? ''));
		if ($orig !== '') {
			$out['originallyPublishedAt'] = self::iso($orig, 'Ημερομηνία αρχικής δημοσίευσης');
		}
		$publishAt = trim((string)($in['publishAt'] ?? ''));
		if ($publishAt !== '') {
			// Προγραμματισμένη δημοσίευση: το video ανεβαίνει ως ιδιωτικό και αλλάζει σε $privacy στην ώρα.
			$out['scheduleUpdate'] = ['updateAt' => self::iso($publishAt, 'Ημερομηνία προγραμματισμού'), 'privacy' => $out['privacy'] === 3 ? 1 : $out['privacy']];
			$out['privacy'] = 3;
		}
		return $out;
	}

	private static function iso(string $s, string $label): string {
		try {
			return (new \DateTimeImmutable($s))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.000\Z');
		} catch (\Exception) {
			throw new \InvalidArgumentException("$label: μη έγκυρη ημερομηνία.");
		}
	}

	/** Σώμα JSON για το upload-resumable. @param array<string,mixed> $p */
	public static function toApiBody(array $p, string $filename): array {
		$body = $p;
		$body['filename'] = $filename;
		// εσωτερικά 0/1/2 (ενεργά/κλειστά/με έγκριση), στο PeerTube 1/2/3
		$body['commentsPolicy'] = ($p['commentsPolicy'] ?? 0) + 1;
		$body['commentsEnabled'] = ($p['commentsPolicy'] ?? 0) !== 1; // συμβατότητα με παλιότερα PeerTube
		return $body;
	}
}
