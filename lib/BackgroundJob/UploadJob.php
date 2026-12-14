<?php

declare(strict_types=1);

namespace OCA\PeerTubeUploader\BackgroundJob;

use OCA\PeerTubeUploader\Db\UploadRecord;
use OCA\PeerTubeUploader\Db\UploadRecordMapper;
use OCA\PeerTubeUploader\Service\UploadService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\BackgroundJob\QueuedJob;
use Psr\Log\LoggerInterface;

class UploadJob extends QueuedJob {
	public const MAX_ATTEMPTS = 5;

	public function __construct(
		ITimeFactory $time,
		private UploadService $service,
		private UploadRecordMapper $mapper,
		private IJobList $jobList,
		private LoggerInterface $logger,
	) {
		parent::__construct($time);
		$this->setAllowParallelRuns(false);
	}

	protected function run($argument): void {
		try {
			$record = $this->mapper->find((int)($argument['record_id'] ?? 0));
		} catch (DoesNotExistException) {
			return;
		}
		try {
			$this->service->process($record);
		} catch (\Throwable $e) {
			$record->setAttempts($record->getAttempts() + 1);
			$final = $record->getAttempts() >= self::MAX_ATTEMPTS;
			$record->setStatus($final ? UploadRecord::FAILED : UploadRecord::RETRY);
			$record->setError(mb_substr($e->getMessage(), 0, 2000));
			$record->setUpdatedAt(time());
			$this->mapper->update($record);
			$this->logger->warning('PeerTube upload failed (file ' . $record->getFileId() . '): ' . $e->getMessage(), ['app' => 'peertubeuploader']);
			if (!$final) {
				$this->jobList->add(self::class, $argument);
			}
		}
	}
}
