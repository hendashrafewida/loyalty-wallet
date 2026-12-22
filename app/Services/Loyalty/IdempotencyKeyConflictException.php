<?php

namespace App\Services\Loyalty;

use RuntimeException;

class IdempotencyKeyConflictException extends RuntimeException {}
