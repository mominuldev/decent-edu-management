<?php

namespace App\Support\Fees;

use RuntimeException;

/**
 * A collection that cannot be built from the requested items — an amount above the outstanding
 * balance, or a fee belonging to another student. The counter screen turns this into a 422; the
 * payment webhook records it against the intent so the money shows up on the reconciliation list
 * instead of disappearing.
 */
class FeeCollectionException extends RuntimeException {}
