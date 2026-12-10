<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationLog extends Model
{
    protected $fillable = [
        'merchant_id',
        'customer_pass_id',
        'automation_id',
        'channel',
        'title',
        'message',
        'status',
        'response_payload',
        'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
        ];
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function pass(): BelongsTo
    {
        return $this->belongsTo(CustomerPass::class, 'customer_pass_id');
    }

    public function automation(): BelongsTo
    {
        return $this->belongsTo(Automation::class);
    }
}
