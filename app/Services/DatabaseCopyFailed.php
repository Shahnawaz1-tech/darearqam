<?php

namespace App\Services;

use RuntimeException;

/** What MySQL's program said. It can hold a value of a record, so only the log shows it. */
class DatabaseCopyFailed extends RuntimeException {}
