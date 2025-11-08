import { Head, Link, router } from '@inertiajs/react';
import { useState, useEffect } from 'react';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { MessageCircle, Clock, User, Phone, RefreshCw } from 'lucide-react';
import { formatDistanceToNow } from 'date-fns';
import { es } from 'date-fns/locale';

interface Lead {
    phone_number: string;
    contact_name: string | null;
    whatsapp_instance_id: number;
    last_message_at: string;
    total_messages: number;
    unread_count: number;
    last_message: string;
}

interface WhatsAppInstance {
    id: number;
    session_name: string;
    phone_number: string | null;
    status: string;
}

interface Props {
    leads: {
        data: Lead[];
        links: any;
        meta: any;
    };
    instances: WhatsAppInstance[];
    currentInstanceId: number | null;
}

export default function WhatsAppLeadsIndex({ leads, instances, currentInstanceId }: Props) {
    const [selectedInstance, setSelectedInstance] = useState<string>(
        currentInstanceId?.toString() || 'all'
    );
    const [autoRefresh, setAutoRefresh] = useState(true);

    // Auto-refresh cada 5 segundos
    useEffect(() => {
        if (!autoRefresh) return;

        const interval = setInterval(() => {
            console.log('🔄 Auto-refresh leads...');
            router.reload({ only: ['leads'], preserveScroll: true });
        }, 5000);

        return () => clearInterval(interval);
    }, [autoRefresh, selectedInstance]);

    const handleInstanceChange = (value: string) => {
        setSelectedInstance(value);
        if (value === 'all') {
            router.visit('/whatsapp/leads');
        } else {
            router.visit(`/whatsapp/leads?instance_id=${value}`);
        }
    };

    return (
        <AppLayout>
            <Head title="Leads de WhatsApp" />

            <div className="container mx-auto px-4 py-8 max-w-7xl">
                {/* Header */}
                <div className="mb-8">
                    <div className="flex justify-between items-center mb-4">
                        <div>
                            <h1 className="text-3xl font-bold text-gray-900 flex items-center gap-3">
                                <MessageCircle className="h-8 w-8" />
                                Leads de WhatsApp
                            </h1>
                            <p className="text-gray-600 mt-1">
                                Administra tus conversaciones con clientes
                            </p>
                        </div>
                        <Button
                            variant="outline"
                            onClick={() => router.visit('/whatsapp')}
                        >
                            Volver a Instancias
                        </Button>
                    </div>

                    {/* Filtro de instancia */}
                    <div className="flex gap-4 items-center">
                        <label className="text-sm font-medium text-gray-700">
                            Filtrar por instancia:
                        </label>
                        <Select value={selectedInstance} onValueChange={handleInstanceChange}>
                            <SelectTrigger className="w-64">
                                <SelectValue placeholder="Seleccionar instancia" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">Todas las instancias</SelectItem>
                                {instances.map((instance) => (
                                    <SelectItem key={instance.id} value={instance.id.toString()}>
                                        {instance.session_name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                </div>

                {/* Lista de Leads */}
                {leads.data.length === 0 ? (
                    <Card>
                        <CardContent className="py-12">
                            <div className="text-center">
                                <MessageCircle className="h-16 w-16 text-gray-300 mx-auto mb-4" />
                                <h3 className="text-lg font-semibold text-gray-900 mb-2">
                                    No hay conversaciones aún
                                </h3>
                                <p className="text-gray-600">
                                    Las conversaciones aparecerán aquí cuando recibas mensajes
                                </p>
                            </div>
                        </CardContent>
                    </Card>
                ) : (
                    <div className="space-y-3">
                        {leads.data.map((lead) => (
                            <Link
                                key={`${lead.whatsapp_instance_id}-${lead.phone_number}`}
                                href={`/whatsapp/leads/${lead.whatsapp_instance_id}/${lead.phone_number}`}
                            >
                                <Card className="hover:shadow-md transition-shadow cursor-pointer">
                                    <CardContent className="p-4">
                                        <div className="flex items-center justify-between">
                                            <div className="flex items-center gap-4 flex-1">
                                                {/* Avatar */}
                                                <div className="w-12 h-12 rounded-full bg-gradient-to-br from-green-400 to-green-600 flex items-center justify-center text-white font-semibold text-lg">
                                                    <User className="h-6 w-6" />
                                                </div>

                                                {/* Info */}
                                                <div className="flex-1 min-w-0">
                                                    <div className="flex items-center gap-2 mb-1">
                                                        <h3 className="font-semibold text-gray-900 truncate">
                                                            {lead.contact_name || lead.phone_number}
                                                        </h3>
                                                        {lead.unread_count > 0 && (
                                                            <Badge className="bg-green-500 text-white">
                                                                {lead.unread_count}
                                                            </Badge>
                                                        )}
                                                    </div>
                                                    <div className="flex items-center gap-2 text-sm text-gray-500 mb-1">
                                                        <Phone className="h-3 w-3" />
                                                        <span>{lead.phone_number}</span>
                                                    </div>
                                                    <p className="text-sm text-gray-600 truncate">
                                                        {lead.last_message}
                                                    </p>
                                                </div>

                                                {/* Meta */}
                                                <div className="text-right">
                                                    <div className="flex items-center gap-1 text-xs text-gray-500 mb-2">
                                                        <Clock className="h-3 w-3" />
                                                        <span>
                                                            {formatDistanceToNow(new Date(lead.last_message_at), {
                                                                addSuffix: true,
                                                                locale: es,
                                                            })}
                                                        </span>
                                                    </div>
                                                    <div className="text-xs text-gray-500">
                                                        {lead.total_messages} mensaje{lead.total_messages !== 1 ? 's' : ''}
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </CardContent>
                                </Card>
                            </Link>
                        ))}
                    </div>
                )}

                {/* Paginación */}
                {leads.links && leads.links.length > 3 && (
                    <div className="mt-6 flex justify-center gap-2">
                        {leads.links.map((link: any, index: number) => (
                            <Button
                                key={index}
                                variant={link.active ? 'default' : 'outline'}
                                size="sm"
                                disabled={!link.url}
                                onClick={() => link.url && router.visit(link.url)}
                                dangerouslySetInnerHTML={{ __html: link.label }}
                            />
                        ))}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
