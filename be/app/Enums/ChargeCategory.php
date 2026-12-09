<?php

namespace App\Enums;

/** Category used to route a charge to a billing window. */
enum ChargeCategory: string
{
    case Room = 'Room';
    case FoodAndBeverage = 'Food & beverage';
    case Laundry = 'Laundry';
    case Parking = 'Parking';
    case Other = 'Other';

    /** Best guess at a category from a free-text description, for charges posted without one. */
    public static function fromDescription(string $description): self
    {
        $text = strtolower($description);

        return match (true) {
            (bool) preg_match('/restaurant|bar|room service|minibar|food|beverage|breakfast|lunch|dinner/', $text) => self::FoodAndBeverage,
            (bool) preg_match('/laundry|dry clean/', $text) => self::Laundry,
            (bool) preg_match('/parking|valet/', $text) => self::Parking,
            default => self::Other,
        };
    }
}
