<?php

namespace App\Modules\AiAssist;

use RuntimeException;

/**
 * Message is safe to show the user; provider details go to the log, not here.
 */
class AiAssistException extends RuntimeException {}
