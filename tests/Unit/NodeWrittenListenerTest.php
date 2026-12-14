<?php

declare(strict_types=1);

use OCA\PeerTubeUploader\BackgroundJob\UploadJob;
use OCA\PeerTubeUploader\Db\UploadRecord;
use OCA\PeerTubeUploader\Db\UploadRecordMapper;
use OCA\PeerTubeUploader\Listener\NodeWrittenListener;
use OCA\PeerTubeUploader\Service\Config;
use OCA\PeerTubeUploader\Service\UploadService;
use OCP\BackgroundJob\IJobList;
use OCP\Files\Events\Node\NodeWrittenEvent;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class NodeWrittenListenerTest extends TestCase {
	private function make(string $mime, string $relative, ?UploadRecord $existing, bool $enabled, int $expectInserts): NodeWrittenListener {
		$cfg = $this->createMock(Config::class);
		$cfg->method('isAutoEnabled')->willReturn($enabled);
		$cfg->method('getAutoAccountId')->willReturn(9);
		$cfg->method('getAutoPrivacy')->willReturn(3);
		$cfg->method('getAutoFolder')->willReturn('Videos');
		$mapper = $this->createMock(UploadRecordMapper::class);
		$mapper->method('existsForAccount')->willReturn($existing !== null);
		$uploads = $this->createMock(UploadService::class);
		$uploads->expects($this->exactly($expectInserts))->method('createRecord')
			->with('alice', 5, 9, $this->callback(fn ($p) => $p['name'] === 'a' && $p['channelId'] === 0 && $p['privacy'] === 3))
			->willReturnCallback(function () {
				$r = new UploadRecord();
				$r->setId(42);
				return $r;
			});
		$jobs = $this->createMock(IJobList::class);
		if ($expectInserts > 0) {
			$jobs->expects($this->once())->method('add')->with(UploadJob::class, ['record_id' => 42]);
		} else {
			$jobs->expects($this->never())->method('add');
		}
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->node = $this->createMock(File::class);
		$this->node->method('getMimeType')->willReturn($mime);
		$this->node->method('getOwner')->willReturn($user);
		$this->node->method('getPath')->willReturn('/alice/files/' . $relative);
		$this->node->method('getId')->willReturn(5);
		$this->node->method('getName')->willReturn('a.mp4');
		$home = $this->createMock(Folder::class);
		$home->method('getRelativePath')->willReturn('/' . $relative);
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->willReturn($home);
		return new NodeWrittenListener($cfg, $mapper, $uploads, $jobs, $root, new NullLogger());
	}

	private File $node;

	public function testQueuesNewVideoInFolder(): void {
		$l = $this->make('video/mp4', 'Videos/a.mp4', null, true, 1);
		$l->handle(new NodeWrittenEvent($this->node));
	}

	public function testIgnoresNonVideo(): void {
		$l = $this->make('image/png', 'Videos/a.png', null, true, 0);
		$l->handle(new NodeWrittenEvent($this->node));
	}

	public function testIgnoresOutsideFolder(): void {
		$l = $this->make('video/mp4', 'Other/a.mp4', null, true, 0);
		$l->handle(new NodeWrittenEvent($this->node));
	}

	public function testIgnoresDuplicate(): void {
		$l = $this->make('video/mp4', 'Videos/a.mp4', new UploadRecord(), true, 0);
		$l->handle(new NodeWrittenEvent($this->node));
	}

	public function testIgnoresWhenDisabled(): void {
		$l = $this->make('video/mp4', 'Videos/a.mp4', null, false, 0);
		$l->handle(new NodeWrittenEvent($this->node));
	}
}
