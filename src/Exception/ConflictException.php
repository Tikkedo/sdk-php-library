<?php

declare(strict_types=1);

namespace Tikkedo\Exception;

/**
 * 409: IDEMPOTENCY_KEY_REUSED, NUMBER_IN_USE, VOID_IN_PROGRESS, ALREADY_VOIDED, NOT_VOIDABLE, VOID_ALREADY_SENT o NO_PENDING_VOID.
 */
class ConflictException extends TikkedoException
{
}
