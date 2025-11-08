import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Badge } from '@/components/ui/badge';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import {
    Plus,
    Trash2,
    Save,
    ArrowLeft,
    MessageSquare,
    Image,
    Video,
    FileText,
    Send,
    Package,
    Webhook,
    GripVertical,
    Edit2,
    Loader2
} from 'lucide-react';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import axios from 'axios';

interface ClonedAd {
    id: number;
    uuid: string;
    page_name: string;
    country: string;
    generated_copy: string;
    image_path: string | null;
    video_path: string | null;
}

interface FlowStep {
    id?: number;
    step_order: number;
    name: string;
    message_type: 'text' | 'image' | 'video' | 'document';
    message_content: string;
    media_url: string | null;
    action_type: 'none' | 'send_text' | 'send_cloned_product' | 'save_to_crm' | 'webhook';
    action_data: {
        cloned_ad_uuid?: string;
        webhook_url?: string;
    } | null;
    wait_for_response: boolean;
    timeout_seconds: number;
}

interface WhatsAppFlow {
    id: number;
    name: string;
    description: string;
    trigger_keyword: string | null;
    is_active: boolean;
    is_default: boolean;
    steps: FlowStep[];
}

interface Props {
    instance: {
        id: number;
        session_name: string;
    };
    flow: WhatsAppFlow;
    clonedAds: ClonedAd[];
}

const messageTypeIcons = {
    text: MessageSquare,
    image: Image,
    video: Video,
    document: FileText,
};

const actionTypeIcons = {
    none: Send,
    send_text: MessageSquare,
    send_cloned_product: Package,
    save_to_crm: FileText,
    webhook: Webhook,
};

