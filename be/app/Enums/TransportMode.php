<?php

namespace App\Enums;

/** How a guest gets to the hotel, as recorded on the reservation card. */
enum TransportMode: string
{
    case Flight = 'Flight';
    case Bus = 'Bus';
    case Ferry = 'Ferry';
    case OwnCar = 'Own car';
    case HotelPickup = 'Hotel pickup';
    case Other = 'Other';
}
