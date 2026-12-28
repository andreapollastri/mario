<?php

namespace App\Copies;

use App\MariaDb\EngineException;
use Throwable;

/** The new contents did not load, and the old ones are back. */
class ReplacementFailed extends EngineException
{
    public function __construct(string $message, Throwable $previous)
    {
        parent::__construct($message, 0, $previous);
    }
}
