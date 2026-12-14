<?php

declare(strict_types=1);

use OCA\PeerTubeUploader\Service\Config;
use OCA\PeerTubeUploader\Service\NeedsOtpException;
use OCA\PeerTubeUploader\Service\PeerTubeClient;
use OCA\PeerTubeUploader\Service\PeerTubeException;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\TestCase;

class PeerTubeClientTest extends TestCase {
	private function resp(int $code, string $body = '', array $headers = []): IResponse {
		$r = $this->createMock(IResponse::class);
		$r->method('getStatusCode')->willReturn($code);
		$r->method('getBody')->willReturn($body);
		$r->method('getHeader')->willReturnCallback(fn ($n) => $headers[$n] ?? '');
		return $r;
	}

	private function client(IClient $http): PeerTubeClient {
		$svc = $this->createMock(IClientService::class);
		$svc->method('newClient')->willReturn($http);
		$cfg = $this->createMock(Config::class);
		$cfg->method('verifyTls')->willReturn(true);
		return new PeerTubeClient($svc, $cfg);
	}

	public function testOffsetFromRange(): void {
		$this->assertSame(1024, PeerTubeClient::offsetFromRange('bytes=0-1023'));
		$this->assertSame(0, PeerTubeClient::offsetFromRange(''));
	}

	public function testPasswordGrant(): void {
		$http = $this->createMock(IClient::class);
		$http->method('get')->willReturn($this->resp(200, '{"client_id":"a","client_secret":"b"}'));
		$http->expects($this->once())->method('post')
			->with('https://pt.test/api/v1/users/token', $this->callback(fn ($o) => $o['form_params']['grant_type'] === 'password' && $o['form_params']['client_id'] === 'a' && !isset($o['headers']['x-peertube-otp'])))
			->willReturn($this->resp(200, '{"access_token":"T","refresh_token":"R","expires_in":100}'));
		$t = $this->client($http)->passwordGrant('https://pt.test', 'u', 'p');
		$this->assertSame('T', $t['access_token']);
		$this->assertSame('R', $t['refresh_token']);
		$this->assertGreaterThan(time(), $t['expires_at']);
	}

	public function testOtpHeaderIsSent(): void {
		$http = $this->createMock(IClient::class);
		$http->method('get')->willReturn($this->resp(200, '{"client_id":"a","client_secret":"b"}'));
		$http->expects($this->once())->method('post')
			->with($this->anything(), $this->callback(fn ($o) => ($o['headers']['x-peertube-otp'] ?? null) === '123456'))
			->willReturn($this->resp(200, '{"access_token":"T"}'));
		$this->client($http)->passwordGrant('https://pt.test', 'u', 'p', '123456');
	}

	public function testMissingOtpIsDetected(): void {
		$http = $this->createMock(IClient::class);
		$http->method('get')->willReturn($this->resp(200, '{"client_id":"a","client_secret":"b"}'));
		$http->method('post')->willReturn($this->resp(401, '{"code":"missing_two_factor"}'));
		$this->expectException(NeedsOtpException::class);
		$this->client($http)->passwordGrant('https://pt.test', 'u', 'p');
	}

	public function testRefreshGrant(): void {
		$http = $this->createMock(IClient::class);
		$http->method('get')->willReturn($this->resp(200, '{"client_id":"a","client_secret":"b"}'));
		$http->expects($this->once())->method('post')
			->with($this->anything(), $this->callback(fn ($o) => $o['form_params']['grant_type'] === 'refresh_token' && $o['form_params']['refresh_token'] === 'RR'))
			->willReturn($this->resp(200, '{"access_token":"T2","refresh_token":"R2","expires_in":50}'));
		$this->assertSame('R2', $this->client($http)->refreshGrant('https://pt.test', 'RR')['refresh_token']);
	}

