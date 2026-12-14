<?php

declare(strict_types=1);

use OCA\PeerTubeUploader\Service\PathFilter;
use PHPUnit\Framework\TestCase;

class PathFilterTest extends TestCase {
	public function testEmptyFilterMatchesEverything(): void {
		$this->assertTrue(PathFilter::matches('', '/Photos/a.mp4'));
	}

	public function testMatchesInsideFolder(): void {
		$this->assertTrue(PathFilter::matches('Videos', '/Videos/x/a.mp4'));
		$this->assertTrue(PathFilter::matches('/Videos/', 'Videos/a.mp4'));
	}

	public function testRejectsSiblingWithSamePrefix(): void {
		$this->assertFalse(PathFilter::matches('Videos', '/Videos2/a.mp4'));
		$this->assertFalse(PathFilter::matches('Videos', '/Other/a.mp4'));
	}
}
