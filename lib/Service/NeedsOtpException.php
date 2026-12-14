<?php

declare(strict_types=1);

namespace OCA\PeerTubeUploader\Service;

/** Ο λογαριασμός έχει ενεργό 2FA και δεν δόθηκε κωδικός μίας χρήσης. */
class NeedsOtpException extends PeerTubeException {
}
