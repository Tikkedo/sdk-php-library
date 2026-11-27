<?php

declare(strict_types=1);

namespace Tikkedo\Exception;

/**
 * 409: IDEMPOTENCY_KEY_REUSED, NUMBER_IN_USE, VOID_IN_PROGRESS, ALREADY_VOIDED o NOT_VOIDABLE.
 */
class ConflictException extends TikkedoException
{
}
