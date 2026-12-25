<?php

namespace App\Support\Session;

use RuntimeException;

/**
 * A session write was refused: the row moved on under this request, or the
 * store stayed busy. Internal to the session store. The request middleware
 * turns it into a StoreUnavailable with the outcome the user needs to read.
 */
final class SessionNotSaved extends RuntimeException {}
