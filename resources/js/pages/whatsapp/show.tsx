import { Head, router } from '@inertiajs/react';
import { useState, useEffect } from 'react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Badge } from '@/components/ui/badge';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import {
    QrCode,
    CheckCircle2,
    XCircle,
    Loader2,
    RefreshCw,
    Power,
    Send,
    ArrowLeft,
    Smartphone
} from 'lucide-react';
import axios from 'axios';

interface WhatsAppInstance {
    id: number;
    session_name: string;
    phone_number: string | null;
    status: 'inactive' | 'qr_pending' | 'connected' | 'disconnected' | 'qr_failed' | 'error';
    last_seen: string | null;
    created_at: string;
}

interface Props {
    instance: WhatsAppInstance;
}

export default function WhatsAppShow({ instance: initialInstance }: Props) {
    const [instance, setInstance] = useState(initialInstance);
    const [qrCode, setQrCode] = useState<string | null>(null);
    const [loading, setLoading] = useState(false);
    const [testPhone, setTestPhone] = useState('');
    const [testMessage, setTestMessage] = useState('¡Hola! Este es un mensaje de prueba desde WhatsApp Automation.');
    const [sendingTest, setSendingTest] = useState(false);

    // Poll for QR code and status
    useEffect(() => {
        let interval: NodeJS.Timeout;

        const fetchQRAndStatus = async () => {
            try {
                console.log('🔍 Polling QR/status for instance:', instance.id, 'status:', instance.status);

                // Get QR code if pending or disconnected
                if (instance.status === 'qr_pending' || instance.status === 'inactive' || instance.status === 'disconnected') {
                    const qrResponse = await axios.get(`/whatsapp/${instance.id}/qr`);
                    console.log('📱 QR Response:', qrResponse.data);
                    if (qrResponse.data.qr_code) {
                        console.log('✅ QR Code recibido!');
                        setQrCode(qrResponse.data.qr_code);
                    } else {
                        console.log('⏳ QR Code aún no disponible');
                    }
                }

                // Get status
                const statusResponse = await axios.get(`/whatsapp/${instance.id}/status`);
                console.log('📊 Status response:', statusResponse.data);

                if (statusResponse.data.status !== instance.status) {
                    console.log('🔄 Status cambió de', instance.status, 'a', statusResponse.data.status);
                    setInstance(prev => ({
                        ...prev,
                        status: statusResponse.data.status
                    }));

                    // If connected, clear QR
                    if (statusResponse.data.status === 'connected') {
                        setQrCode(null);
                    }
                }
            } catch (error) {
                console.error('❌ Error fetching QR/status:', error);
            }
        };

        fetchQRAndStatus();
        interval = setInterval(fetchQRAndStatus, 3000);

        return () => clearInterval(interval);
    }, [instance.id, instance.status]);

    const handleDisconnect = async () => {
        if (!confirm('¿Estás seguro de desconectar esta instancia?')) return;

        setLoading(true);
        try {
            await axios.post(`/whatsapp/${instance.id}/disconnect`);
            setInstance(prev => ({ ...prev, status: 'disconnected' }));
            setQrCode(null);
        } catch (error) {
            console.error('Error disconnecting:', error);
            alert('Error al desconectar la instancia');
        } finally {
            setLoading(false);
        }
    };

    const handleReconnect = async () => {
        setLoading(true);
        try {
            // Resetear instancia en la base de datos
            await axios.post(`/whatsapp/${instance.id}/reconnect`);

            // Actualizar estado local
            setInstance(prev => ({ ...prev, status: 'inactive' }));
            setQrCode(null);

            console.log('🔄 Reintentando conexión...');
        } catch (error) {
            console.error('Error al reintentar:', error);
            alert('Error al reintentar la conexión');
        } finally {
            setLoading(false);
        }
    };

    const handleSendTest = async (e: React.FormEvent) => {
        e.preventDefault();
        setSendingTest(true);

        try {
            await axios.post(`/whatsapp/${instance.id}/send-test`, {
                phone_number: testPhone,
                message: testMessage,
            });
            alert('Mensaje enviado exitosamente');
            setTestPhone('');
        } catch (error: any) {
            alert('Error enviando mensaje: ' + (error.response?.data?.error || error.message));
        } finally {
            setSendingTest(false);
        }
    };

    const getStatusBadge = () => {
        const configs = {
            inactive: { label: 'Inactivo', color: 'bg-gray-500', icon: XCircle },
            qr_pending: { label: 'Esperando QR', color: 'bg-yellow-500', icon: QrCode },
            connected: { label: 'Conectado', color: 'bg-green-500', icon: CheckCircle2 },
            disconnected: { label: 'Desconectado', color: 'bg-red-500', icon: XCircle },
            qr_failed: { label: 'QR Fallido', color: 'bg-orange-500', icon: XCircle },
            error: { label: 'Error', color: 'bg-red-600', icon: XCircle },
        };

        const config = configs[instance.status];
        const Icon = config.icon;

        return (
            <Badge className={`${config.color} text-white border-0`}>
                <Icon className="h-3 w-3 mr-1" />
                {config.label}
            </Badge>
        );
    };

    return (
        <AppLayout>
            <Head title={`WhatsApp - ${instance.session_name}`} />

            <div className="container mx-auto px-4 py-8 max-w-5xl">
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
                            <h1 className="text-3xl font-bold text-gray-900 flex items-center gap-3">
                                <Smartphone className="h-8 w-8" />
                                {instance.session_name}
                            </h1>
                            <p className="text-gray-600 mt-1">
                                {instance.phone_number || 'Sin número asignado'}
                            </p>
                        </div>
                        {getStatusBadge()}
                    </div>
                </div>

                <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    {/* QR Code Section */}
                    <Card>
                        <CardHeader>
                            <CardTitle>Conexión WhatsApp</CardTitle>
                            <CardDescription>
                                {instance.status === 'connected'
                                    ? 'Tu WhatsApp está conectado y listo para usar'
                                    : 'Escanea el código QR con WhatsApp para conectar'}
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {instance.status === 'connected' ? (
                                <div className="space-y-4">
                                    <div className="flex items-center justify-center p-8 bg-green-50 rounded-lg">
                                        <div className="text-center">
                                            <CheckCircle2 className="h-16 w-16 text-green-500 mx-auto mb-4" />
                                            <h3 className="text-lg font-semibold text-green-900">
                                                Conectado Exitosamente
                                            </h3>
                                            <p className="text-sm text-green-700 mt-2">
                                                Tu instancia está activa y funcionando
                                            </p>
                                        </div>
                                    </div>

                                    {instance.last_seen && (
                                        <div className="text-sm text-gray-600">
                                            <strong>Última actividad:</strong>{' '}
                                            {new Date(instance.last_seen).toLocaleString('es-ES')}
                                        </div>
                                    )}

                                    <Button
                                        variant="outline"
                                        onClick={handleDisconnect}
                                        disabled={loading}
                                        className="w-full text-red-600 hover:text-red-700 hover:bg-red-50"
                                    >
                                        {loading ? (
                                            <Loader2 className="h-4 w-4 mr-2 animate-spin" />
                                        ) : (
                                            <Power className="h-4 w-4 mr-2" />
                                        )}
                                        Desconectar
                                    </Button>
                                </div>
                            ) : qrCode ? (
                                <div className="space-y-4">
                                    <div className="flex justify-center p-4 bg-white rounded-lg border-2 border-dashed border-gray-300">
                                        <img
                                            src={qrCode}
                                            alt="QR Code"
                                            className="w-64 h-64"
                                        />
                                    </div>
                                    <div className="bg-blue-50 p-4 rounded-lg">
                                        <h4 className="font-semibold text-blue-900 mb-2">
                                            Instrucciones:
                                        </h4>
                                        <ol className="text-sm text-blue-800 space-y-1 list-decimal list-inside">
                                            <li>Abre WhatsApp en tu teléfono</li>
                                            <li>Ve a Configuración &gt; Dispositivos vinculados</li>
                                            <li>Toca en "Vincular un dispositivo"</li>
                                            <li>Escanea este código QR</li>
                                        </ol>
                                    </div>
                                    <Button
                                        variant="outline"
                                        onClick={handleReconnect}
                                        className="w-full"
                                    >
                                        <RefreshCw className="h-4 w-4 mr-2" />
                                        Generar Nuevo QR
                                    </Button>
                                </div>
                            ) : instance.status === 'disconnected' || instance.status === 'error' || instance.status === 'qr_failed' ? (
                                <div className="space-y-4">
                                    <div className="flex items-center justify-center p-8 bg-red-50 rounded-lg">
                                        <div className="text-center">
                                            <XCircle className="h-16 w-16 text-red-500 mx-auto mb-4" />
                                            <h3 className="text-lg font-semibold text-red-900">
                                                Error de Conexión
                                            </h3>
                                            <p className="text-sm text-red-700 mt-2">
                                                {instance.status === 'qr_failed'
                                                    ? 'El código QR expiró sin ser escaneado'
                                                    : 'No se pudo establecer la conexión con WhatsApp'
                                                }
                                            </p>
                                        </div>
                                    </div>
                                    <Button
                                        variant="outline"
                                        onClick={handleReconnect}
                                        disabled={loading}
                                        className="w-full"
                                    >
                                        {loading ? (
                                            <Loader2 className="h-4 w-4 mr-2 animate-spin" />
                                        ) : (
                                            <RefreshCw className="h-4 w-4 mr-2" />
                                        )}
                                        Reintentar Conexión
                                    </Button>
                                    <p className="text-xs text-gray-500 text-center">
                                        Verifica que el servicio WhatsApp esté corriendo en el puerto 3001
                                    </p>
                                </div>
                            ) : (
                                <div className="space-y-4">
                                    <div className="flex items-center justify-center p-12">
                                        <div className="text-center">
                                            <Loader2 className="h-12 w-12 text-gray-400 animate-spin mx-auto mb-4" />
                                            <p className="text-gray-600">Generando código QR...</p>
                                            <p className="text-xs text-gray-500 mt-2">
                                                Esto puede tardar hasta 30 segundos
                                            </p>
                                        </div>
                                    </div>
                                    <Button
                                        variant="outline"
                                        onClick={handleReconnect}
                                        disabled={loading}
                                        className="w-full"
                                    >
                                        {loading ? (
                                            <Loader2 className="h-4 w-4 mr-2 animate-spin" />
                                        ) : (
                                            <RefreshCw className="h-4 w-4 mr-2" />
                                        )}
                                        Reintentar
                                    </Button>
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    {/* Test Message Section */}
                    <Card>
                        <CardHeader>
                            <CardTitle>Enviar Mensaje de Prueba</CardTitle>
                            <CardDescription>
                                Prueba la conexión enviando un mensaje
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={handleSendTest} className="space-y-4">
                                <div>
                                    <Label htmlFor="phone">Número de Teléfono</Label>
                                    <Input
                                        id="phone"
                                        type="tel"
                                        placeholder="521234567890"
                                        value={testPhone}
                                        onChange={(e) => setTestPhone(e.target.value)}
                                        disabled={instance.status !== 'connected'}
                                        required
                                    />
                                    <p className="text-xs text-gray-500 mt-1">
                                        Con código de país (ej: 521234567890)
                                    </p>
                                </div>

                                <div>
                                    <Label htmlFor="message">Mensaje</Label>
                                    <Textarea
                                        id="message"
                                        rows={4}
                                        value={testMessage}
                                        onChange={(e) => setTestMessage(e.target.value)}
                                        disabled={instance.status !== 'connected'}
                                        required
                                    />
                                </div>

                                <Button
                                    type="submit"
                                    disabled={instance.status !== 'connected' || sendingTest}
                                    className="w-full"
                                >
                                    {sendingTest ? (
                                        <Loader2 className="h-4 w-4 mr-2 animate-spin" />
                                    ) : (
                                        <Send className="h-4 w-4 mr-2" />
                                    )}
                                    Enviar Mensaje
                                </Button>

                                {instance.status !== 'connected' && (
                                    <p className="text-sm text-amber-600 text-center">
                                        Debes conectar la instancia primero
                                    </p>
                                )}
                            </form>
                        </CardContent>
                    </Card>
                </div>

                {/* Info Cards */}
                <div className="grid grid-cols-1 md:grid-cols-2 gap-6 mt-6">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-lg">Información de la Instancia</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-2 text-sm">
                            <div className="flex justify-between">
                                <span className="text-gray-600">Sesión:</span>
                                <span className="font-medium">{instance.session_name}</span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-gray-600">Estado:</span>
                                <span className="font-medium">{instance.status}</span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-gray-600">Creada:</span>
                                <span className="font-medium">
                                    {new Date(instance.created_at).toLocaleDateString('es-ES')}
                                </span>
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="text-lg">Acciones Rápidas</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-2">
                            <Button
                                variant="outline"
                                className="w-full justify-start"
                                onClick={() => router.visit(`/whatsapp/${instance.id}/flows`)}
                            >
                                Gestionar Flujos de Atención
                            </Button>
                            <Button
                                variant="outline"
                                className="w-full justify-start"
                                onClick={() => router.visit(`/whatsapp/${instance.id}/flows`)}
                            >
                                Ver Conversaciones
                            </Button>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
