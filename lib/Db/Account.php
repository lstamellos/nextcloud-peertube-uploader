<?php

declare(strict_types=1);

namespace OCA\PeerTubeUploader\Db;

use OCP\AppFramework\Db\Entity;

/**
 * @method string getUserId()
 * @method void setUserId(string $v)
 * @method string getLabel()
 * @method void setLabel(string $v)
 * @method string getUrl()
 * @method void setUrl(string $v)
 * @method string getAuthMethod()
 * @method void setAuthMethod(string $v)
 * @method string|null getUsername()
 * @method void setUsername(?string $v)
 * @method string getSecret()
 * @method void setSecret(string $v)
 * @method string getStatus()
 * @method void setStatus(string $v)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $v)
 */
class Account extends Entity {
	public const METHOD_PASSWORD = 'password';
	public const METHOD_TOKEN = 'token';
	public const METHOD_SSO = 'sso';
	public const OK = 'ok';
	public const NEEDS_REAUTH = 'reauth';

	protected $userId;
	protected $label;
	protected $url;
	protected $authMethod;
	protected $username;
	protected $secret;
	protected $status = self::OK;
	protected $createdAt;

	public function __construct() {
		$this->addType('createdAt', 'integer');
	}
}
