<?php

namespace App\Enums;

/** The guest types printed on the individual reservation card. */
enum GuestType: string
{
    case Fit = 'FIT';
    case CorporateAccount = 'Corporate account';
    case AirlineCrew = 'Airline crew';
    case SarilingAtin = 'Sariling Atin';
    case TravelAgencyAccount = 'Travel agency account';
    case Balikbayan = 'Balikbayan';
}
