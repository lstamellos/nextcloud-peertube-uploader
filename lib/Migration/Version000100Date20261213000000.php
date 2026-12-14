<?php

declare(strict_types=1);

namespace OCA\PeerTubeUploader\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version000100Date20261213000000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		if (!$schema->hasTable('ptu_accounts')) {
			$t = $schema->createTable('ptu_accounts');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'length' => 20]);
			$t->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('label', Types::STRING, ['notnull' => true, 'length' => 128]);
			$t->addColumn('url', Types::STRING, ['notnull' => true, 'length' => 255]);
			$t->addColumn('auth_method', Types::STRING, ['notnull' => true, 'length' => 16]);
			$t->addColumn('username', Types::STRING, ['notnull' => false, 'length' => 255]);
			// κρυπτογραφημένο JSON (ICrypto): tokens, client credentials, προαιρετικά password
			$t->addColumn('secret', Types::TEXT, ['notnull' => true]);
			$t->addColumn('status', Types::STRING, ['notnull' => true, 'length' => 16, 'default' => 'ok']);
			$t->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'length' => 20]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['user_id'], 'ptu_accounts_user_idx');
		}
		if (!$schema->hasTable('ptu_uploads')) {
			$t = $schema->createTable('ptu_uploads');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'length' => 20]);
			$t->addColumn('file_id', Types::BIGINT, ['notnull' => true, 'length' => 20]);
			$t->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('account_id', Types::BIGINT, ['notnull' => true, 'length' => 20]);
			$t->addColumn('params', Types::TEXT, ['notnull' => true]);
			$t->addColumn('status', Types::STRING, ['notnull' => true, 'length' => 16, 'default' => 'pending']);
			$t->addColumn('attempts', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$t->addColumn('upload_url', Types::STRING, ['notnull' => false, 'length' => 1024]);
			$t->addColumn('video_uuid', Types::STRING, ['notnull' => false, 'length' => 64]);
			$t->addColumn('error', Types::TEXT, ['notnull' => false]);
			$t->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'length' => 20]);
			$t->addColumn('updated_at', Types::BIGINT, ['notnull' => true, 'length' => 20]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['file_id', 'account_id'], 'ptu_uploads_file_idx');
			$t->addIndex(['user_id'], 'ptu_uploads_user_idx');
		}
		return $schema;
	}
}
