<?php

declare(strict_types=1);

namespace OCA\PeerTubeUploader\Controller;

use OCA\PeerTubeUploader\AppInfo\Application;
use OCA\PeerTubeUploader\Service\Config;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;

/** Ρυθμίσεις διαχειριστή. Χωρίς #[NoAdminRequired], άρα μόνο για admins. */
class SettingsController extends Controller {
	public function __construct(IRequest $request, private Config $config) {
		parent::__construct(Application::APP_ID, $request);
	}

	public function save(): DataResponse {
		$this->config->save($this->request->getParams());
		return new DataResponse(['message' => 'Αποθηκεύτηκε']);
	}
}
