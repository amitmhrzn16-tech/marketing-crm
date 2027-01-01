<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** Meta doesn't take the token, or wants a pause. Its message is for people. */
final class MetaRefused extends RuntimeException {}
