<?php

declare(strict_types=1);

namespace OCA\PeerTubeUploader\Service;

use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;

/**
 * Client για το PeerTube REST API. Δεν κρατά κατάσταση: κάθε μέθοδος παίρνει base URL και token.
 * Σημείωση: δεν ορίζεται allow_local_address, άρα το Nextcloud μπλοκάρει τοπικές διευθύνσεις (SSRF),
 * εκτός αν ο διαχειριστής έχει ενεργό το allow_local_remote_servers.
 */
class PeerTubeClient {
	public const OTP_HEADER = 'x-peertube-otp';

	public function __construct(
		private IClientService $clientService,
		private Config $config,
	) {
	}

	private function opts(array $extra = [], ?string $token = null): array {
		$headers = ($extra['headers'] ?? []) + ($token !== null ? ['Authorization' => 'Bearer ' . $token] : []);
		unset($extra['headers']);
		return $extra + [
			'headers' => $headers,
			'timeout' => 120,
			'http_errors' => false,
			'allow_redirects' => false,
			'verify' => $this->config->verifyTls(),
		];
	}

	private function json(IResponse $r, string $what): array {
		$code = $r->getStatusCode();
		$body = (string)$r->getBody();
		if ($code < 200 || $code >= 300) {
			throw new PeerTubeException("$what: HTTP $code " . mb_substr($body, 0, 300));
		}
		$data = json_decode($body, true);
		if (!is_array($data)) {
			throw new PeerTubeException("$what: μη έγκυρη απάντηση JSON");
		}
		return $data;
	}

	/** @return array{0:string,1:string} [client_id, client_secret] */
	public function oauthClient(string $base): array {
		$d = $this->json($this->clientService->newClient()->get($base . '/api/v1/oauth-clients/local', $this->opts()), 'oauth-clients/local');
		return [(string)($d['client_id'] ?? ''), (string)($d['client_secret'] ?? '')];
	}

	/** @return array{access_token:string,refresh_token:string,expires_at:int} */
	private function tokenRequest(string $base, array $form, array $headers = []): array {
		[$cid, $secret] = $this->oauthClient($base);
		$resp = $this->clientService->newClient()->post($base . '/api/v1/users/token', $this->opts([
			'headers' => $headers,
			'form_params' => $form + ['client_id' => $cid, 'client_secret' => $secret, 'response_type' => 'code'],
		]));
		$code = $resp->getStatusCode();
		$body = (string)$resp->getBody();
		if ($code < 200 || $code >= 300) {
			if (!isset($headers[self::OTP_HEADER]) && preg_match('/two[_ -]?factor/i', $body)) {
				throw new NeedsOtpException('Ο λογαριασμός έχει 2FA: δώσε τον κωδικό μίας χρήσης.');
			}
			throw new PeerTubeException("users/token: HTTP $code " . mb_substr($body, 0, 300));
		}
		$t = json_decode($body, true);
		if (!is_array($t) || empty($t['access_token'])) {
			throw new PeerTubeException('Το PeerTube δεν επέστρεψε access token.');
		}
		return [
			'access_token' => (string)$t['access_token'],
			'refresh_token' => (string)($t['refresh_token'] ?? ''),
			'expires_at' => time() + (int)($t['expires_in'] ?? 3600),
		];
	}

	public function passwordGrant(string $base, string $username, string $password, ?string $otp = null): array {
		return $this->tokenRequest(
			$base,
			['grant_type' => 'password', 'username' => $username, 'password' => $password],
			$otp !== null && $otp !== '' ? [self::OTP_HEADER => $otp] : [],
		);
	}

	/** Διεύθυνση έναρξης σύνδεσης SSO (plugin auth-openid-connect) που επιστρέφει στο $redirectUri. */
	public function ssoAuthUrl(string $base, string $redirectUri): string {
		$config = $this->json($this->clientService->newClient()->get($base . '/api/v1/config', $this->opts()), 'config');
		foreach ($config['plugin']['registeredExternalAuths'] ?? [] as $auth) {
			if (($auth['npmName'] ?? '') !== 'peertube-plugin-auth-openid-connect') {
				continue;
			}
			return $base . '/plugins/' . rawurlencode((string)$auth['name']) . '/' . rawurlencode((string)$auth['version'])
				. '/auth/' . rawurlencode((string)$auth['authName']) . '?externalRedirectUri=' . rawurlencode($redirectUri);
		}
		throw new PeerTubeException('Το instance δεν έχει ενεργή σύνδεση SSO (OpenID Connect).');
	}

	/** Ανταλλάσσει το externalAuthToken (μίας χρήσης, λήγει σε 5 λεπτά) με δικά μας tokens. */
	public function externalGrant(string $base, string $username, string $externalAuthToken): array {
		return $this->tokenRequest($base, ['grant_type' => 'password', 'username' => $username, 'externalAuthToken' => $externalAuthToken]);
	}

	public function refreshGrant(string $base, string $refreshToken): array {
		return $this->tokenRequest($base, ['grant_type' => 'refresh_token', 'refresh_token' => $refreshToken]);
	}

	public function me(string $base, string $token): array {
		return $this->json($this->clientService->newClient()->get($base . '/api/v1/users/me', $this->opts([], $token)), 'users/me');
	}