export default function WhatsAppFlowEdit({ instance, flow: initialFlow, clonedAds }: Props) {
    const [flow, setFlow] = useState(initialFlow);
    const [editingStep, setEditingStep] = useState<FlowStep | null>(null);
    const [showStepDialog, setShowStepDialog] = useState(false);
    const [saving, setSaving] = useState(false);

    const { data, setData, put, processing } = useForm({
        name: flow.name,
        description: flow.description || '',
        trigger_keyword: flow.trigger_keyword || '',
        is_active: flow.is_active,
        is_default: flow.is_default,
    });

    const [stepForm, setStepForm] = useState<FlowStep>({
        step_order: 0,
        name: '',
        message_type: 'text',
        message_content: '',
        media_url: null,
        action_type: 'none',
        action_data: null,
        wait_for_response: true,
        timeout_seconds: 3600,
    });

    const handleUpdateFlow = (e: React.FormEvent) => {
        e.preventDefault();
        put(`/whatsapp/${instance.id}/flows/${flow.id}`);
    };

    const handleOpenStepDialog = (step?: FlowStep) => {
        if (step) {
            setEditingStep(step);
            setStepForm(step);
        } else {
            setEditingStep(null);
            setStepForm({
                step_order: flow.steps.length,
                name: '',
                message_type: 'text',
                message_content: '',
                media_url: null,
                action_type: 'none',
                action_data: null,
                wait_for_response: true,
                timeout_seconds: 3600,
            });
        }
        setShowStepDialog(true);
    };

    const handleSaveStep = async () => {
        setSaving(true);
        try {
            if (editingStep && editingStep.id) {
                // Update existing step
                const response = await axios.put(
                    `/whatsapp/${instance.id}/flows/${flow.id}/steps/${editingStep.id}`,
                    stepForm
                );
                setFlow({
                    ...flow,
                    steps: flow.steps.map(s => s.id === editingStep.id ? response.data.step : s)
                });
            } else {
                // Create new step
                const response = await axios.post(
                    `/whatsapp/${instance.id}/flows/${flow.id}/steps`,
                    stepForm
                );
                setFlow({
                    ...flow,
                    steps: [...flow.steps, response.data.step].sort((a, b) => a.step_order - b.step_order)
                });
            }
            setShowStepDialog(false);
        } catch (error) {
            console.error('Error saving step:', error);
            alert('Error al guardar el paso');
        } finally {
            setSaving(false);
        }
    };

    const handleDeleteStep = async (stepId: number) => {
        if (!confirm('¿Estás seguro de eliminar este paso?')) return;

        try {
            await axios.delete(`/whatsapp/${instance.id}/flows/${flow.id}/steps/${stepId}`);
            setFlow({
                ...flow,
                steps: flow.steps.filter(s => s.id !== stepId)
            });
        } catch (error) {
            console.error('Error deleting step:', error);
            alert('Error al eliminar el paso');
        }
    };

    return (
        <AppLayout>
            <Head title={`Editar Flujo - ${flow.name}`} />

            <div className="container mx-auto px-4 py-8 max-w-6xl">
                {/* Header */}
                <div className="mb-8">
                    <Button
                        variant="ghost"
                        onClick={() => router.visit(`/whatsapp/${instance.id}/flows`)}
                        className="mb-4"
                    >
                        <ArrowLeft className="h-4 w-4 mr-2" />
                        Volver a Flujos
                    </Button>

                    <h1 className="text-3xl font-bold text-gray-900">
                        Editar Flujo: {flow.name}
                    </h1>
                    <p className="text-gray-600 mt-1">
                        Configura los pasos de atención automatizada
                    </p>
                </div>

                <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    {/* Flow Settings */}
                    <div className="lg:col-span-1">
                        <Card>
                            <CardHeader>
                                <CardTitle>Configuración del Flujo</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <form onSubmit={handleUpdateFlow} className="space-y-4">
                                    <div>
                                        <Label htmlFor="name">Nombre del Flujo</Label>
                                        <Input
                                            id="name"
                                            value={data.name}
                                            onChange={e => setData('name', e.target.value)}
                                            required
                                        />
                                    </div>

                                    <div>
                                        <Label htmlFor="description">Descripción</Label>
                                        <Textarea
                                            id="description"
                                            value={data.description}
                                            onChange={e => setData('description', e.target.value)}
                                            rows={3}
                                        />
                                    </div>

                                    <div>
                                        <Label htmlFor="trigger_keyword">Palabra Clave de Activación</Label>
                                        <Input
                                            id="trigger_keyword"
                                            value={data.trigger_keyword}
                                            onChange={e => setData('trigger_keyword', e.target.value)}
                                            placeholder="Ej: HOLA"
                                        />
                                        <p className="text-xs text-gray-500 mt-1">
                                            Opcional: Activa este flujo con una palabra específica
                                        </p>
                                    </div>

                                    <div className="flex items-center gap-2">
                                        <input
                                            type="checkbox"
                                            id="is_active"
                                            checked={data.is_active}
                                            onChange={e => setData('is_active', e.target.checked)}
                                            className="rounded"
                                        />
                                        <Label htmlFor="is_active" className="cursor-pointer">
                                            Flujo Activo
                                        </Label>
                                    </div>

                                    <div className="flex items-center gap-2">
                                        <input
                                            type="checkbox"
                                            id="is_default"
                                            checked={data.is_default}
                                            onChange={e => setData('is_default', e.target.checked)}
                                            className="rounded"
                                        />
                                        <Label htmlFor="is_default" className="cursor-pointer">
                                            Flujo Predeterminado
                                        </Label>
                                    </div>

                                    <Button type="submit" disabled={processing} className="w-full">
                                        {processing ? (
                                            <Loader2 className="h-4 w-4 mr-2 animate-spin" />
                                        ) : (
                                            <Save className="h-4 w-4 mr-2" />
                                        )}
                                        Guardar Configuración
                                    </Button>
                                </form>
                            </CardContent>
                        </Card>
                    </div>

                    {/* Flow Steps */}
                    <div className="lg:col-span-2">
                        <Card>
                            <CardHeader>
                                <div className="flex justify-between items-center">
                                    <div>
                                        <CardTitle>Pasos del Flujo</CardTitle>
                                        <CardDescription>
                                            Define la secuencia de mensajes y acciones
                                        </CardDescription>
                                    </div>
                                    <Button onClick={() => handleOpenStepDialog()}>
                                        <Plus className="h-4 w-4 mr-2" />
                                        Agregar Paso
                                    </Button>
                                </div>
                            </CardHeader>
                            <CardContent>
                                {flow.steps.length === 0 ? (
                                    <div className="text-center py-12">
                                        <MessageSquare className="h-16 w-16 text-gray-400 mx-auto mb-4" />
                                        <h3 className="text-lg font-semibold text-gray-900 mb-2">
                                            No hay pasos creados
                                        </h3>
                                        <p className="text-gray-600 mb-4">
                                            Agrega el primer paso para comenzar el flujo
                                        </p>
                                        <Button onClick={() => handleOpenStepDialog()}>
                                            <Plus className="h-4 w-4 mr-2" />
                                            Crear Primer Paso
                                        </Button>
                                    </div>
                                ) : (
                                    <div className="space-y-3">
                                        {flow.steps.map((step, index) => {
                                            const MessageIcon = messageTypeIcons[step.message_type];
                                            const ActionIcon = actionTypeIcons[step.action_type];

                                            return (
                                                <div
                                                    key={step.id || index}
                                                    className="border rounded-lg p-4 hover:shadow-md transition-shadow"
                                                >
                                                    <div className="flex items-start gap-3">
                                                        <div className="flex flex-col items-center gap-1">
                                                            <GripVertical className="h-5 w-5 text-gray-400" />
                                                            <Badge variant="outline" className="text-xs">
                                                                {index + 1}
                                                            </Badge>
                                                        </div>

                                                        <div className="flex-1">
                                                            <div className="flex items-center gap-2 mb-2">
                                                                <MessageIcon className="h-4 w-4 text-blue-500" />
                                                                <h4 className="font-semibold">{step.name}</h4>
                                                                <Badge variant="outline" className="text-xs">
                                                                    {step.message_type}
                                                                </Badge>
                                                                {step.action_type !== 'none' && (
                                                                    <Badge variant="outline" className="text-xs bg-purple-50">
                                                                        <ActionIcon className="h-3 w-3 mr-1" />
                                                                        {step.action_type}
                                                                    </Badge>
                                                                )}
                                                            </div>

                                                            <p className="text-sm text-gray-600 line-clamp-2">
                                                                {step.message_content}
                                                            </p>

                                                            {step.action_type === 'send_cloned_product' && step.action_data?.cloned_ad_uuid && (
                                                                <div className="mt-2">
                                                                    <Badge className="bg-green-100 text-green-800 text-xs">
                                                                        <Package className="h-3 w-3 mr-1" />
                                                                        Producto Clonado Adjunto
                                                                    </Badge>
                                                                </div>
                                                            )}
                                                        </div>

                                                        <div className="flex gap-2">
                                                            <Button
                                                                size="sm"
                                                                variant="outline"
                                                                onClick={() => handleOpenStepDialog(step)}
                                                            >
                                                                <Edit2 className="h-4 w-4" />
                                                            </Button>
                                                            <Button
                                                                size="sm"
                                                                variant="outline"
                                                                onClick={() => step.id && handleDeleteStep(step.id)}
                                                                className="text-red-600 hover:text-red-700"
                                                            >
                                                                <Trash2 className="h-4 w-4" />
                                                            </Button>
                                                        </div>
                                                    </div>
                                                </div>
                                            );
                                        })}
                                    </div>
                                )}
                            </CardContent>
                        </Card>
                    </div>
                </div>

                {/* Step Edit Dialog */}
                <Dialog open={showStepDialog} onOpenChange={setShowStepDialog}>
                    <DialogContent className="max-w-2xl max-h-[90vh] overflow-y-auto">
                        <DialogHeader>
                            <DialogTitle>
                                {editingStep ? 'Editar Paso' : 'Nuevo Paso'}
                            </DialogTitle>
                            <DialogDescription>
                                Configura el mensaje y la acción de este paso
                            </DialogDescription>
                        </DialogHeader>

                        <div className="grid gap-4 py-4">
                            <div className="grid gap-2">
                                <Label htmlFor="step_name">Nombre del Paso</Label>
                                <Input
                                    id="step_name"
                                    value={stepForm.name}
                                    onChange={e => setStepForm({ ...stepForm, name: e.target.value })}
                                    placeholder="Ej: Mensaje de bienvenida"
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="message_type">Tipo de Mensaje</Label>
                                <Select
                                    value={stepForm.message_type}
                                    onValueChange={(value: any) => setStepForm({ ...stepForm, message_type: value })}
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="text">Texto</SelectItem>
                                        <SelectItem value="image">Imagen</SelectItem>
                                        <SelectItem value="video">Video</SelectItem>
                                        <SelectItem value="document">Documento</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="message_content">Contenido del Mensaje</Label>
                                <Textarea
                                    id="message_content"
                                    value={stepForm.message_content}
                                    onChange={e => setStepForm({ ...stepForm, message_content: e.target.value })}
                                    rows={4}
                                    placeholder="Escribe el mensaje que se enviará..."
                                />
                            </div>

                            {stepForm.message_type !== 'text' && (
                                <div className="grid gap-2">
                                    <Label htmlFor="media_url">URL del Medio</Label>
                                    <Input
                                        id="media_url"
                                        value={stepForm.media_url || ''}
                                        onChange={e => setStepForm({ ...stepForm, media_url: e.target.value })}
                                        placeholder="https://ejemplo.com/imagen.jpg"
                                    />
                                </div>
                            )}

                            <div className="grid gap-2">
                                <Label htmlFor="action_type">Acción Después del Mensaje</Label>
                                <Select
                                    value={stepForm.action_type}
                                    onValueChange={(value: any) => setStepForm({
                                        ...stepForm,
                                        action_type: value,
                                        action_data: value === 'none' ? null : {}
                                    })}
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="none">Ninguna</SelectItem>
                                        <SelectItem value="send_text">Enviar Texto</SelectItem>
                                        <SelectItem value="send_cloned_product">Enviar Producto Clonado</SelectItem>
                                        <SelectItem value="save_to_crm">Guardar en CRM</SelectItem>
                                        <SelectItem value="webhook">Llamar Webhook</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>

                            {stepForm.action_type === 'send_cloned_product' && (
                                <div className="grid gap-2">
                                    <Label htmlFor="cloned_ad">Seleccionar Producto Clonado</Label>
                                    <Select
                                        value={stepForm.action_data?.cloned_ad_uuid || ''}
                                        onValueChange={(value) => setStepForm({
                                            ...stepForm,
                                            action_data: { ...stepForm.action_data, cloned_ad_uuid: value }
                                        })}
                                    >
                                        <SelectTrigger>
                                            <SelectValue placeholder="Selecciona un producto" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {clonedAds.map(ad => (
                                                <SelectItem key={ad.uuid} value={ad.uuid}>
                                                    {ad.page_name} ({ad.country})
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <p className="text-xs text-gray-500">
                                        El producto seleccionado se enviará con su copy, imagen y video
                                    </p>
                                </div>
                            )}

                            {stepForm.action_type === 'webhook' && (
                                <div className="grid gap-2">
                                    <Label htmlFor="webhook_url">URL del Webhook</Label>
                                    <Input
                                        id="webhook_url"
                                        value={stepForm.action_data?.webhook_url || ''}
                                        onChange={e => setStepForm({
                                            ...stepForm,
                                            action_data: { ...stepForm.action_data, webhook_url: e.target.value }
                                        })}
                                        placeholder="https://api.ejemplo.com/webhook"
                                    />
                                </div>
                            )}
                        </div>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setShowStepDialog(false)}
                            >
                                Cancelar
                            </Button>
                            <Button onClick={handleSaveStep} disabled={saving}>
                                {saving && <Loader2 className="h-4 w-4 mr-2 animate-spin" />}
                                {editingStep ? 'Actualizar' : 'Crear'} Paso
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            </div>
        </AppLayout>
    );
}
