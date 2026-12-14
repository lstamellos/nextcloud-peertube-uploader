<?php

declare(strict_types=1);

namespace OCA\PeerTubeUploader\Settings;

use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\Settings\IIconSection;

class PersonalSection implements IIconSection {
	public function __construct(private IL10N $l, private IURLGenerator $urlGenerator) {
	}

	public function getID(): string {
		return 'peertubeuploader';
	}

	public function getName(): string {
		return $this->l->t('PeerTube Uploader');
	}

	public function getPriority(): int {
		return 80;
	}

	public function getIcon(): string {
		return $this->urlGenerator->imagePath('peertubeuploader', 'app.svg');
	}
}
