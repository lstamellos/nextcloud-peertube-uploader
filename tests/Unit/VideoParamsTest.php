<?php

declare(strict_types=1);

use OCA\PeerTubeUploader\Service\VideoParams;
use PHPUnit\Framework\TestCase;

class VideoParamsTest extends TestCase {
	private function base(array $over = []): array {
		return $over + ['name' => 'Το βίντεό μου', 'channelId' => 7];
	}

	public function testDefaultsAndFullMetadata(): void {
		$p = VideoParams::normalize($this->base([
			'description' => 'περιγραφή', 'category' => '2', 'licence' => '1', 'language' => 'el',
			'tags' => 'a1, b2 ,a1', 'privacy' => 1, 'nsfw' => true, 'commentsPolicy' => 2, 'support' => 'patreon',
		]));
		$this->assertSame('Το βίντεό μου', $p['name']);
		$this->assertSame(2, $p['category']);
		$this->assertSame(1, $p['licence']);
		$this->assertSame('el', $p['language']);
		$this->assertSame(['a1', 'b2'], $p['tags']);
		$this->assertTrue($p['nsfw']);
		$this->assertSame(2, $p['commentsPolicy']);
		$this->assertTrue($p['downloadEnabled']);
		$this->assertSame(3, VideoParams::normalize($this->base())['privacy']);
	}

	public function testEmptyOptionalFieldsAreOmitted(): void {
		$p = VideoParams::normalize($this->base(['category' => '', 'language' => '', 'licence' => '', 'description' => ' ']));
		$this->assertArrayNotHasKey('category', $p);
		$this->assertArrayNotHasKey('language', $p);
		$this->assertArrayNotHasKey('description', $p);
	}

	public function testScheduledPublishForcesPrivateAndSchedules(): void {
		$p = VideoParams::normalize($this->base(['privacy' => 1, 'publishAt' => '2027-01-01T10:00:00Z']));
		$this->assertSame(3, $p['privacy']);
		$this->assertSame(1, $p['scheduleUpdate']['privacy']);
		$this->assertSame('2027-01-01T10:00:00.000Z', $p['scheduleUpdate']['updateAt']);
	}

	/** @dataProvider invalid */
	public function testRejectsInvalid(array $over): void {
		$this->expectException(InvalidArgumentException::class);
		VideoParams::normalize($this->base($over));
	}

	public static function invalid(): array {
		return [
			'short title' => [['name' => 'ab']],
			'no channel' => [['channelId' => 0]],
			'bad privacy' => [['privacy' => 9]],
			'bad language' => [['language' => 'Greek!']],
			'too many tags' => [['tags' => 'aa,bb,cc,dd,ee,ff']],
			'tiny tag' => [['tags' => 'a']],
			'bad date' => [['originallyPublishedAt' => 'not a date']],
		];
	}

	public function testApiBodyAddsFilenameAndLegacyCommentsFlag(): void {
		$b = VideoParams::toApiBody(['commentsPolicy' => 1], 'x.mp4');
		$this->assertSame('x.mp4', $b['filename']);
		$this->assertFalse($b['commentsEnabled']);
		$this->assertSame(2, $b['commentsPolicy']);
	}
}
