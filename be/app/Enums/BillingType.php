<?php

namespace App\Enums;

/** Who pays the bill. */
enum BillingType: string
{
    case Guest = 'Guest';
    case Company = 'Company';
    case ThirdParty = 'Third party';
}
