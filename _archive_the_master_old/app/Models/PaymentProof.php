<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentProof extends Model
{
    protected $fillable = [
        'payment_id',
        'submitted_by',
        'disk',
        'path',
        'mime_type',
        'size_bytes',
        'checksum',
    ];

    public function payment()
    {
        return $this->belongsTo(Payment::class);
    }

    public function submittedBy()
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }
}
