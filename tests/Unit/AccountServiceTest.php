<?php

declare(strict_types=1);

use OCA\PeerTubeUploader\Db\Account;
use OCA\PeerTubeUploader\Db\AccountMapper;
use OCA\PeerTubeUploader\Service\AccountService;
use OCA\PeerTubeUploader\Service\Config;
use OCA\PeerTubeUploader\Service\PeerTubeClient;
use OCA\PeerTubeUploader\Service\PeerTubeException;
use OCP\Security\ICrypto;
use PHPUnit\Framework\TestCase;

class AccountServiceTest extends TestCase {
	private $client;
	private $mapper;
	private $config;

	private function svc(): AccountService {
		$this->client = $this->createMock(PeerTubeClient::class);
		$this->mapper = $this->createMock(AccountMapper::class);
		$this->mapper->method('insert')->willReturnCallback(fn ($a) => $a);
		$this->config = $this->createMock(Config::class);
		$crypto = $this->createMock(ICrypto::class);
		$crypto->method('encrypt')->willReturnCallback(fn ($s) => 'enc:' . $s);
		$crypto->method('decrypt')->willReturnCallback(fn ($s) => substr($s, 4));
		return new AccountService($this->mapper, $this->client, $this->config, $crypto);
	}

	public function testPasswordConnectWithoutOtpKeepsPasswordEncrypted(): void {
		$s = $this->svc();
		$this->client->method('passwordGrant')->willReturn(['access_token' => 'A', 'refresh_token' => 'R', 'expires_at' => time() + 100]);
		$this->client->method('me')->willReturn(['username' => 'bob']);
		$a = $s->connect('alice', ['url' => 'https://pt.test/', 'method' => 'password', 'username' => 'bob', 'password' => 'pw']);
		$this->assertSame('https://pt.test', $a->getUrl());
		$this->assertSame('bob@pt.test', $a->getLabel());
		$this->assertStringStartsWith('enc:', $a->getSecret());
		$this->assertStringContainsString('"password":"pw"', $a->getSecret());
	}

	public function testPasswordConnectWithOtpDoesNotStorePassword(): void {
		$s = $this->svc();
		$this->client->method('passwordGrant')->willReturn(['access_token' => 'A', 'refresh_token' => 'R', 'expires_at' => time() + 100]);
		$this->client->method('me')->willReturn(['username' => 'bob']);
		$a = $s->connect('alice', ['url' => 'https://pt.test', 'method' => 'password', 'username' => 'bob', 'password' => 'pw', 'otp' => '123456']);
		$this->assertStringNotContainsString('pw', $a->getSecret());
	}

	public function testTokenMethodUsesRefreshGrant(): void {
		$s = $this->svc();
		$this->client->expects($this->once())->method('refreshGrant')->with('https://pt.test', 'RT')
			->willReturn(['access_token' => 'A', 'refresh_token' => 'R2', 'expires_at' => time() + 100]);
		$this->client->method('me')->willReturn(['username' => 'sso-user']);
		$a = $s->connect('alice', ['url' => 'https://pt.test', 'method' => 'token', 'refresh_token' => 'RT']);
		$this->assertSame('sso-user', $a->getUsername());
	}

	public function testHostAllowList(): void {
		$s = $this->svc();
		$this->config->method('getAllowedHosts')->willReturn(['ok.test']);
		$this->expectException(InvalidArgumentException::class);
		$s->connect('alice', ['url' => 'https://evil.test', 'method' => 'token', 'refresh_token' => 'x']);
	}

	public function testRejectsBadUrl(): void {
		$this->expectException(InvalidArgumentException::class);
		AccountService::normalizeUrl('javascript:alert(1)');
	}

	private function account(array $secret): Account {
		$a = new Account();
		$a->setUrl('https://pt.test');
		$a->setUsername('bob');
		$a->setSecret('enc:' . json_encode($secret));
		return $a;
	}

	public function testFreshTokenIsReused(): void {
		$s = $this->svc();
		$this->client->expects($this->never())->method('refreshGrant');
		$this->assertSame('A', $s->accessToken($this->account(['access_token' => 'A', 'expires_at' => time() + 1000])));
	}

	public function testExpiredTokenIsRefreshedAndPersisted(): void {
		$s = $this->svc();
		$this->client->method('refreshGrant')->willReturn(['access_token' => 'B', 'refresh_token' => 'R2', 'expires_at' => time() + 1000]);
		$this->mapper->expects($this->once())->method('update');
		$a = $this->account(['access_token' => 'A', 'refresh_token' => 'R', 'expires_at' => time() - 5]);
		$this->assertSame('B', $s->accessToken($a));
		$this->assertStringContainsString('"R2"', $a->getSecret());
	}

	public function testFallsBackToStoredPasswordWhenRefreshFails(): void {
		$s = $this->svc();
		$this->client->method('refreshGrant')->willThrowException(new PeerTubeException('expired'));
		$this->client->method('passwordGrant')->willReturn(['access_token' => 'C', 'refresh_token' => 'R3', 'expires_at' => time() + 1000]);
		$a = $this->account(['access_token' => 'A', 'refresh_token' => 'R', 'expires_at' => 0, 'password' => 'pw']);
		$this->assertSame('C', $s->accessToken($a));
		$this->assertStringContainsString('"password":"pw"', $a->getSecret());
	}

	public function testMarksAccountWhenReauthNeeded(): void {
		$s = $this->svc();
		$this->client->method('refreshGrant')->willThrowException(new PeerTubeException('expired'));
		$a = $this->account(['refresh_token' => 'R', 'expires_at' => 0]);
		try {
			$s->accessToken($a);
			$this->fail('expected exception');
		} catch (PeerTubeException) {
			$this->assertSame(Account::NEEDS_REAUTH, $a->getStatus());
		}
	}
}
