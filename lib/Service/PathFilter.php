<?php

declare(strict_types=1);

namespace OCA\PeerTubeUploader\Service;

class PathFilter {
	/** Ελέγχει αν η σχετική διαδρομή ($relative, ως προς τον home του χρήστη) ανήκει στον φάκελο-φίλτρο. */
	public static function matches(string $folder, string $relative): bool {
		$folder = trim($folder, '/');
		$relative = trim($relative, '/');
		if ($folder === '') {
			return true;
		}
		return $relative === $folder || str_starts_with($relative, $folder . '/');
	}
}
