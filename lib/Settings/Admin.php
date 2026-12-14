<?php

declare(strict_types=1);

namespace OCA\PeerTubeUploader\Settings;

use OCA\PeerTubeUploader\AppInfo\Application;
use OCA\PeerTubeUploader\Service\AccountService;
use OCA\PeerTubeUploader\Service\Config;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IUserSession;
use OCP\Settings\ISettings;
use OCP\Util;

class Admin implements ISettings {
	public function __construct(
		private Config $config,
		private AccountService $accounts,
		private IUserSession $session,
	) {
	}

	public function getForm(): TemplateResponse {
		Util::addScript(Application::APP_ID, 'admin');
		$uid = $this->session->getUser()?->getUID() ?? '';
		return new TemplateResponse(Application::APP_ID, 'admin', [
			'usersCanConnect' => $this->config->usersCanConnect(),
			'allowedHosts' => implode(', ', $this->config->getAllowedHosts()),
			'autoEnabled' => $this->config->isAutoEnabled(),
			'autoAccountId' => $this->config->getAutoAccountId(),
			'autoPrivacy' => $this->config->getAutoPrivacy(),
			'autoFolder' => $this->config->getAutoFolder(),
			'accounts' => array_map([AccountService::class, 'toArray'], $this->accounts->listFor($uid)),
			'chunkMb' => (int)($this->config->getChunkBytes() / 1048576),
			'verifyTls' => $this->config->verifyTls(),
		], '');
	}

	public function getSection(): string {
		return 'peertubeuploader';
	}

	public function getPriority(): int {
		return 50;
	}
}
