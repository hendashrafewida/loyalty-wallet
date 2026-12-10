<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AppleDeviceRegistration extends Model
{
    protected $fillable = [
        'customer_pass_id',
        'device_library_identifier',
        'push_token',
        'pass_type_identifier',
        'serial_number',
    ];

    public function pass(): BelongsTo
    {
        return $this->belongsTo(CustomerPass::class, 'customer_pass_id');
    }
}
