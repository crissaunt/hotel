<?php

namespace App\Enums;

/** Billing window: A is the guest's bill, B the company's or third party's. */
enum FolioWindow: string
{
    case Guest = 'A';
    case Company = 'B';
}
