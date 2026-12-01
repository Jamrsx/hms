<?php

namespace App\Exceptions;

use App\Models\User;
use Illuminate\Contracts\Debug\ShouldntReport;
use RuntimeException;

/**
 * A time in / time out was refused. Rendered in bootstrap/app.php as a redirect back with a `shift` error.
 */
class ShiftException extends RuntimeException implements ShouldntReport
{
    public static function alreadyOnShift(User $worker): self
    {
        return new self("{$worker->name} is already timed in.");
    }

    public static function notOnShift(User $worker): self
    {
        return new self("{$worker->name} is not timed in.");
    }

    public static function cannotWork(User $worker): self
    {
        return new self("{$worker->name} cannot be timed in: only active supervisors and housekeepers work shifts.");
    }

    public static function roomInProgress(string $roomNumber): self
    {
        return new self("Finish or hand off room {$roomNumber} first.");
    }
}
