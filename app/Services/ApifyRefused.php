<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** Apify said no before anything ran, so nothing was charged. */
class ApifyRefused extends RuntimeException {}
