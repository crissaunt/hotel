<?php

namespace App\Enums;

/** Board basis of a rate: which meals the room price includes. Codes follow the OpenTravel meal plan list. */
enum MealPlan: string
{
    case RoomOnly = 'RO';
    case BedAndBreakfast = 'BB';
    case HalfBoard = 'HB';
    case FullBoard = 'FB';
    case AllInclusive = 'AI';

    public function label(): string
    {
        return match ($this) {
            self::RoomOnly => 'Room only',
            self::BedAndBreakfast => 'Bed & breakfast',
            self::HalfBoard => 'Half board',
            self::FullBoard => 'Full board',
            self::AllInclusive => 'All-inclusive',
        };
    }

    /**
     * The usual meals for this plan. A rate plan may override them (some hotels sell half board as breakfast + lunch).
     *
     * @return list<string>
     */
    public function defaultMeals(): array
    {
        return match ($this) {
            self::RoomOnly => [],
            self::BedAndBreakfast => ['Breakfast'],
            self::HalfBoard => ['Breakfast', 'Dinner'],
            self::FullBoard, self::AllInclusive => ['Breakfast', 'Lunch', 'Dinner'],
        };
    }
}
