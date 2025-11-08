<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WhatsAppConversation extends Model
{
    protected $table = 'whatsapp_conversations';

    protected $fillable = [
        'whatsapp_flow_id',
        'phone_number',
        'contact_name',
        'current_step_order',
        'data',
        'status',
        'last_interaction',
    ];

    protected $casts = [
        'data' => 'array',
        'current_step_order' => 'integer',
        'last_interaction' => 'datetime',
    ];

    // Relaciones
    public function flow()
    {
        return $this->belongsTo(WhatsAppFlow::class, 'whatsapp_flow_id');
    }

    // Scopes
    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }
}
