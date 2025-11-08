<?php

namespace App\Http\Controllers;

use App\Models\ClonedAd;
use App\Models\WhatsAppFlow;
use App\Models\WhatsAppFlowStep;
use App\Models\WhatsAppInstance;
use Illuminate\Http\Request;
use Inertia\Inertia;

class WhatsAppFlowController extends Controller
{
    /**
     * Listar flujos de una instancia
     */
    public function index($instanceId)
    {
        $instance = WhatsAppInstance::where('id', $instanceId)
            ->where('user_id', auth()->id())
            ->firstOrFail();

        $flows = WhatsAppFlow::where('whatsapp_instance_id', $instanceId)
            ->with(['steps' => function ($query) {
                $query->orderBy('step_order');
            }])
            ->orderBy('created_at', 'desc')
            ->get();

        return Inertia::render('whatsapp/flows/index', [
            'instance' => $instance,
            'flows' => $flows,
        ]);
    }

    /**
     * Crear nuevo flujo
     */
    public function store(Request $request, $instanceId)
    {
        $instance = WhatsAppInstance::where('id', $instanceId)
            ->where('user_id', auth()->id())
            ->firstOrFail();

        $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'trigger_keyword' => 'nullable|string|max:255',
            'is_default' => 'boolean',
        ]);

        // Si se marca como predeterminado, desmarcar otros flujos predeterminados
        if ($request->is_default) {
            WhatsAppFlow::where('whatsapp_instance_id', $instanceId)
                ->update(['is_default' => false]);
        }

        $flow = WhatsAppFlow::create([
            'whatsapp_instance_id' => $instanceId,
            'name' => $request->name,
            'description' => $request->description,
            'trigger_keyword' => $request->trigger_keyword,
            'is_default' => $request->is_default ?? false,
            'is_active' => true,
        ]);

        return redirect()->route('whatsapp.flows.edit', [$instanceId, $flow->id])
            ->with('success', 'Flujo creado exitosamente');
    }

    /**
     * Editar flujo
     */
    public function edit($instanceId, $flowId)
    {
        $instance = WhatsAppInstance::where('id', $instanceId)
            ->where('user_id', auth()->id())
            ->firstOrFail();

        $flow = WhatsAppFlow::where('id', $flowId)
            ->where('whatsapp_instance_id', $instanceId)
            ->with(['steps' => function ($query) {
                $query->orderBy('step_order');
            }])
            ->firstOrFail();

        // Obtener productos clonados del usuario para selección
        $clonedAds = ClonedAd::where('user_id', auth()->id())
            ->select('id', 'uuid', 'page_name', 'country', 'generated_copy', 'image_path', 'video_path')
            ->orderBy('created_at', 'desc')
            ->get();

        return Inertia::render('whatsapp/flows/edit', [
            'instance' => $instance,
            'flow' => $flow,
            'clonedAds' => $clonedAds,
        ]);
    }

    /**
     * Actualizar flujo
     */
    public function update(Request $request, $instanceId, $flowId)
    {
        $flow = WhatsAppFlow::where('id', $flowId)
            ->whereHas('instance', function ($query) {
                $query->where('user_id', auth()->id());
            })
            ->firstOrFail();

        $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'trigger_keyword' => 'nullable|string|max:255',
            'is_active' => 'boolean',
            'is_default' => 'boolean',
        ]);

        // Si se marca como predeterminado, desmarcar otros flujos predeterminados
        if ($request->is_default && !$flow->is_default) {
            WhatsAppFlow::where('whatsapp_instance_id', $instanceId)
                ->where('id', '!=', $flowId)
                ->update(['is_default' => false]);
        }

        $flow->update([
            'name' => $request->name,
            'description' => $request->description,
            'trigger_keyword' => $request->trigger_keyword,
            'is_active' => $request->is_active ?? $flow->is_active,
            'is_default' => $request->is_default ?? $flow->is_default,
        ]);

        return back()->with('success', 'Flujo actualizado exitosamente');
    }

    /**
     * Eliminar flujo
     */
    public function destroy($instanceId, $flowId)
    {
        $flow = WhatsAppFlow::where('id', $flowId)
            ->whereHas('instance', function ($query) {
                $query->where('user_id', auth()->id());
            })
            ->firstOrFail();

        $flow->delete();

        return redirect()->route('whatsapp.flows.index', $instanceId)
            ->with('success', 'Flujo eliminado exitosamente');
    }

    /**
     * Agregar paso al flujo
     */
    public function addStep(Request $request, $instanceId, $flowId)
    {
        $flow = WhatsAppFlow::where('id', $flowId)
            ->whereHas('instance', function ($query) {
                $query->where('user_id', auth()->id());
            })
            ->firstOrFail();

        $request->validate([
            'name' => 'required|string|max:255',
            'message_type' => 'required|in:text,image,video,document',
            'message_content' => 'required|string',
            'media_url' => 'nullable|string',
            'action_type' => 'required|in:none,send_text,send_cloned_product,save_to_crm,webhook',
            'action_data' => 'nullable|array',
            'wait_for_response' => 'boolean',
            'timeout_seconds' => 'nullable|integer|min:30|max:86400',
        ]);

        // Obtener el último step_order
        $lastStep = WhatsAppFlowStep::where('whatsapp_flow_id', $flowId)
            ->orderBy('step_order', 'desc')
            ->first();

        $stepOrder = $lastStep ? $lastStep->step_order + 1 : 0;

        $step = WhatsAppFlowStep::create([
            'whatsapp_flow_id' => $flowId,
            'step_order' => $stepOrder,
            'name' => $request->name,
            'message_type' => $request->message_type,
            'message_content' => $request->message_content,
            'media_url' => $request->media_url,
            'action_type' => $request->action_type,
            'action_data' => $request->action_data,
            'wait_for_response' => $request->wait_for_response ?? true,
            'timeout_seconds' => $request->timeout_seconds ?? 3600,
        ]);

        return response()->json([
            'success' => true,
            'step' => $step,
        ]);
    }

    /**
     * Actualizar paso
     */
    public function updateStep(Request $request, $instanceId, $flowId, $stepId)
    {
        $step = WhatsAppFlowStep::where('id', $stepId)
            ->whereHas('flow.instance', function ($query) {
                $query->where('user_id', auth()->id());
            })
            ->firstOrFail();

        $request->validate([
            'name' => 'required|string|max:255',
            'message_type' => 'required|in:text,image,video,document',
            'message_content' => 'required|string',
            'media_url' => 'nullable|string',
            'action_type' => 'required|in:none,send_text,send_cloned_product,save_to_crm,webhook',
            'action_data' => 'nullable|array',
            'wait_for_response' => 'boolean',
            'timeout_seconds' => 'nullable|integer|min:30|max:86400',
        ]);

        $step->update([
            'name' => $request->name,
            'message_type' => $request->message_type,
            'message_content' => $request->message_content,
            'media_url' => $request->media_url,
            'action_type' => $request->action_type,
            'action_data' => $request->action_data,
            'wait_for_response' => $request->wait_for_response ?? $step->wait_for_response,
            'timeout_seconds' => $request->timeout_seconds ?? $step->timeout_seconds,
        ]);

        return response()->json([
            'success' => true,
            'step' => $step,
        ]);
    }

    /**
     * Eliminar paso
     */
    public function deleteStep($instanceId, $flowId, $stepId)
    {
        $step = WhatsAppFlowStep::where('id', $stepId)
            ->whereHas('flow.instance', function ($query) {
                $query->where('user_id', auth()->id());
            })
            ->firstOrFail();

        $stepOrder = $step->step_order;
        $step->delete();

        // Reordenar los pasos restantes
        WhatsAppFlowStep::where('whatsapp_flow_id', $flowId)
            ->where('step_order', '>', $stepOrder)
            ->decrement('step_order');

        return response()->json([
            'success' => true,
        ]);
    }

    /**
     * Reordenar pasos
     */
    public function reorderSteps(Request $request, $instanceId, $flowId)
    {
        $request->validate([
            'steps' => 'required|array',
            'steps.*.id' => 'required|exists:whatsapp_flow_steps,id',
            'steps.*.step_order' => 'required|integer|min:0',
        ]);

        foreach ($request->steps as $stepData) {
            WhatsAppFlowStep::where('id', $stepData['id'])
                ->whereHas('flow.instance', function ($query) {
                    $query->where('user_id', auth()->id());
                })
                ->update(['step_order' => $stepData['step_order']]);
        }

        return response()->json([
            'success' => true,
        ]);
    }

    /**
     * Ver conversaciones del flujo
     */
    public function conversations($instanceId, $flowId)
    {
        $flow = WhatsAppFlow::where('id', $flowId)
            ->whereHas('instance', function ($query) {
                $query->where('user_id', auth()->id());
            })
            ->with(['conversations' => function ($query) {
                $query->orderBy('last_interaction', 'desc');
            }])
            ->firstOrFail();

        return Inertia::render('whatsapp/flows/conversations', [
            'flow' => $flow,
            'conversations' => $flow->conversations,
        ]);
    }
}
