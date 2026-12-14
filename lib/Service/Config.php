<?php

declare(strict_types=1);

namespace OCA\PeerTubeUploader\Service;

use OCA\PeerTubeUploader\AppInfo\Application;
use OCP\IAppConfig;

/** Ρυθμίσεις διαχειριστή. Τα διαπιστευτήρια των λογαριασμών ζουν στον πίνακα ptu_accounts, όχι εδώ. */
class Config {
	public function __construct(private IAppConfig $appConfig) {
	}

	private function get(string $key, string $default = ''): string {
		return $this->appConfig->getValueString(Application::APP_ID, $key, $default);
	}

	/** Αυτόματο upload όλων των νέων video (προαιρετικό, εκτός από το χειροκίνητο μενού). */
	public function isAutoEnabled(): bool {
		return $this->get('auto_enabled', '0') === '1' && $this->getAutoAccountId() > 0;
	}

	public function getAutoAccountId(): int {
		return (int)$this->get('auto_account_id', '0');
	}

	public function getAutoPrivacy(): int {
		$p = (int)$this->get('auto_privacy', '3');
		return in_array($p, [1, 2, 3, 4], true) ? $p : 3;
	}

	/** Φάκελος-φίλτρο για το αυτόματο upload, σχετικά με τον home του χρήστη. Κενό = όλα. */
	public function getAutoFolder(): string {
		return trim($this->get('auto_folder'), " \t\n\r/");
	}

	public function getChunkBytes(): int {
		$mb = (int)$this->get('chunk_mb', '8');
		return max(1, min(256, $mb)) * 1024 * 1024;
	}

	public function verifyTls(): bool {
		return $this->get('verify_tls', '1') === '1';
	}

	/** Λίστα επιτρεπτών hostnames PeerTube (κενή = οποιοδήποτε instance). */
	public function getAllowedHosts(): array {
		$raw = strtolower($this->get('allowed_hosts'));
		return array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', $raw) ?: [])));
	}

	/** Προεπιλεγμένο instance για τη φόρμα σύνδεσης SSO. */
	public function getDefaultUrl(): string {
		return trim($this->get('default_url'));
	}

	public function usersCanConnect(): bool {
		return $this->get('users_can_connect', '1') === '1';
	}

	/** @param array<string,mixed> $v */
	public function save(array $v): void {
		$app = Application::APP_ID;
		$set = fn (string $k, string $val) => $this->appConfig->setValueString($app, $k, $val);
		if (array_key_exists('auto_enabled', $v)) {
			$set('auto_enabled', !empty($v['auto_enabled']) ? '1' : '0');
		}
		if (isset($v['auto_account_id'])) {
			$set('auto_account_id', (string)(int)$v['auto_account_id']);
		}
		if (isset($v['auto_privacy'])) {
			$set('auto_privacy', (string)(int)$v['auto_privacy']);
		}
		if (isset($v['auto_folder'])) {
			$set('auto_folder', trim((string)$v['auto_folder']));
		}
		if (isset($v['chunk_mb'])) {
			$set('chunk_mb', (string)(int)$v['chunk_mb']);
		}
		if (array_key_exists('verify_tls', $v)) {
			$set('verify_tls', !empty($v['verify_tls']) ? '1' : '0');
		}
		if (isset($v['allowed_hosts'])) {
			$set('allowed_hosts', trim((string)$v['allowed_hosts']));
		}
		if (array_key_exists('users_can_connect', $v)) {
			$set('users_can_connect', !empty($v['users_can_connect']) ? '1' : '0');
		}
	}
}