	/**
	 * Επιλογές για τη φόρμα: κανάλια, κατηγορίες, γλώσσες, άδειες, privacy.
	 * @return array<string,mixed>
	 */
	public function options(string $base, string $token): array {
		$http = $this->clientService->newClient();
		$me = $this->me($base, $token);
		$channels = array_map(fn ($c) => ['id' => (int)$c['id'], 'name' => (string)$c['name'], 'displayName' => (string)($c['displayName'] ?? $c['name'])], $this->channels($base, $token, $me));
		$list = function (string $path) use ($http, $base, $token): array {
			$d = $this->json($http->get($base . $path, $this->opts([], $token)), $path);
			$out = [];
			foreach ($d as $k => $v) {
				$out[] = ['id' => (string)$k, 'label' => (string)$v];
			}
			return $out;
		};
		return [
			'username' => (string)($me['username'] ?? ''),
			'channels' => $channels,
			'categories' => $list('/api/v1/videos/categories'),
			'languages' => $list('/api/v1/videos/languages'),
			'licences' => $list('/api/v1/videos/licences'),
			'privacies' => $list('/api/v1/videos/privacies'),
		];
	}

	/** Τα δικά του κανάλια και όσα διαχειρίζεται ως συνεργάτης. */
	private function channels(string $base, string $token, array $me): array {
		$own = $me['videoChannels'] ?? [];
		$account = (string)($me['account']['name'] ?? '');
		if ($account === '') {
			return $own;
		}
		try {
			$d = $this->json($this->clientService->newClient()->get(
				$base . '/api/v1/accounts/' . rawurlencode($account) . '/video-channels?includeCollaborations=true&count=100',
				$this->opts([], $token),
			), 'video-channels');
		} catch (PeerTubeException) {
			return $own; // παλαιότερο instance χωρίς συνεργάτες καναλιών
		}
		return $d['data'] ?? $own;
	}

	/** Ξεκινά resumable upload και επιστρέφει το URL συνέχισης. */
	public function startUpload(string $base, string $token, array $params, string $filename, int $size, string $mime): string {
		$resp = $this->clientService->newClient()->post($base . '/api/v1/videos/upload-resumable', $this->opts([
			'headers' => [
				'X-Upload-Content-Length' => (string)$size,
				'X-Upload-Content-Type' => $mime,
				'Content-Type' => 'application/json',
			],
			'body' => json_encode(VideoParams::toApiBody($params, $filename), JSON_UNESCAPED_UNICODE),
		], $token));
		$code = $resp->getStatusCode();
		$loc = $resp->getHeader('Location');
		if (($code !== 201 && $code !== 200) || $loc === '') {
			throw new PeerTubeException("upload-resumable: HTTP $code " . mb_substr((string)$resp->getBody(), 0, 300));
		}
		return str_starts_with($loc, 'http') ? $loc : $base . $loc;
	}

	/** Πόσα bytes έχει ήδη λάβει ο server. Null = ο server δεν γνωρίζει το upload. */
	public function queryOffset(string $uploadUrl, string $token, int $size): ?int {
		$resp = $this->clientService->newClient()->put($uploadUrl, $this->opts([
			'headers' => ['Content-Range' => "bytes */$size", 'Content-Length' => '0'],
			'body' => '',
		], $token));
		return $resp->getStatusCode() === 308 ? self::offsetFromRange($resp->getHeader('Range')) : null;
	}

	public static function offsetFromRange(string $range): int {
		return preg_match('/(\d+)\s*$/', $range, $m) ? ((int)$m[1]) + 1 : 0;
	}

	/**
	 * Στέλνει το stream σε chunks ξεκινώντας από $offset. Επιστρέφει το uuid του video.
	 * @param resource $stream
	 */
	public function uploadStream(string $uploadUrl, string $token, $stream, int $size, int $offset, int $chunkBytes): string {
		$http = $this->clientService->newClient();
		if ($offset > 0 && fseek($stream, $offset) !== 0) {
			$skipped = 0;
			while ($skipped < $offset && !feof($stream)) {
				$skipped += strlen((string)fread($stream, min(1048576, $offset - $skipped)));
			}
		}
		while ($offset < $size) {
			$chunk = '';
			$want = min($chunkBytes, $size - $offset);
			while (strlen($chunk) < $want && !feof($stream)) {
				$piece = fread($stream, $want - strlen($chunk));
				if ($piece === false || $piece === '') {
					break;
				}
				$chunk .= $piece;
			}
			if ($chunk === '') {
				throw new PeerTubeException('Το αρχείο διαβάστηκε νωρίτερα από το αναμενόμενο μέγεθος.');
			}
			$end = $offset + strlen($chunk) - 1;
			$resp = $http->put($uploadUrl, $this->opts([
				'headers' => [
					'Content-Type' => 'application/octet-stream',
					'Content-Range' => "bytes $offset-$end/$size",
					'Content-Length' => (string)strlen($chunk),
				],
				'body' => $chunk,
				'timeout' => 600,
			], $token));
			$code = $resp->getStatusCode();
			if ($code === 308) {
				$previous = $offset;
				$offset = self::offsetFromRange($resp->getHeader('Range'));
				if ($offset <= $previous) {
					throw new PeerTubeException('Ο server δεν αποδέχτηκε το chunk.');
				}
				fseek($stream, $offset);
				continue;
			}
			if ($code === 200 || $code === 201) {
				$data = json_decode((string)$resp->getBody(), true);
				$uuid = $data['video']['uuid'] ?? $data['video']['shortUUID'] ?? null;
				if ($uuid === null) {
					throw new PeerTubeException('Ολοκληρώθηκε το upload αλλά λείπει το uuid του video.');
				}
				return (string)$uuid;
			}
			throw new PeerTubeException("Αποτυχία chunk $offset-$end: HTTP $code " . mb_substr((string)$resp->getBody(), 0, 300));
		}
		throw new PeerTubeException('Στάλθηκαν όλα τα bytes αλλά ο server δεν επιβεβαίωσε το video.');
	}
}
