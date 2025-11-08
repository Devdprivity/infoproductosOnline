import { Head, router } from '@inertiajs/react';
import { useState, useEffect, useRef } from 'react';
import { Card, CardContent } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { ArrowLeft, Send, User, Loader2 } from 'lucide-react';
import axios from 'axios';
import { formatDistanceToNow } from 'date-fns';
import { es } from 'date-fns/locale';

interface Message {
    id: number;
    phone_number: string;
    contact_name: string | null;
    direction: 'incoming' | 'outgoing';
    type: string;
    content: string;
    media_url: string | null;
    created_at: string;
}

interface WhatsAppInstance {
    id: number;
    session_name: string;
    phone_number: string | null;
}

interface Props {
    instance: WhatsAppInstance;
    phoneNumber: string;
    contactName: string;
    messages: Message[];
}

export default function WhatsAppLeadsShow({ instance, phoneNumber, contactName, messages: initialMessages }: Props) {
    const [messages, setMessages] = useState<Message[]>(initialMessages);
    const [newMessage, setNewMessage] = useState('');
    const [sending, setSending] = useState(false);
    const messagesEndRef = useRef<HTMLDivElement>(null);
    const chatContainerRef = useRef<HTMLDivElement>(null);

    // Auto-scroll al final
    const scrollToBottom = () => {
        messagesEndRef.current?.scrollIntoView({ behavior: 'smooth' });
    };

    useEffect(() => {
        scrollToBottom();
    }, [messages]);

    // Polling para nuevos mensajes
    useEffect(() => {
        const interval = setInterval(async () => {
            try {
                const lastMessageId = messages.length > 0 ? messages[messages.length - 1].id : 0;
                const response = await axios.get(
                    `/whatsapp/leads/${instance.id}/${phoneNumber}/messages?last_message_id=${lastMessageId}`
                );

                if (response.data.messages.length > 0) {
                    setMessages((prev) => [...prev, ...response.data.messages]);
                }
            } catch (error) {
                console.error('Error fetching new messages:', error);
            }
        }, 3000);

        return () => clearInterval(interval);
    }, [instance.id, phoneNumber, messages]);

    const handleSendMessage = async (e: React.FormEvent) => {
        e.preventDefault();

        if (!newMessage.trim()) return;

        setSending(true);
        try {
            const response = await axios.post(`/whatsapp/leads/${instance.id}/${phoneNumber}/send`, {
                message: newMessage,
            });

            if (response.data.success) {
                // Agregar mensaje optimista a la UI
                const optimisticMessage: Message = {
                    id: Date.now(),
                    phone_number: phoneNumber,
                    contact_name: contactName,
                    direction: 'outgoing',
                    type: 'text',
                    content: newMessage,
                    media_url: null,
                    created_at: new Date().toISOString(),
                };

                setMessages((prev) => [...prev, optimisticMessage]);
                setNewMessage('');
            }
        } catch (error: any) {
            alert('Error enviando mensaje: ' + (error.response?.data?.error || error.message));
        } finally {
            setSending(false);
        }
    };

    return (
        <AppLayout>
            <Head title={`Chat - ${contactName}`} />

            <div className="flex flex-col h-[calc(100vh-4rem)]">
                {/* Header */}
                <div className="bg-white border-b px-6 py-4">
                    <div className="max-w-7xl mx-auto flex items-center justify-between">
                        <div className="flex items-center gap-4">
                            <Button
                                variant="ghost"
                                size="sm"
                                onClick={() => router.visit('/whatsapp/leads')}
                            >
                                <ArrowLeft className="h-4 w-4 mr-2" />
                                Volver
                            </Button>

                            <div className="w-10 h-10 rounded-full bg-gradient-to-br from-green-400 to-green-600 flex items-center justify-center text-white">
                                <User className="h-5 w-5" />
                            </div>

                            <div>
                                <h2 className="font-semibold text-gray-900">{contactName}</h2>
                                <p className="text-sm text-gray-500">{phoneNumber}</p>
                            </div>
                        </div>

                        <div className="text-sm text-gray-500">
                            Instancia: {instance.session_name}
                        </div>
                    </div>
                </div>

                {/* Chat Messages */}
                <div
                    ref={chatContainerRef}
                    className="flex-1 overflow-y-auto bg-gray-50 p-6"
                    style={{ maxHeight: 'calc(100vh - 16rem)' }}
                >
                    <div className="max-w-4xl mx-auto space-y-4">
                        {messages.map((message, index) => (
                            <div
                                key={message.id}
                                className={`flex ${message.direction === 'outgoing' ? 'justify-end' : 'justify-start'}`}
                            >
                                <div
                                    className={`max-w-md rounded-lg px-4 py-2 ${
                                        message.direction === 'outgoing'
                                            ? 'bg-green-500 text-white'
                                            : 'bg-white text-gray-900 shadow'
                                    }`}
                                >
                                    <p className="text-sm whitespace-pre-wrap break-words">
                                        {message.content}
                                    </p>
                                    <p
                                        className={`text-xs mt-1 ${
                                            message.direction === 'outgoing'
                                                ? 'text-green-100'
                                                : 'text-gray-500'
                                        }`}
                                    >
                                        {formatDistanceToNow(new Date(message.created_at), {
                                            addSuffix: true,
                                            locale: es,
                                        })}
                                    </p>
                                </div>
                            </div>
                        ))}
                        <div ref={messagesEndRef} />
                    </div>
                </div>

                {/* Input Area */}
                <div className="bg-white border-t px-6 py-4">
                    <form onSubmit={handleSendMessage} className="max-w-4xl mx-auto">
                        <div className="flex gap-3">
                            <Textarea
                                value={newMessage}
                                onChange={(e) => setNewMessage(e.target.value)}
                                placeholder="Escribe un mensaje..."
                                className="resize-none"
                                rows={2}
                                onKeyDown={(e) => {
                                    if (e.key === 'Enter' && !e.shiftKey) {
                                        e.preventDefault();
                                        handleSendMessage(e);
                                    }
                                }}
                            />
                            <Button
                                type="submit"
                                disabled={sending || !newMessage.trim()}
                                className="px-6"
                            >
                                {sending ? (
                                    <Loader2 className="h-4 w-4 animate-spin" />
                                ) : (
                                    <Send className="h-4 w-4" />
                                )}
                            </Button>
                        </div>
                        <p className="text-xs text-gray-500 mt-2">
                            Presiona Enter para enviar, Shift + Enter para nueva línea
                        </p>
                    </form>
                </div>
            </div>
        </AppLayout>
    );
}
