<?php

declare(strict_types=1);

namespace OCA\PeerTubeUploader\Settings;

use OCA\PeerTubeUploader\AppInfo\Application;
use OCA\PeerTubeUploader\Service\Config;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\Settings\ISettings;
use OCP\Util;

class Personal implements ISettings {
	public function __construct(private Config $config) {
	}

	public function getForm(): TemplateResponse {
		Util::addScript(Application::APP_ID, 'personal');
		return new TemplateResponse(Application::APP_ID, 'personal', [
			'canConnect' => $this->config->usersCanConnect(),
			'defaultUrl' => $this->config->getDefaultUrl(),
		], '');
	}

	public function getSection(): string {
		return 'peertubeuploader';
	}

	public function getPriority(): int {
		return 50;
	}
}
