<?php

declare(strict_types=1);

namespace OCA\PeerTubeUploader\Service;

use OCA\PeerTubeUploader\Db\Account;
use OCA\PeerTubeUploader\Db\AccountMapper;
use OCP\Security\ICrypto;

/**
 * Διαχείριση συνδεδεμένων λογαριασμών PeerTube. Υποστηρίζονται:
 *  - sso: σύνδεση μέσω του plugin OpenID Connect του instance (externalRedirectUri),
 *  - password: username/password (+ κωδικός 2FA αν ο λογαριασμός τον έχει),
 *  - token: refresh token που αντιγράφεται από ήδη συνδεδεμένη συνεδρία του PeerTube
 *    (για SSO/LDAP/OIDC ή οποιονδήποτε external-auth plugin, όπου δεν υπάρχει password grant).
 * Τα tokens αποθηκεύονται κρυπτογραφημένα με ICrypto.
 */
class AccountService {
	public function __construct(
		private AccountMapper $mapper,
		private PeerTubeClient $client,
		private Config $config,
		private ICrypto $crypto,
	) {
	}

	public static function normalizeUrl(string $url): string {
		$url = rtrim(trim($url), '/');
		if (!preg_match('#^https?://[^/\s]+$#i', $url) && !preg_match('#^https?://[^/\s]+(/[^\s]*)?$#i', $url)) {
			throw new \InvalidArgumentException('Μη έγκυρο URL (π.χ. https://video.example.com).');
		}
		return $url;
	}

	public function assertHostAllowed(string $url): void {
		$allowed = $this->config->getAllowedHosts();
		$host = strtolower((string)parse_url($url, PHP_URL_HOST));
		if ($allowed !== [] && !in_array($host, $allowed, true)) {
			throw new \InvalidArgumentException("Το instance $host δεν επιτρέπεται από τον διαχειριστή.");
		}
	}

	/**
	 * @param array<string,mixed> $in url, label, method, username, password, otp, refresh_token
	 * @throws NeedsOtpException
	 */
	public function connect(string $userId, array $in): Account {
		$url = self::normalizeUrl((string)($in['url'] ?? ''));
		$this->assertHostAllowed($url);
		$method = (string)($in['method'] ?? Account::METHOD_PASSWORD);
		$secret = [];
		$username = null;
		if ($method === Account::METHOD_PASSWORD) {
			$username = trim((string)($in['username'] ?? ''));
			$password = (string)($in['password'] ?? '');
			if ($username === '' || $password === '') {
				throw new \InvalidArgumentException('Συμπλήρωσε username και κωδικό.');
			}
			$otp = trim((string)($in['otp'] ?? ''));
			$secret = $this->client->passwordGrant($url, $username, $password, $otp ?: null);
			if ($otp === '') {
				// χωρίς 2FA μπορούμε να ξανακάνουμε login αυτόματα όταν λήξει το refresh token
				$secret['password'] = $password;
			}
		} elseif ($method === Account::METHOD_TOKEN) {
			$refresh = trim((string)($in['refresh_token'] ?? ''));
			if ($refresh === '') {
				throw new \InvalidArgumentException('Δώσε το refresh token.');
			}
			$secret = $this->client->refreshGrant($url, $refresh);
		} else {
			throw new \InvalidArgumentException('Άγνωστη μέθοδος σύνδεσης.');
		}
		$me = $this->client->me($url, $secret['access_token']);
		$username ??= (string)($me['username'] ?? '');
		$a = new Account();
		$a->setUserId($userId);
		$a->setUrl($url);
		$a->setAuthMethod($method);
		$a->setUsername($username);
		$label = trim((string)($in['label'] ?? ''));
		$a->setLabel($label !== '' ? mb_substr($label, 0, 128) : $username . '@' . parse_url($url, PHP_URL_HOST));
		$a->setSecret($this->crypto->encrypt(json_encode($secret)));
		$a->setStatus(Account::OK);
		$a->setCreatedAt(time());
		return $this->mapper->insert($a);
	}

	/** Ολοκληρώνει σύνδεση SSO. Αν ο λογαριασμός υπάρχει ήδη για τον χρήστη, ανανεώνεται. */
	public function connectSso(string $userId, string $url, string $username, string $externalAuthToken): Account {
		$url = self::normalizeUrl($url);
		$this->assertHostAllowed($url);
		$secret = $this->client->externalGrant($url, $username, $externalAuthToken);
		$username = (string)($this->client->me($url, $secret['access_token'])['username'] ?? $username);
		$a = null;
		foreach ($this->mapper->findByUser($userId) as $existing) {
			if ($existing->getUrl() === $url && $existing->getUsername() === $username) {
				$a = $existing;
			}
		}
		$new = $a === null;
		if ($new) {
			$a = new Account();
			$a->setUserId($userId);
			$a->setUrl($url);
			$a->setUsername($username);
			$a->setLabel($username . '@' . parse_url($url, PHP_URL_HOST));
			$a->setCreatedAt(time());
		}
		$a->setAuthMethod(Account::METHOD_SSO);
		$a->setSecret($this->crypto->encrypt(json_encode($secret)));
		$a->setStatus(Account::OK);
		return $new ? $this->mapper->insert($a) : $this->mapper->update($a);
	}

	public function get(int $id): Account {
		return $this->mapper->find($id);
	}

	/** @return Account[] */
	public function listFor(string $userId): array {
		return $this->mapper->findByUser($userId);
	}

	public function delete(Account $a): void {
		$this->mapper->delete($a);
	}

	/** Επιστρέφει έγκυρο access token, ανανεώνοντάς το (και αποθηκεύοντάς το) όταν χρειάζεται. */
	public function accessToken(Account $a): string {
		$secret = json_decode($this->crypto->decrypt($a->getSecret()), true) ?: [];
		if (!empty($secret['access_token']) && ($secret['expires_at'] ?? 0) > time() + 60) {
			return $secret['access_token'];
		}
		try {
			if (!empty($secret['refresh_token'])) {
				try {
					$new = $this->client->refreshGrant($a->getUrl(), $secret['refresh_token']);
				} catch (PeerTubeException $e) {
					if (empty($secret['password'])) {
						throw $e;
					}
					$new = $this->client->passwordGrant($a->getUrl(), (string)$a->getUsername(), $secret['password']);
				}
			} elseif (!empty($secret['password'])) {
				$new = $this->client->passwordGrant($a->getUrl(), (string)$a->getUsername(), $secret['password']);
			} else {
				throw new PeerTubeException('Δεν υπάρχουν διαπιστευτήρια για ανανέωση.');
			}
		} catch (PeerTubeException $e) {
			$a->setStatus(Account::NEEDS_REAUTH);
			$this->mapper->update($a);
			throw new PeerTubeException('Η σύνδεση του λογαριασμού έληξε, χρειάζεται νέα σύνδεση: ' . $e->getMessage(), 0, $e);
		}
		$a->setSecret($this->crypto->encrypt(json_encode($new + (isset($secret['password']) ? ['password' => $secret['password']] : []))));
		$a->setStatus(Account::OK);
		$this->mapper->update($a);
		return $new['access_token'];
	}

	/** Το δημόσιο στοιχείο ενός λογαριασμού, χωρίς μυστικά. */
	public static function toArray(Account $a): array {
		return [
			'id' => $a->getId(), 'label' => $a->getLabel(), 'url' => $a->getUrl(),
			'method' => $a->getAuthMethod(), 'username' => $a->getUsername(), 'status' => $a->getStatus(),
		];
	}
}
