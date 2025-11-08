<?php

namespace App\Http\Controllers;

use App\Models\WhatsAppInstance;
use App\Services\VenomService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class WhatsAppController extends Controller
{
    protected $venomService;

    public function __construct(VenomService $venomService)
    {
        $this->venomService = $venomService;
    }

    /**
     * Mostrar lista de instancias de WhatsApp
     */
    public function index()
    {
        $user = auth()->user();

        $instances = WhatsAppInstance::where('user_id', $user->id)
            ->with(['flows' => function ($query) {
                $query->where('is_active', true);
            }])
            ->orderBy('created_at', 'desc')
            ->get();

        return Inertia::render('whatsapp/index', [
            'instances' => $instances,
        ]);
    }

    /**
     * Crear nueva instancia
     */
    public function store(Request $request)
    {
        $request->validate([
            'session_name' => 'required|string|max:255|unique:whatsapp_instances,session_name',
        ]);

        $user = auth()->user();

        // Crear instancia en BD
        $instance = WhatsAppInstance::create([
            'user_id' => $user->id,
            'session_name' => $request->session_name,
            'status' => 'inactive',
        ]);

        // Crear instancia en el servicio Venom
        $result = $this->venomService->createInstance($user->id, $request->session_name);

        if (!$result['success']) {
            $instance->update(['status' => 'error']);

            return back()->with('error', 'Error creando instancia: ' . $result['error']);
        }

        return redirect()->route('whatsapp.show', $instance->id)
            ->with('success', 'Instancia creada exitosamente. Por favor escanea el código QR.');
    }

    /**
     * Mostrar detalle de instancia con QR
     */
    public function show($id)
    {
        $instance = WhatsAppInstance::where('id', $id)
            ->where('user_id', auth()->id())
            ->with('flows.steps')
            ->firstOrFail();

        return Inertia::render('whatsapp/show', [
            'instance' => $instance,
        ]);
    }

    /**
     * Obtener QR code (AJAX)
     */
    public function getQR($id)
    {
        $instance = WhatsAppInstance::where('id', $id)
            ->where('user_id', auth()->id())
            ->firstOrFail();

        $qrCode = $this->venomService->getQRCode(auth()->id(), $instance->session_name);

        return response()->json([
            'qr_code' => $qrCode,
            'status' => $instance->status,
        ]);
    }

    /**
     * Verificar estado de la instancia (AJAX)
     */
    public function getStatus($id)
    {
        $instance = WhatsAppInstance::where('id', $id)
            ->where('user_id', auth()->id())
            ->firstOrFail();

        $status = $this->venomService->getInstanceStatus(auth()->id(), $instance->session_name);

        // Actualizar estado en BD si es diferente
        if (isset($status['connected'])) {
            $newStatus = $status['connected'] ? 'connected' : 'disconnected';
            if ($instance->status !== $newStatus) {
                $instance->update([
                    'status' => $newStatus,
                    'last_seen' => now(),
                ]);
            }
        }

        return response()->json([
            'status' => $instance->status,
            'connected' => $status['connected'] ?? false,
        ]);
    }

    /**
     * Desconectar instancia
     */
    public function disconnect($id)
    {
        $instance = WhatsAppInstance::where('id', $id)
            ->where('user_id', auth()->id())
            ->firstOrFail();

        $result = $this->venomService->disconnectInstance(auth()->id(), $instance->session_name);

        if ($result) {
            $instance->update([
                'status' => 'disconnected',
                'qr_code' => null,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Instancia desconectada exitosamente',
            ]);
        }

        return response()->json([
            'success' => false,
            'error' => 'Error desconectando instancia',
        ], 500);
    }

    /**
     * Eliminar instancia
     */
    public function destroy($id)
    {
        $instance = WhatsAppInstance::where('id', $id)
            ->where('user_id', auth()->id())
            ->firstOrFail();

        // Desconectar primero
        $this->venomService->disconnectInstance(auth()->id(), $instance->session_name);

        // Eliminar de BD
        $instance->delete();

        return redirect()->route('whatsapp.index')
            ->with('success', 'Instancia eliminada exitosamente');
    }

    /**
     * Reintentar conexión
     */
    public function reconnect($id)
    {
        $instance = WhatsAppInstance::where('id', $id)
            ->where('user_id', auth()->id())
            ->firstOrFail();

        // Resetear estado
        $instance->update([
            'status' => 'inactive',
            'qr_code' => null,
        ]);

        // Reintentar crear instancia en Venom
        $result = $this->venomService->createInstance(auth()->id(), $instance->session_name);

        if (!$result['success']) {
            return response()->json([
                'success' => false,
                'error' => $result['error']
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'Reintentando conexión...'
        ]);
    }

    /**
     * Enviar mensaje de prueba
     */
    public function sendTest(Request $request, $id)
    {
        $request->validate([
            'phone_number' => 'required|string',
            'message' => 'required|string',
        ]);

        $instance = WhatsAppInstance::where('id', $id)
            ->where('user_id', auth()->id())
            ->firstOrFail();

        $result = $this->venomService->sendTestMessage(
            auth()->id(),
            $instance->session_name,
            $request->phone_number,
            $request->message
        );

        return response()->json($result);
    }
}
