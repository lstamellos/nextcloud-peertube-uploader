<?php

declare(strict_types=1);

namespace OCA\PeerTubeUploader\Db;

use OCP\AppFramework\Db\Entity;

/**
 * @method int getFileId()
 * @method void setFileId(int $v)
 * @method int getAccountId()
 * @method void setAccountId(int $v)
 * @method string getParams()
 * @method void setParams(string $v)
 * @method string getUserId()
 * @method void setUserId(string $v)
 * @method string getStatus()
 * @method void setStatus(string $v)
 * @method int getAttempts()
 * @method void setAttempts(int $v)
 * @method string|null getUploadUrl()
 * @method void setUploadUrl(?string $v)
 * @method string|null getVideoUuid()
 * @method void setVideoUuid(?string $v)
 * @method string|null getError()
 * @method void setError(?string $v)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $v)
 * @method int getUpdatedAt()
 * @method void setUpdatedAt(int $v)
 */
class UploadRecord extends Entity {
	public const PENDING = 'pending';
	public const UPLOADING = 'uploading';
	public const RETRY = 'retry';
	public const DONE = 'done';
	public const FAILED = 'failed';

	protected $fileId;
	protected $userId;
	protected $accountId;
	protected $params;
	protected $status = self::PENDING;
	protected $attempts = 0;
	protected $uploadUrl;
	protected $videoUuid;
	protected $error;
	protected $createdAt;
	protected $updatedAt;

	public function __construct() {
		$this->addType('fileId', 'integer');
		$this->addType('accountId', 'integer');
		$this->addType('attempts', 'integer');
		$this->addType('createdAt', 'integer');
		$this->addType('updatedAt', 'integer');
	}
}
