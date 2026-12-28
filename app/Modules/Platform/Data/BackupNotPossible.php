<?php

namespace App\Modules\Platform\Data;

use RuntimeException;

/**
 * A backup or restore cannot go on (TASK-0200). The message is shown in the
 * admin panel and sent by email, so it holds no passwords or record data.
 */
class BackupNotPossible extends RuntimeException {}
