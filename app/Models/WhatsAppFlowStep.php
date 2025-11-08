<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WhatsAppFlowStep extends Model
{
    protected $table = 'whatsapp_flow_steps';

    protected $fillable = [
        'whatsapp_flow_id',
        'step_order',
        'name',
        'message_type',
        'message_content',
        'media_url',
        'action_type',
        'action_data',
        'wait_for_response',
        'timeout_seconds',
    ];

    protected $casts = [
        'action_data' => 'array',
        'wait_for_response' => 'boolean',
        'timeout_seconds' => 'integer',
        'step_order' => 'integer',
    ];

    // Relaciones
    public function flow()
    {
        return $this->belongsTo(WhatsAppFlow::class, 'whatsapp_flow_id');
    }
}
