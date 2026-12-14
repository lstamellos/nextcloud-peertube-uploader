<?php

declare(strict_types=1);

namespace OCA\PeerTubeUploader\Listener;

use OCA\PeerTubeUploader\BackgroundJob\UploadJob;
use OCA\PeerTubeUploader\Db\UploadRecordMapper;
use OCA\PeerTubeUploader\Service\Config;
use OCA\PeerTubeUploader\Service\PathFilter;
use OCA\PeerTubeUploader\Service\UploadService;
use OCP\BackgroundJob\IJobList;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Files\Events\Node\NodeWrittenEvent;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use Psr\Log\LoggerInterface;

/**
 * Προαιρετικό αυτόματο upload (ρύθμιση διαχειριστή). Το κύριο flow είναι το μενού "Upload to PeerTube".
 * @template-implements IEventListener<NodeWrittenEvent>
 */
class NodeWrittenListener implements IEventListener {
	public function __construct(
		private Config $config,
		private UploadRecordMapper $mapper,
		private UploadService $uploads,
		private IJobList $jobList,
		private IRootFolder $rootFolder,
		private LoggerInterface $logger,
	) {
	}

	public function handle(Event $event): void {
		if (!$event instanceof NodeWrittenEvent) {
			return;
		}
		$node = $event->getNode();
		if (!$node instanceof File || !$this->config->isAutoEnabled()) {
			return;
		}
		try {
			if (!str_starts_with($node->getMimeType(), 'video/')) {
				return;
			}
			$owner = $node->getOwner();
			if ($owner === null) {
				return;
			}
			$uid = $owner->getUID();
			$relative = $this->rootFolder->getUserFolder($uid)->getRelativePath($node->getPath());
			if ($relative === null || !PathFilter::matches($this->config->getAutoFolder(), $relative)) {
				return;
			}
			$fileId = $node->getId();
			$accountId = $this->config->getAutoAccountId();
			if ($this->mapper->existsForAccount($fileId, $accountId)) {
				return; // αποφυγή διπλών uploads
			}
			$rec = $this->uploads->createRecord($uid, $fileId, $accountId, [
				'name' => pathinfo($node->getName(), PATHINFO_FILENAME),
				'channelId' => 0,
				'privacy' => $this->config->getAutoPrivacy(),
				'commentsPolicy' => 0,
				'downloadEnabled' => true,
				'waitTranscoding' => true,
				'nsfw' => false,
			]);
			$this->jobList->add(UploadJob::class, ['record_id' => $rec->getId()]);
		} catch (\Throwable $e) {
			// ποτέ δεν πρέπει να χαλάει το κανονικό upload του χρήστη
			$this->logger->warning('PeerTube listener: ' . $e->getMessage(), ['app' => 'peertubeuploader']);
		}
	}
}
