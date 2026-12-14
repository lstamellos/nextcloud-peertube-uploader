<?php

declare(strict_types=1);

namespace OCA\PeerTubeUploader\Listener;

use OCA\Files\Event\LoadAdditionalScriptsEvent;
use OCA\PeerTubeUploader\AppInfo\Application;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Util;

/** Φορτώνει το script του context menu στην εφαρμογή Files. @template-implements IEventListener<LoadAdditionalScriptsEvent> */
class LoadFilesScriptsListener implements IEventListener {
	public function handle(Event $event): void {
		if (!$event instanceof LoadAdditionalScriptsEvent) {
			return;
		}
		Util::addInitScript(Application::APP_ID, 'files-action');
		Util::addStyle(Application::APP_ID, 'files-action');
	}
}
