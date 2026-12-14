<?php

declare(strict_types=1);

namespace OCA\PeerTubeUploader\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\IDBConnection;

/** @template-extends QBMapper<UploadRecord> */
class UploadRecordMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'ptu_uploads', UploadRecord::class);
	}

	public function find(int $id): UploadRecord {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id)));
		return $this->findEntity($qb);
	}

	public function findActive(int $fileId, int $accountId): ?UploadRecord {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('file_id', $qb->createNamedParameter($fileId)))
			->andWhere($qb->expr()->eq('account_id', $qb->createNamedParameter($accountId)))
			->andWhere($qb->expr()->in('status', $qb->createNamedParameter(['pending', 'uploading', 'retry'], \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_STR_ARRAY)))
			->setMaxResults(1);
		try {
			return $this->findEntity($qb);
		} catch (DoesNotExistException) {
			return null;
		}
	}

	/** Υπάρχει ήδη επιτυχές (ή ενεργό) upload αυτού του αρχείου στον λογαριασμό; Για το auto-upload. */
	public function existsForAccount(int $fileId, int $accountId): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')->from($this->getTableName())
			->where($qb->expr()->eq('file_id', $qb->createNamedParameter($fileId)))
			->andWhere($qb->expr()->eq('account_id', $qb->createNamedParameter($accountId)))
			->setMaxResults(1);
		return $qb->executeQuery()->fetchOne() !== false;
	}

	/** @return UploadRecord[] */
	public function findRecentByUser(string $userId, int $limit = 30): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->orderBy('id', 'DESC')
			->setMaxResults($limit);
		return $this->findEntities($qb);
	}
}
