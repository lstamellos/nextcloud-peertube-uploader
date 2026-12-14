<?php

declare(strict_types=1);

namespace OCA\PeerTubeUploader\Controller;

use OCA\PeerTubeUploader\AppInfo\Application;
use OCA\PeerTubeUploader\BackgroundJob\UploadJob;
use OCA\PeerTubeUploader\Db\UploadRecordMapper;
use OCA\PeerTubeUploader\Service\AccountService;
use OCA\PeerTubeUploader\Service\UploadService;
use OCA\PeerTubeUploader\Service\VideoParams;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\BackgroundJob\IJobList;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\IRequest;
use OCP\IUserSession;

class UploadController extends Controller {
	public function __construct(
		IRequest $request,
		private IUserSession $session,
		private IRootFolder $rootFolder,
		private AccountService $accounts,
		private UploadService $uploads,
		private UploadRecordMapper $mapper,
		private IJobList $jobList,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	public function create(int $fileId, int $accountId, array $params = []): DataResponse {
		$uid = $this->session->getUser()?->getUID() ?? '';
		try {
			$account = $this->accounts->get($accountId);
			if ($account->getUserId() !== $uid) {
				throw new DoesNotExistException('account');
			}
			$file = $this->rootFolder->getUserFolder($uid)->getById($fileId)[0] ?? null;
			if (!$file instanceof File || !str_starts_with($file->getMimeType(), 'video/')) {
				return new DataResponse(['message' => 'Το αρχείο δεν είναι video.'], Http::STATUS_BAD_REQUEST);
			}
			if ($this->mapper->findActive($fileId, $accountId) !== null) {
				return new DataResponse(['message' => 'Το αρχείο ανεβαίνει ήδη σε αυτόν τον λογαριασμό.'], Http::STATUS_CONFLICT);
			}
			$clean = VideoParams::normalize($params);
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => 'Δεν βρέθηκε ο λογαριασμός.'], Http::STATUS_NOT_FOUND);
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
		$rec = $this->uploads->createRecord($uid, $fileId, $accountId, $clean);
		$this->jobList->add(UploadJob::class, ['record_id' => $rec->getId()]);
		return new DataResponse(['id' => $rec->getId(), 'status' => $rec->getStatus()], Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	public function index(): DataResponse {
		$uid = $this->session->getUser()?->getUID() ?? '';
		$out = [];
		foreach ($this->mapper->findRecentByUser($uid) as $r) {
			$p = json_decode($r->getParams(), true) ?: [];
			$out[] = [
				'id' => $r->getId(), 'fileId' => $r->getFileId(), 'title' => $p['name'] ?? '',
				'status' => $r->getStatus(), 'error' => $r->getError(), 'videoUuid' => $r->getVideoUuid(),
				'accountId' => $r->getAccountId(), 'updatedAt' => $r->getUpdatedAt(),
			];
		}
		return new DataResponse($out);
	}
}
