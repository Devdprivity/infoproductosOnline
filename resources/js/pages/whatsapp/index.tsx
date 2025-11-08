import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Badge } from '@/components/ui/badge';
import AppLayout from '@/layouts/app-layout';
import {
    MessageCircle,
    Plus,
    Trash2,
    QrCode,
    CheckCircle2,
    XCircle,
    Loader2,
    Settings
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

interface WhatsAppInstance {
    id: number;
    session_name: string;
    phone_number: string | null;
    status: 'inactive' | 'qr_pending' | 'connected' | 'disconnected' | 'qr_failed' | 'error';
    last_seen: string | null;
    is_active: boolean;
    created_at: string;
    flows: Array<{
        id: number;
        name: string;
        is_active: boolean;
    }>;
}

interface Props {
    instances: WhatsAppInstance[];
}

const statusConfig = {
    inactive: { label: 'Inactivo', color: 'bg-gray-500', icon: XCircle },
    qr_pending: { label: 'Esperando QR', color: 'bg-yellow-500', icon: QrCode },
    connected: { label: 'Conectado', color: 'bg-green-500', icon: CheckCircle2 },
    disconnected: { label: 'Desconectado', color: 'bg-red-500', icon: XCircle },
    qr_failed: { label: 'QR Fallido', color: 'bg-orange-500', icon: XCircle },
    error: { label: 'Error', color: 'bg-red-600', icon: XCircle },
};

export default function WhatsAppIndex({ instances }: Props) {
    const [openDialog, setOpenDialog] = useState(false);
    const [sessionName, setSessionName] = useState('');
    const [isCreating, setIsCreating] = useState(false);

    const handleCreateInstance = (e: React.FormEvent) => {
        e.preventDefault();
        setIsCreating(true);

        router.post('/whatsapp', {
            session_name: sessionName,
        }, {
            onSuccess: () => {
                setOpenDialog(false);
                setSessionName('');
            },
            onFinish: () => setIsCreating(false),
        });
    };

    const handleDeleteInstance = (id: number) => {
        if (confirm('¿Estás seguro de eliminar esta instancia? Se perderán todos los flujos asociados.')) {
            router.delete(`/whatsapp/${id}`);
        }
    };

    return (
        <AppLayout>
            <Head title="WhatsApp Automation" />

            <div className="container mx-auto px-4 py-8 max-w-7xl">
                {/* Header */}
                <div className="flex justify-between items-center mb-8">
                    <div>
                        <h1 className="text-3xl font-bold text-gray-900">WhatsApp Automation</h1>
                        <p className="text-gray-600 mt-1">
                            Gestiona tus instancias de WhatsApp y crea flujos de atención automatizados
                        </p>
                    </div>

                    <Dialog open={openDialog} onOpenChange={setOpenDialog}>
                        <DialogTrigger asChild>
                            <Button>
                                <Plus className="h-4 w-4 mr-2" />
                                Nueva Instancia
                            </Button>
                        </DialogTrigger>
                        <DialogContent>
                            <DialogHeader>
                                <DialogTitle>Crear Nueva Instancia</DialogTitle>
                                <DialogDescription>
                                    Crea una nueva instancia de WhatsApp para automatización.
                                </DialogDescription>
                            </DialogHeader>
                            <form onSubmit={handleCreateInstance}>
                                <div className="grid gap-4 py-4">
                                    <div className="grid gap-2">
                                        <Label htmlFor="session_name">
                                            Nombre de la Sesión
                                        </Label>
                                        <Input
                                            id="session_name"
                                            placeholder="Ej: ventas_principal"
                                            value={sessionName}
                                            onChange={(e) => setSessionName(e.target.value)}
                                            required
                                        />
                                        <p className="text-sm text-gray-500">
                                            Usa un nombre único sin espacios
                                        </p>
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
                                        Crear
                                    </Button>
                                </DialogFooter>
                            </form>
                        </DialogContent>
                    </Dialog>
                </div>

                {/* Stats */}
                <div className="grid grid-cols-1 md:grid-cols-3 gap-4 mb-8">
                    <Card>
                        <CardHeader className="pb-3">
                            <CardTitle className="text-sm font-medium">Total Instancias</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">{instances.length}</div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-3">
                            <CardTitle className="text-sm font-medium">Conectadas</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold text-green-600">
                                {instances.filter(i => i.status === 'connected').length}
                            </div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-3">
                            <CardTitle className="text-sm font-medium">Flujos Activos</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold text-blue-600">
                                {instances.reduce((acc, i) => acc + i.flows.filter(f => f.is_active).length, 0)}
                            </div>
                        </CardContent>
                    </Card>
                </div>

                {/* Instances List */}
                {instances.length === 0 ? (
                    <Card>
                        <CardContent className="flex flex-col items-center justify-center py-12">
                            <MessageCircle className="h-16 w-16 text-gray-400 mb-4" />
                            <h3 className="text-xl font-semibold text-gray-900 mb-2">
                                No hay instancias de WhatsApp
                            </h3>
                            <p className="text-gray-600 text-center mb-4">
                                Crea tu primera instancia para comenzar a automatizar WhatsApp
                            </p>
                            <Button onClick={() => setOpenDialog(true)}>
                                <Plus className="h-4 w-4 mr-2" />
                                Crear Primera Instancia
                            </Button>
                        </CardContent>
                    </Card>
                ) : (
                    <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                        {instances.map((instance) => {
                            const StatusIcon = statusConfig[instance.status].icon;

                            return (
                                <Card key={instance.id} className="hover:shadow-lg transition-shadow">
                                    <CardHeader>
                                        <div className="flex justify-between items-start">
                                            <div>
                                                <CardTitle className="flex items-center gap-2">
                                                    <MessageCircle className="h-5 w-5" />
                                                    {instance.session_name}
                                                </CardTitle>
                                                <CardDescription className="mt-1">
                                                    {instance.phone_number || 'Sin número asignado'}
                                                </CardDescription>
                                            </div>
                                            <Badge
                                                variant="outline"
                                                className={`${statusConfig[instance.status].color} text-white border-0`}
                                            >
                                                <StatusIcon className="h-3 w-3 mr-1" />
                                                {statusConfig[instance.status].label}
                                            </Badge>
                                        </div>
                                    </CardHeader>
                                    <CardContent>
                                        <div className="space-y-3">
                                            {/* Flows Info */}
                                            <div className="text-sm text-gray-600">
                                                <span className="font-medium">{instance.flows.length}</span> flujo(s)
                                                {instance.flows.length > 0 && (
                                                    <span className="ml-2">
                                                        ({instance.flows.filter(f => f.is_active).length} activo(s))
                                                    </span>
                                                )}
                                            </div>

                                            {/* Last Seen */}
                                            {instance.last_seen && (
                                                <div className="text-xs text-gray-500">
                                                    Última actividad: {new Date(instance.last_seen).toLocaleString('es-ES')}
                                                </div>
                                            )}

                                            {/* Actions */}
                                            <div className="flex gap-2 pt-2">
                                                <Button
                                                    asChild
                                                    size="sm"
                                                    variant="outline"
                                                    className="flex-1"
                                                >
                                                    <Link href={`/whatsapp/${instance.id}`}>
                                                        <QrCode className="h-4 w-4 mr-1" />
                                                        Ver Detalles
                                                    </Link>
                                                </Button>
                                                <Button
                                                    asChild
                                                    size="sm"
                                                    variant="outline"
                                                    className="flex-1"
                                                >
                                                    <Link href={`/whatsapp/${instance.id}/flows`}>
                                                        <Settings className="h-4 w-4 mr-1" />
                                                        Flujos
                                                    </Link>
                                                </Button>
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() => handleDeleteInstance(instance.id)}
                                                    className="text-red-600 hover:text-red-700 hover:bg-red-50"
                                                >
                                                    <Trash2 className="h-4 w-4" />
                                                </Button>
                                            </div>
                                        </div>
                                    </CardContent>
                                </Card>
                            );
                        })}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
