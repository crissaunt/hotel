<?php

namespace App\Enums;

/** How a charge's default amount is counted on a stay: once, or multiplied by rooms or guests and nights. */
enum ChargePricingBasis: string
{
    case OneTime = 'One time';
    case PerRoomNight = 'Per room / night';
    case PerPersonNight = 'Per person / night';
    case Included = 'Included';
}
