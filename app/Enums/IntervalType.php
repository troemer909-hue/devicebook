<?php

namespace App\Enums;

enum IntervalType: string
{
    case Time = 'time';
    case Counter = 'counter';
    case WhicheverFirst = 'whichever_first';

    public function usesTime(): bool
    {
        return $this !== self::Counter;
    }

    public function usesCounter(): bool
    {
        return $this !== self::Time;
    }
}
