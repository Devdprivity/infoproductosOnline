<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WhatsAppFlow extends Model
{
    protected $table = 'whatsapp_flows';

    protected $fillable = [
        'whatsapp_instance_id',
        'name',
        'description',
        'trigger_keyword',
        'is_active',
        'is_default',
        'settings',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_default' => 'boolean',
        'settings' => 'array',
    ];

    // Relaciones
    public function instance()
    {
        return $this->belongsTo(WhatsAppInstance::class, 'whatsapp_instance_id');
    }

    public function steps()
    {
        return $this->hasMany(WhatsAppFlowStep::class, 'whatsapp_flow_id')->orderBy('step_order');
    }

    public function conversations()
    {
        return $this->hasMany(WhatsAppConversation::class, 'whatsapp_flow_id');
    }

    public function activeConversations()
    {
        return $this->hasMany(WhatsAppConversation::class, 'whatsapp_flow_id')->where('status', 'active');
    }

    // Scopes
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
