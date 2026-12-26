<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** Another system said no: the key, the address or the change isn't right. Its words can be shown. */
class Refused extends RuntimeException {}