	public function testBadCredentialsThrow(): void {
		$http = $this->createMock(IClient::class);
		$http->method('get')->willReturn($this->resp(200, '{"client_id":"a","client_secret":"b"}'));
		$http->method('post')->willReturn($this->resp(400, '{"error":"invalid_grant"}'));
		$this->expectException(PeerTubeException::class);
		$this->client($http)->passwordGrant('https://pt.test', 'u', 'p');
	}

	public function testChunkedUpload(): void {
		$http = $this->createMock(IClient::class);
		$ranges = [];
		$http->method('put')->willReturnCallback(function ($url, $o) use (&$ranges) {
			$this->assertSame('Bearer TOK', $o['headers']['Authorization']);
			$ranges[] = $o['headers']['Content-Range'];
			if (count($ranges) < 3) {
				$end = (int)explode('-', explode(' ', $o['headers']['Content-Range'])[1])[1];
				return $this->resp(308, '', ['Range' => "bytes=0-$end"]);
			}
			return $this->resp(200, '{"video":{"uuid":"U-1"}}');
		});
		$s = fopen('php://memory', 'w+');
		fwrite($s, str_repeat('x', 25));
		rewind($s);
		$this->assertSame('U-1', $this->client($http)->uploadStream('https://pt.test/up/1', 'TOK', $s, 25, 0, 10));
		$this->assertSame(['bytes 0-9/25', 'bytes 10-19/25', 'bytes 20-24/25'], $ranges);
	}

	public function testResumeFromOffset(): void {
		$http = $this->createMock(IClient::class);
		$http->expects($this->once())->method('put')
			->with($this->anything(), $this->callback(fn ($o) => $o['headers']['Content-Range'] === 'bytes 20-24/25' && $o['body'] === 'xxxxx'))
			->willReturn($this->resp(200, '{"video":{"uuid":"U-2"}}'));
		$s = fopen('php://memory', 'w+');
		fwrite($s, str_repeat('x', 25));
		rewind($s);
		$this->assertSame('U-2', $this->client($http)->uploadStream('https://pt.test/up/1', 'TOK', $s, 25, 20, 10));
	}

	public function testStartUploadSendsMetadataAndReturnsLocation(): void {
		$http = $this->createMock(IClient::class);
		$http->method('post')->willReturnCallback(function ($url, $o) {
			$body = json_decode($o['body'], true);
			$this->assertSame(7, $body['channelId']);
			$this->assertSame('Τίτλος', $body['name']);
			$this->assertSame('clip.mp4', $body['filename']);
			$this->assertSame('el', $body['language']);
			$this->assertSame('Bearer TOK', $o['headers']['Authorization']);
			return $this->resp(201, '', ['Location' => '/api/v1/videos/upload-resumable?upload_id=abc']);
		});
		$url = $this->client($http)->startUpload('https://pt.test', 'TOK', ['name' => 'Τίτλος', 'channelId' => 7, 'language' => 'el', 'commentsPolicy' => 0], 'clip.mp4', 25, 'video/mp4');
		$this->assertSame('https://pt.test/api/v1/videos/upload-resumable?upload_id=abc', $url);
	}

	public function testOptionsCollectsChannelsAndLists(): void {
		$http = $this->createMock(IClient::class);
		$http->method('get')->willReturnCallback(function ($url) {
			return match (true) {
				str_ends_with($url, '/users/me') => $this->resp(200, '{"username":"u","videoChannels":[{"id":7,"name":"main","displayName":"Main"}]}'),
				str_ends_with($url, '/categories') => $this->resp(200, '{"1":"Music"}'),
				str_ends_with($url, '/languages') => $this->resp(200, '{"el":"Greek"}'),
				str_ends_with($url, '/licences') => $this->resp(200, '{"1":"CC BY"}'),
				str_ends_with($url, '/privacies') => $this->resp(200, '{"1":"Public","3":"Private"}'),
			};
		});
		$o = $this->client($http)->options('https://pt.test', 'TOK');
		$this->assertSame(7, $o['channels'][0]['id']);
		$this->assertSame([['id' => 'el', 'label' => 'Greek']], $o['languages']);
		$this->assertCount(2, $o['privacies']);
	}
}
