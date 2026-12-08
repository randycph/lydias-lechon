<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditEvent extends Model
{
    protected $table = 'audit_events';
    protected $guarded = [];
    public $timestamps = false;

    public function sessionOwner()
    {
        return $this->belongsTo(User::class, 'session_owner_id');
    }
}
