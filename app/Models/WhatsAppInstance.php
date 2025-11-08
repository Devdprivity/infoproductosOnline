<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WhatsAppInstance extends Model
{
    protected $table = 'whatsapp_instances';

    protected $fillable = [
        'user_id',
        'session_name',
        'phone_number',
        'status',
        'qr_code',
        'last_seen',
        'is_active',
    ];

    protected $casts = [
        'last_seen' => 'datetime',
        'is_active' => 'boolean',
    ];

    protected $hidden = [
        'qr_code',
    ];

    // Relaciones
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function flows()
    {
        return $this->hasMany(WhatsAppFlow::class, 'whatsapp_instance_id');
    }

    public function activeFlows()
    {
        return $this->hasMany(WhatsAppFlow::class, 'whatsapp_instance_id')->where('is_active', true);
    }

    // Scopes
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeConnected($query)
    {
        return $query->where('status', 'connected');
    }
}
