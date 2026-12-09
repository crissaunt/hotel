<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['night_audit_run_id', 'reservation_id', 'confirmation_number', 'guest_name'])]
class NightAuditNoShow extends Model {}
