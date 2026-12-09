<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Written front office guidance, such as the check-in or deposit policy. */
#[Fillable(['name', 'category', 'summary', 'owner', 'status'])]
class HotelPolicy extends Model {}
