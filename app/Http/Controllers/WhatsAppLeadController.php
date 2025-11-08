<?php

namespace App\Http\Controllers;

use App\Models\WhatsAppMessage;
use App\Models\WhatsAppInstance;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;

class WhatsAppLeadController extends Controller
{
    /**
     * Mostrar todos los leads (conversaciones agrupadas por teléfono)
     */
    public function index(Request $request)
    {
        $instanceId = $request->query('instance_id');

        // Obtener instancias del usuario
        $instances = WhatsAppInstance::where('user_id', auth()->id())
            ->where('status', 'connected')
            ->get();

        // Query base
        $query = WhatsAppMessage::query()
            ->join('whatsapp_instances', 'whatsapp_messages.whatsapp_instance_id', '=', 'whatsapp_instances.id')
            ->where('whatsapp_instances.user_id', auth()->id());

        // Filtrar por instancia si se especifica
        if ($instanceId) {
            $query->where('whatsapp_messages.whatsapp_instance_id', $instanceId);
        }

        // Agrupar por teléfono y obtener el último mensaje
        $leads = $query
            ->select([
                'whatsapp_messages.phone_number',
                'whatsapp_messages.contact_name',
                'whatsapp_messages.whatsapp_instance_id',
                DB::raw('MAX(whatsapp_messages.created_at) as last_message_at'),
                DB::raw('COUNT(*) as total_messages'),
                DB::raw('SUM(CASE WHEN whatsapp_messages.is_read = 0 AND whatsapp_messages.direction = "incoming" THEN 1 ELSE 0 END) as unread_count'),
                DB::raw('(SELECT content FROM whatsapp_messages wm
                         WHERE wm.phone_number = whatsapp_messages.phone_number
                         AND wm.whatsapp_instance_id = whatsapp_messages.whatsapp_instance_id
                         ORDER BY wm.created_at DESC LIMIT 1) as last_message'),
            ])
            ->groupBy('whatsapp_messages.phone_number', 'whatsapp_messages.contact_name', 'whatsapp_messages.whatsapp_instance_id')
            ->orderBy('last_message_at', 'desc')
            ->paginate(20);

        return Inertia::render('whatsapp/leads/index', [
            'leads' => $leads,
            'instances' => $instances,
            'currentInstanceId' => $instanceId,
        ]);
    }

    /**
     * Mostrar chat con un lead específico
     */
    public function show(Request $request, $instanceId, $phoneNumber)
    {
        $instance = WhatsAppInstance::where('id', $instanceId)
            ->where('user_id', auth()->id())
            ->firstOrFail();

        // Obtener todos los mensajes con este número
        $messages = WhatsAppMessage::where('whatsapp_instance_id', $instanceId)
            ->where('phone_number', $phoneNumber)
            ->orderBy('created_at', 'asc')
            ->get();

        // Marcar mensajes como leídos
        WhatsAppMessage::where('whatsapp_instance_id', $instanceId)
            ->where('phone_number', $phoneNumber)
            ->where('direction', 'incoming')
            ->where('is_read', false)
            ->update(['is_read' => true]);

        // Obtener nombre del contacto
        $contactName = WhatsAppMessage::where('whatsapp_instance_id', $instanceId)
            ->where('phone_number', $phoneNumber)
            ->whereNotNull('contact_name')
            ->value('contact_name') ?? $phoneNumber;

        return Inertia::render('whatsapp/leads/show', [
            'instance' => $instance,
            'phoneNumber' => $phoneNumber,
            'contactName' => $contactName,
            'messages' => $messages,
        ]);
    }

    /**
     * Enviar mensaje a un lead
     */
    public function sendMessage(Request $request, $instanceId, $phoneNumber)
    {
        $request->validate([
            'message' => 'required|string',
        ]);

        $instance = WhatsAppInstance::where('id', $instanceId)
            ->where('user_id', auth()->id())
            ->firstOrFail();

        try {
            // Enviar mensaje a través del servicio de WhatsApp
            $venomService = app(\App\Services\VenomService::class);
            $result = $venomService->sendTestMessage(
                auth()->id(),
                $instance->session_name,
                $phoneNumber,
                $request->message
            );

            if ($result['success']) {
                // Guardar mensaje en BD
                WhatsAppMessage::create([
                    'whatsapp_instance_id' => $instanceId,
                    'phone_number' => $phoneNumber,
                    'direction' => 'outgoing',
                    'type' => 'text',
                    'content' => $request->message,
                    'message_id' => 'out_' . uniqid(),
                    'is_read' => true,
                ]);

                return response()->json([
                    'success' => true,
                    'message' => 'Mensaje enviado',
                ]);
            }

            return response()->json([
                'success' => false,
                'error' => $result['error'] ?? 'Error desconocido',
            ], 500);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Obtener mensajes nuevos (para polling)
     */
    public function getNewMessages(Request $request, $instanceId, $phoneNumber)
    {
        $lastMessageId = $request->query('last_message_id');

        $query = WhatsAppMessage::where('whatsapp_instance_id', $instanceId)
            ->where('phone_number', $phoneNumber)
            ->orderBy('created_at', 'asc');

        if ($lastMessageId) {
            $query->where('id', '>', $lastMessageId);
        }

        $messages = $query->get();

        // Marcar como leídos los mensajes entrantes
        WhatsAppMessage::where('whatsapp_instance_id', $instanceId)
            ->where('phone_number', $phoneNumber)
            ->where('direction', 'incoming')
            ->where('is_read', false)
            ->update(['is_read' => true]);

        return response()->json([
            'messages' => $messages,
        ]);
    }
}
