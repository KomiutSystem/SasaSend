<?php

namespace App\Enums;

enum LegStatus: string
{
    case Pending   = 'pending';
    case InTransit = 'in_transit';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    /** @return string[] */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Valid transitions FROM this status.
     * Returns the set of statuses this leg may move TO.
     *
     * @return LegStatus[]
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Pending   => [self::InTransit, self::Cancelled],
            self::InTransit => [self::Completed, self::Cancelled],
            self::Completed => [],  // terminal
            self::Cancelled => [],  // terminal
        };
    }

    /** Returns true when $to is a valid transition from this status. */
    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedTransitions(), strict: true);
    }
}
