<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;

class InvoiceStatusEvent extends Model
{
    use BelongsToStore;

    public $timestamps = false;

    protected $fillable = ['store_id', 'invoice_id', 'from_status', 'to_status', 'actor_id', 'reason', 'created_at'];
}
