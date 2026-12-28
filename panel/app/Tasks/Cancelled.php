<?php

namespace App\Tasks;

use RuntimeException;

/** Somebody asked to stop the task. */
class Cancelled extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Cancelled');
    }
}
