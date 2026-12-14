<?php

declare(strict_types=1);

namespace OCA\PeerTubeUploader\AppInfo;

use OCA\Files\Event\LoadAdditionalScriptsEvent;
use OCA\PeerTubeUploader\Listener\LoadFilesScriptsListener;
use OCA\PeerTubeUploader\Listener\NodeWrittenListener;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\Files\Events\Node\NodeWrittenEvent;

class Application extends App implements IBootstrap {
	public const APP_ID = 'peertubeuploader';

	public function __construct() {
		parent::__construct(self::APP_ID);
	}

	public function register(IRegistrationContext $context): void {
		// NodeWrittenEvent: το περιεχόμενο του αρχείου έχει ήδη γραφτεί (σε αντίθεση με το NodeCreatedEvent).
		$context->registerEventListener(NodeWrittenEvent::class, NodeWrittenListener::class);
		$context->registerEventListener(LoadAdditionalScriptsEvent::class, LoadFilesScriptsListener::class);
	}

	public function boot(IBootContext $context): void {
	}
}
