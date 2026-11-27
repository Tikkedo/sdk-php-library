<?php

declare(strict_types=1);

namespace Tikkedo\Exception;

/**
 * La firma de un webhook no es válida, está vencida o el cuerpo no es JSON.
 */
class SignatureVerificationException extends TikkedoException
{
}
