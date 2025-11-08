import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Badge } from '@/components/ui/badge';
import AppLayout from '@/layouts/app-layout';
import {
    Plus,
    Trash2,
    Edit2,
    ArrowLeft,
    Workflow,
    MessageSquare,
    ToggleLeft,
    ToggleRight,
    Star,
    MessageCircle,
    Loader2
} from 'lucide-react';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';

interface WhatsAppFlow {
    id: number;
    name: string;
    description: string | null;
    trigger_keyword: string | null;
    is_active: boolean;
    is_default: boolean;
    created_at: string;
    steps: Array<{
        id: number;
        name: string;
    }>;
}

interface Props {
    instance: {
        id: number;
        session_name: string;
        status: string;
    };
    flows: WhatsAppFlow[];
}

export default function WhatsAppFlowsIndex({ instance, flows }: Props) {
    const [openDialog, setOpenDialog] = useState(false);
    const [formData, setFormData] = useState({
        name: '',
        description: '',
        trigger_keyword: '',
        is_default: false,
    });
    const [isCreating, setIsCreating] = useState(false);

    const handleCreateFlow = (e: React.FormEvent) => {
        e.preventDefault();
        setIsCreating(true);

        router.post(`/whatsapp/${instance.id}/flows`, formData, {
            onSuccess: () => {
                setOpenDialog(false);
                setFormData({
                    name: '',
                    description: '',
                    trigger_keyword: '',
                    is_default: false,
                });
            },
            onFinish: () => setIsCreating(false),
        });
    };

    const handleDeleteFlow = (flowId: number) => {
        if (confirm('¿Estás seguro de eliminar este flujo? Se perderán todos los pasos asociados.')) {
            router.delete(`/whatsapp/${instance.id}/flows/${flowId}`);
        }
    };

    return (
        <AppLayout>
            <Head title={`Flujos - ${instance.session_name}`} />

            <div className="container mx-auto px-4 py-8 max-w-7xl">
                {/* Header */}
                <div className="mb-8">
                    <Button
                        variant="ghost"
                        onClick={() => router.visit('/whatsapp')}
                        className="mb-4"
                    >
                        <ArrowLeft className="h-4 w-4 mr-2" />
                        Volver a Instancias
                    </Button>

                    <div className="flex justify-between items-center">
                        <div>
                            <h1 className="text-3xl font-bold text-gray-900">
                                Flujos de Atención
                            </h1>
                            <p className="text-gray-600 mt-1">
                                Instancia: <strong>{instance.session_name}</strong>
                            </p>
                        </div>

                        <Dialog open={openDialog} onOpenChange={setOpenDialog}>
                            <DialogTrigger asChild>
                                <Button>
                                    <Plus className="h-4 w-4 mr-2" />
                                    Nuevo Flujo
                                </Button>
                            </DialogTrigger>
                            <DialogContent>
                                <DialogHeader>
                                    <DialogTitle>Crear Nuevo Flujo</DialogTitle>
                                    <DialogDescription>
                                        Define un nuevo flujo de atención automatizada
                                    </DialogDescription>
                                </DialogHeader>
                                <form onSubmit={handleCreateFlow}>
                                    <div className="grid gap-4 py-4">
                                        <div className="grid gap-2">
                                            <Label htmlFor="name">Nombre del Flujo</Label>
                                            <Input
                                                id="name"
                                                placeholder="Ej: Atención de Ventas"
                                                value={formData.name}
                                                onChange={(e) => setFormData({ ...formData, name: e.target.value })}
                                                required
                                            />
                                        </div>

                                        <div className="grid gap-2">
                                            <Label htmlFor="description">Descripción</Label>
                                            <Textarea
                                                id="description"
                                                placeholder="Describe el propósito de este flujo..."
                                                value={formData.description}
                                                onChange={(e) => setFormData({ ...formData, description: e.target.value })}
                                                rows={3}
                                            />
                                        </div>

                                        <div className="grid gap-2">
                                            <Label htmlFor="trigger_keyword">Palabra Clave (Opcional)</Label>
                                            <Input
                                                id="trigger_keyword"
                                                placeholder="Ej: VENTAS"
                                                value={formData.trigger_keyword}
                                                onChange={(e) => setFormData({ ...formData, trigger_keyword: e.target.value })}
                                            />
                                            <p className="text-xs text-gray-500">
                                                Activa este flujo cuando un usuario envíe esta palabra
                                            </p>
                                        </div>

                                        <div className="flex items-center gap-2">
                                            <input
                                                type="checkbox"
                                                id="is_default"
                                                checked={formData.is_default}
                                                onChange={(e) => setFormData({ ...formData, is_default: e.target.checked })}
                                                className="rounded"
                                            />
                                            <Label htmlFor="is_default" className="cursor-pointer">
                                                Establecer como flujo predeterminado
                                            </Label>
                                        </div>
                                    </div>
                                    <DialogFooter>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={() => setOpenDialog(false)}
                                        >
                                            Cancelar
                                        </Button>
                                        <Button type="submit" disabled={isCreating}>
                                            {isCreating && <Loader2 className="h-4 w-4 mr-2 animate-spin" />}
                                            Crear Flujo
                                        </Button>
                                    </DialogFooter>
                                </form>
                            </DialogContent>
                        </Dialog>
                    </div>
                </div>

                {/* Flows List */}
                {flows.length === 0 ? (
                    <Card>
                        <CardContent className="flex flex-col items-center justify-center py-12">
                            <Workflow className="h-16 w-16 text-gray-400 mb-4" />
                            <h3 className="text-xl font-semibold text-gray-900 mb-2">
                                No hay flujos creados
                            </h3>
                            <p className="text-gray-600 text-center mb-4">
                                Crea tu primer flujo de atención automatizada para WhatsApp
                            </p>
                            <Button onClick={() => setOpenDialog(true)}>
                                <Plus className="h-4 w-4 mr-2" />
                                Crear Primer Flujo
                            </Button>
                        </CardContent>
                    </Card>
                ) : (
                    <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                        {flows.map((flow) => (
                            <Card key={flow.id} className="hover:shadow-lg transition-shadow">
                                <CardHeader>
                                    <div className="flex justify-between items-start">
                                        <div className="flex-1">
                                            <div className="flex items-center gap-2 mb-1">
                                                <CardTitle className="text-lg flex items-center gap-2">
                                                    <Workflow className="h-5 w-5" />
                                                    {flow.name}
                                                </CardTitle>
                                                {flow.is_default && (
                                                    <Star className="h-4 w-4 fill-yellow-400 text-yellow-400" />
                                                )}
                                            </div>
                                            <CardDescription className="line-clamp-2">
                                                {flow.description || 'Sin descripción'}
                                            </CardDescription>
                                        </div>
                                    </div>
                                </CardHeader>
                                <CardContent>
                                    <div className="space-y-3">
                                        {/* Badges */}
                                        <div className="flex flex-wrap gap-2">
                                            <Badge
                                                variant="outline"
                                                className={flow.is_active ? 'bg-green-50 text-green-700' : 'bg-gray-50 text-gray-700'}
                                            >
                                                {flow.is_active ? (
                                                    <>
                                                        <ToggleRight className="h-3 w-3 mr-1" />
                                                        Activo
                                                    </>
                                                ) : (
                                                    <>
                                                        <ToggleLeft className="h-3 w-3 mr-1" />
                                                        Inactivo
                                                    </>
                                                )}
                                            </Badge>

                                            {flow.trigger_keyword && (
                                                <Badge variant="outline" className="bg-blue-50 text-blue-700">
                                                    <MessageSquare className="h-3 w-3 mr-1" />
                                                    {flow.trigger_keyword}
                                                </Badge>
                                            )}
                                        </div>

                                        {/* Stats */}
                                        <div className="text-sm text-gray-600">
                                            <span className="font-medium">{flow.steps.length}</span> paso(s) configurado(s)
                                        </div>

                                        {/* Actions */}
                                        <div className="flex gap-2 pt-2">
                                            <Button
                                                asChild
                                                size="sm"
                                                variant="outline"
                                                className="flex-1"
                                            >
                                                <Link href={`/whatsapp/${instance.id}/flows/${flow.id}/edit`}>
                                                    <Edit2 className="h-4 w-4 mr-1" />
                                                    Editar
                                                </Link>
                                            </Button>
                                            {/* TODO: Implementar vista de conversaciones */}
                                            {/* <Button
                                                asChild
                                                size="sm"
                                                variant="outline"
                                                className="flex-1"
                                            >
                                                <Link href={`/whatsapp/${instance.id}/flows/${flow.id}/conversations`}>
                                                    <MessageCircle className="h-4 w-4 mr-1" />
                                                    Chats
                                                </Link>
                                            </Button> */}
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() => handleDeleteFlow(flow.id)}
                                                className="text-red-600 hover:text-red-700 hover:bg-red-50"
                                            >
                                                <Trash2 className="h-4 w-4" />
                                            </Button>
                                        </div>
                                    </div>
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
