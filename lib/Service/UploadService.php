<?php

declare(strict_types=1);

namespace OCA\PeerTubeUploader\Service;

use OCA\PeerTubeUploader\Db\UploadRecord;
use OCA\PeerTubeUploader\Db\UploadRecordMapper;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;

class UploadService {
	public function __construct(
		private IRootFolder $rootFolder,
		private PeerTubeClient $client,
		private AccountService $accounts,
		private Config $config,
		private UploadRecordMapper $mapper,
	) {
	}

	private function touch(UploadRecord $r, string $status, ?string $error = null): void {
		$r->setStatus($status);
		$r->setError($error);
		$r->setUpdatedAt(time());
		$this->mapper->update($r);
	}

	public function process(UploadRecord $record): void {
		if ($record->getStatus() === UploadRecord::DONE) {
			return;
		}
		$nodes = $this->rootFolder->getUserFolder($record->getUserId())->getById($record->getFileId());
		$file = $nodes[0] ?? null;
		if (!$file instanceof File) {
			throw new NotFoundException('Το αρχείο δεν υπάρχει πια.');
		}
		$account = $this->accounts->get($record->getAccountId());
		$base = $account->getUrl();
		$token = $this->accounts->accessToken($account);
		$params = json_decode($record->getParams(), true) ?: [];
		$size = $file->getSize();
		$mime = $file->getMimeType();
		$this->touch($record, UploadRecord::UPLOADING);

		$offset = 0;
		$url = $record->getUploadUrl();
		if ($url !== null && $url !== '') {
			$offset = $this->client->queryOffset($url, $token, $size) ?? 0;
			if ($offset === 0) {
				$url = null;
			}
		}
		if ($url === null || $url === '') {
			if (empty($params['channelId'])) {
				// αυτόματο upload: πρώτο κανάλι του λογαριασμού
				$channel = $this->client->me($base, $token)['videoChannels'][0]['id'] ?? null;
				if ($channel === null) {
					throw new \RuntimeException('Ο λογαριασμός PeerTube δεν έχει κανάλι.');
				}
				$params['channelId'] = (int)$channel;
			}
			$url = $this->client->startUpload($base, $token, $params, $file->getName(), $size, $mime);
			$record->setUploadUrl($url);
			$this->mapper->update($record);
		}
		$stream = $file->fopen('r');
		if (!is_resource($stream)) {
			throw new \RuntimeException('Αδυναμία ανοίγματος του αρχείου για ανάγνωση.');
		}
		try {
			$uuid = $this->client->uploadStream($url, $token, $stream, $size, $offset, $this->config->getChunkBytes());
		} finally {
			fclose($stream);
		}
		$record->setVideoUuid($uuid);
		$record->setUploadUrl(null);
		$this->touch($record, UploadRecord::DONE);
	}

	/** Δημιουργεί εγγραφή και την επιστρέφει (η ουρά γίνεται από τον καλούντα). */
	public function createRecord(string $userId, int $fileId, int $accountId, array $params): UploadRecord {
		$now = time();
		$rec = new UploadRecord();
		$rec->setFileId($fileId);
		$rec->setUserId($userId);
		$rec->setAccountId($accountId);
		$rec->setParams(json_encode($params, JSON_UNESCAPED_UNICODE));
		$rec->setStatus(UploadRecord::PENDING);
		$rec->setAttempts(0);
		$rec->setCreatedAt($now);
		$rec->setUpdatedAt($now);
		return $this->mapper->insert($rec);
	}
}
