<?php

namespace App\Support\Hub;

use RuntimeException;

/**
 * A connected system's database could not be opened (none set, missing, or
 * refused). The message is safe to show: it never carries credentials.
 */
class HubDatabaseUnavailable extends RuntimeException {}
