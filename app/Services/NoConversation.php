<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** WhatChimp answered, and had no conversation to show. */
class NoConversation extends RuntimeException {}
