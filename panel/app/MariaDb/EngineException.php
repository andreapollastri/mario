<?php

namespace App\MariaDb;

use RuntimeException;

/**
 * The database server refused something, or could not be reached: the message is for people.
 */
class EngineException extends RuntimeException {}
