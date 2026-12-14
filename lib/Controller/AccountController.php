<?php

declare(strict_types=1);

namespace OCA\PeerTubeUploader\Controller;

use OCA\PeerTubeUploader\AppInfo\Application;
use OCA\PeerTubeUploader\Db\Account;
use OCA\PeerTubeUploader\Service\AccountService;
use OCA\PeerTubeUploader\Service\Config;
use OCA\PeerTubeUploader\Service\NeedsOtpException;
use OCA\PeerTubeUploader\Service\PeerTubeClient;
use OCA\PeerTubeUploader\Service\PeerTubeException;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\UseSession;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\ISession;
use OCP\IURLGenerator;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

class AccountController extends Controller {
	private const SSO_KEY = 'peertubeuploader.sso';
	private const SSO_TTL = 600;

	public function __construct(
		IRequest $request,
		private AccountService $accounts,
		private PeerTubeClient $client,
		private Config $config,
		private IUserSession $session,
		private IGroupManager $groups,
		private ISession $httpSession,
		private IURLGenerator $urls,
		private LoggerInterface $logger,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	private function uid(): string {
		return $this->session->getUser()?->getUID() ?? '';
	}

	private function own(int $id): Account {
		$a = $this->accounts->get($id);
		if ($a->getUserId() !== $this->uid()) {
			throw new DoesNotExistException('not yours');
		}
		return $a;
	}

	#[NoAdminRequired]
	public function index(): DataResponse {
		return new DataResponse(array_map([AccountService::class, 'toArray'], $this->accounts->listFor($this->uid())));
	}

	private function mayConnect(): bool {
		return $this->config->usersCanConnect() || $this->groups->isAdmin($this->uid());
	}

	/**
	 * Ξεκινά σύνδεση SSO. Προστατεύεται από CSRF, ώστε μόνο ο ίδιος ο χρήστης να ανοίγει «εκκρεμή» σύνδεση.
	 */
	#[NoAdminRequired]
	#[UseSession]
	public function ssoStart(string $url = ''): DataResponse {
		if (!$this->mayConnect()) {
			return new DataResponse(['message' => 'Ο διαχειριστής έχει απενεργοποιήσει τη σύνδεση λογαριασμών.'], Http::STATUS_FORBIDDEN);
		}
		try {
			$base = AccountService::normalizeUrl($url);
			$this->accounts->assertHostAllowed($base);
			$redirect = $this->client->ssoAuthUrl($base, $this->urls->linkToRouteAbsolute(Application::APP_ID . '.account.ssoCallback'));
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (\Exception $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_GATEWAY);
		}
		$this->httpSession->set(self::SSO_KEY, json_encode(['url' => $base, 'uid' => $this->uid(), 'time' => time()]));
		return new DataResponse(['redirect' => $redirect]);
	}

	/**
	 * Επιστροφή από το PeerTube. Δεκτή μόνο αν υπάρχει πρόσφατη εκκρεμής σύνδεση σε αυτή τη συνεδρία (μίας χρήσης).
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[UseSession]
	public function ssoCallback(string $externalAuthToken = '', string $username = ''): RedirectResponse {
		$pending = json_decode((string)$this->httpSession->get(self::SSO_KEY), true);
		$this->httpSession->remove(self::SSO_KEY);
		$result = 'expired';
		if (is_array($pending) && $pending['uid'] === $this->uid() && time() - $pending['time'] <= self::SSO_TTL
			&& $externalAuthToken !== '' && $username !== '' && $this->mayConnect()) {
			try {
				$this->accounts->connectSso($this->uid(), $pending['url'], $username, $externalAuthToken);
				$result = 'ok';
			} catch (\Exception $e) {
				$this->logger->warning('PeerTube SSO connect failed: ' . $e->getMessage(), ['app' => Application::APP_ID]);
				$result = 'failed';
			}
		}
		return new RedirectResponse(
			$this->urls->linkToRouteAbsolute('settings.PersonalSettings.index', ['section' => Application::APP_ID]) . '?ptu=' . $result
		);
	}

	#[NoAdminRequired]
	public function connect(): DataResponse {
		if (!$this->mayConnect()) {
			return new DataResponse(['message' => 'Ο διαχειριστής έχει απενεργοποιήσει τη σύνδεση λογαριασμών.'], Http::STATUS_FORBIDDEN);
		}
		try {
			$a = $this->accounts->connect($this->uid(), $this->request->getParams());
			return new DataResponse(AccountService::toArray($a));
		} catch (NeedsOtpException $e) {
			return new DataResponse(['message' => $e->getMessage(), 'needsOtp' => true], Http::STATUS_UNAUTHORIZED);
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (PeerTubeException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_GATEWAY);
		}
	}

	#[NoAdminRequired]
	public function destroy(int $id): DataResponse {
		try {
			$this->accounts->delete($this->own($id));
			return new DataResponse(['message' => 'Διαγράφηκε']);
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => 'Δεν βρέθηκε'], Http::STATUS_NOT_FOUND);
		}
	}

	/** Κανάλια, κατηγορίες, γλώσσες κ.λπ. για τη φόρμα του upload. */
	#[NoAdminRequired]
	public function options(int $id): DataResponse {
		try {
			$a = $this->own($id);
			return new DataResponse($this->client->options($a->getUrl(), $this->accounts->accessToken($a)));
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => 'Δεν βρέθηκε'], Http::STATUS_NOT_FOUND);
		} catch (PeerTubeException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_GATEWAY);
		}
	}
}
