import express from 'express';
import cors from 'cors';
import dotenv from 'dotenv';
import QRCode from 'qrcode';
import pkg from 'whatsapp-web.js';
const { Client, LocalAuth } = pkg;
import mysql from 'mysql2/promise';
import { fileURLToPath } from 'url';
import { dirname, join } from 'path';

dotenv.config();

const __filename = fileURLToPath(import.meta.url);
const __dirname = dirname(__filename);

const app = express();
const PORT = process.env.PORT || 3001;

app.use(cors());
app.use(express.json());
app.use(express.urlencoded({ extended: true }));

// Almacenamiento de clientes activos
const activeClients = new Map();
const qrCodes = new Map();

// Conexión a la base de datos
const dbConfig = {
    host: process.env.DB_HOST || '127.0.0.1',
    port: process.env.DB_PORT || 3306,
    user: process.env.DB_USER || 'root',
    password: process.env.DB_PASSWORD || '',
    database: process.env.DB_DATABASE || 'infoproductos'
};

let db;

async function connectDB() {
    try {
        db = await mysql.createConnection(dbConfig);
        console.log('✅ Conectado a MySQL');
    } catch (error) {
        console.error('❌ Error conectando a MySQL:', error);
        process.exit(1);
    }
}

// Función para actualizar estado de instancia en BD
async function updateInstanceStatus(userId, sessionName, status, qrCode = null) {
    try {
        await db.execute(
            `UPDATE whatsapp_instances
             SET status = ?, qr_code = ?, last_seen = NOW(), updated_at = NOW()
             WHERE user_id = ? AND session_name = ?`,
            [status, qrCode, userId, sessionName]
        );
        console.log(`📝 BD actualizada: ${userId}_${sessionName} -> ${status}`);
    } catch (error) {
        console.error('❌ Error actualizando estado de instancia:', error);
    }
}

// Crear cliente de WhatsApp Web
async function createClient(userId, sessionName) {
    const clientKey = `${userId}_${sessionName}`;

    if (activeClients.has(clientKey)) {
        console.log(`⚠️ Cliente ${clientKey} ya existe`);
        return activeClients.get(clientKey);
    }

    console.log(`🔄 Creando cliente WhatsApp para ${clientKey}...`);

    try {
        // Sanitizar sessionName para que solo tenga caracteres válidos
        const sanitizedSessionName = sessionName.replace(/[^a-zA-Z0-9_-]/g, '_');
        console.log(`🧹 Session name sanitizado: "${sessionName}" -> "${sanitizedSessionName}"`);

        const client = new Client({
            authStrategy: new LocalAuth({
                clientId: sanitizedSessionName,
                dataPath: join(__dirname, 'sessions')
            }),
            puppeteer: {
                headless: true,
                args: [
                    '--no-sandbox',
                    '--disable-setuid-sandbox',
                    '--disable-dev-shm-usage',
                    '--disable-accelerated-2d-canvas',
                    '--no-first-run',
                    '--no-zygote',
                    '--disable-gpu'
                ]
            }
        });

        // Evento cuando se genera el QR
        client.on('qr', async (qr) => {
            console.log(`📱 QR generado para ${sessionName}!`);

            try {
                // Convertir QR a base64
                const qrBase64 = await QRCode.toDataURL(qr);
                console.log(`✅ QR convertido a base64 (length: ${qrBase64.length})`);

                // Guardar en memoria
                qrCodes.set(clientKey, qrBase64);

                // Actualizar BD
                await updateInstanceStatus(userId, sessionName, 'qr_pending', qrBase64);

                console.log(`💾 QR guardado para ${clientKey}`);
            } catch (error) {
                console.error(`❌ Error procesando QR:`, error);
            }
        });

        // Evento cuando está listo
        client.on('ready', async () => {
            console.log(`✅ ${clientKey} está listo!`);
            console.log(`🎧 Registrando listener de mensajes para ${clientKey}...`);
            await updateInstanceStatus(userId, sessionName, 'connected', null);
            qrCodes.delete(clientKey);
        });

        // Evento para recibir mensajes (mensajes entrantes)
        client.on('message', async (message) => {
            try {
                console.log(`📩 [EVENT: message] Mensaje recibido de ${message.from}: ${message.body}`);

                // Ignorar mensajes de grupos
                if (message.from.includes('@g.us')) {
                    console.log(`⏭️ Ignorando mensaje de grupo`);
                    return;
                }

                // Ignorar mensajes propios
                if (message.fromMe) {
                    console.log(`⏭️ Ignorando mensaje propio`);
                    return;
                }

                // Obtener ID de instancia desde BD
                const [instances] = await db.execute(
                    'SELECT id FROM whatsapp_instances WHERE user_id = ? AND session_name = ?',
                    [userId, sessionName]
                );

                if (instances.length === 0) {
                    console.error('❌ Instancia no encontrada en BD');
                    return;
                }

                const instanceId = instances[0].id;
                const phoneNumber = message.from.replace('@c.us', '');

                console.log(`💡 Procesando mensaje para instanceId: ${instanceId}, phone: ${phoneNumber}`);

                // Obtener nombre del contacto
                let contactName = null;
                try {
                    const contact = await client.getContactById(message.from);
                    contactName = contact.pushname || contact.name || null;
                    console.log(`👤 Nombre del contacto: ${contactName}`);
                } catch (err) {
                    console.log('⚠️ No se pudo obtener nombre del contacto');
                }

                // Guardar mensaje en BD
                await db.execute(
                    `INSERT INTO whatsapp_messages
                     (whatsapp_instance_id, phone_number, contact_name, direction, type, content, message_id, is_read, created_at, updated_at)
                     VALUES (?, ?, ?, 'incoming', 'text', ?, ?, false, NOW(), NOW())`,
                    [instanceId, phoneNumber, contactName, message.body, message.id._serialized]
                );

                console.log(`✅💾 Mensaje guardado en BD para ${phoneNumber}`);

                // Procesar flujo si existe
                await processFlowMessage(client, message, instanceId, userId, phoneNumber);
            } catch (error) {
                console.error('❌ Error procesando mensaje:', error);
                console.error('Stack:', error.stack);
            }
        });

        // Listener adicional para cualquier mensaje (incluye enviados y recibidos)
        client.on('message_create', async (message) => {
            console.log(`🔔 [EVENT: message_create] Mensaje detectado - From: ${message.from}, Body: ${message.body}, FromMe: ${message.fromMe}`);
        });

        // Evento de autenticación
        client.on('authenticated', () => {
            console.log(`🔐 ${clientKey} autenticado`);
        });

        // Evento de desconexión
        client.on('disconnected', async (reason) => {
            console.log(`🔴 ${clientKey} desconectado:`, reason);
            await updateInstanceStatus(userId, sessionName, 'disconnected', null);
            activeClients.delete(clientKey);
            qrCodes.delete(clientKey);
        });

        // Evento de errores de autenticación
        client.on('auth_failure', async (msg) => {
            console.error(`❌ Fallo de autenticación ${clientKey}:`, msg);
            await updateInstanceStatus(userId, sessionName, 'error', null);
        });

        // Inicializar cliente
        console.log(`🚀 Inicializando cliente ${clientKey}...`);
        await client.initialize();

        activeClients.set(clientKey, client);
        console.log(`✅ Cliente ${clientKey} inicializado`);

        return client;

    } catch (error) {
        console.error(`❌ Error creando cliente ${clientKey}:`, error);
        console.error(`📋 Stack:`, error.stack);
        await updateInstanceStatus(userId, sessionName, 'error', null);
        throw error;
    }
}

// ==================== RUTAS API ====================

// Healthcheck
app.get('/health', (req, res) => {
    res.json({
        status: 'ok',
        timestamp: new Date().toISOString(),
        activeClients: activeClients.size,
        qrCodes: qrCodes.size
    });
});

// Crear instancia
app.post('/api/instances/create', async (req, res) => {
    try {
        const { userId, sessionName } = req.body;

        if (!userId || !sessionName) {
            return res.status(400).json({ error: 'userId y sessionName son requeridos' });
        }

        console.log(`📥 Petición para crear instancia: ${userId}_${sessionName}`);

        // Crear cliente de forma asíncrona
        createClient(userId, sessionName).catch(error => {
            console.error(`💥 Error crítico creando cliente ${userId}_${sessionName}:`, error);
        });

        // Responder inmediatamente
        res.json({
            success: true,
            message: 'Cliente en proceso de creación. El QR se generará en unos segundos.',
        });
    } catch (error) {
        console.error('❌ Error en /api/instances/create:', error);
        res.status(500).json({ error: error.message });
    }
});

// Obtener QR
app.get('/api/instances/:userId/:sessionName/qr', async (req, res) => {
    try {
        const { userId, sessionName } = req.params;
        const clientKey = `${userId}_${sessionName}`;

        console.log(`🔍 Solicitando QR para ${clientKey}`);

        const qrCode = qrCodes.get(clientKey);

        if (!qrCode) {
            console.log(`⏳ QR no disponible aún para ${clientKey}`);
            return res.status(404).json({ error: 'QR no disponible' });
        }

        console.log(`✅ Enviando QR para ${clientKey}`);
        res.json({ qrCode });
    } catch (error) {
        console.error('❌ Error obteniendo QR:', error);
        res.status(500).json({ error: error.message });
    }
});

// Verificar estado de la instancia
app.get('/api/instances/:userId/:sessionName/status', async (req, res) => {
    try {
        const { userId, sessionName } = req.params;
        const clientKey = `${userId}_${sessionName}`;

        // Consultar estado real de la base de datos
        const [rows] = await db.execute(
            `SELECT status FROM whatsapp_instances WHERE user_id = ? AND session_name = ?`,
            [userId, sessionName]
        );

        if (rows.length === 0) {
            return res.json({ status: 'inactive', connected: false });
        }

        const dbStatus = rows[0].status;
        const client = activeClients.get(clientKey);

        // Determinar si está conectado basado en el estado real
        const isConnected = dbStatus === 'connected';

        res.json({
            status: dbStatus,
            connected: isConnected,
            info: null
        });
    } catch (error) {
        console.error('❌ Error verificando estado:', error);
        res.status(500).json({ error: error.message });
    }
});

// Desconectar instancia
app.post('/api/instances/:userId/:sessionName/disconnect', async (req, res) => {
    try {
        const { userId, sessionName } = req.params;
        const clientKey = `${userId}_${sessionName}`;

        console.log(`🔌 Desconectando ${clientKey}...`);

        const client = activeClients.get(clientKey);

        if (!client) {
            return res.status(404).json({ error: 'Cliente no encontrado' });
        }

        await client.destroy();
        activeClients.delete(clientKey);
        qrCodes.delete(clientKey);

        await updateInstanceStatus(userId, sessionName, 'disconnected', null);

        console.log(`✅ ${clientKey} desconectado`);
        res.json({ success: true, message: 'Cliente desconectado' });
    } catch (error) {
        console.error('❌ Error desconectando:', error);
        res.status(500).json({ error: error.message });
    }
});

// Enviar mensaje de prueba
app.post('/api/instances/:userId/:sessionName/send-test', async (req, res) => {
    try {
        const { userId, sessionName } = req.params;
        const { phoneNumber, message } = req.body;
        const clientKey = `${userId}_${sessionName}`;

        const client = activeClients.get(clientKey);

        if (!client) {
            return res.status(404).json({ error: 'Cliente no encontrado' });
        }

        const chatId = phoneNumber.includes('@c.us') ? phoneNumber : `${phoneNumber}@c.us`;

        await client.sendMessage(chatId, message);

        console.log(`📤 Mensaje enviado a ${phoneNumber}`);
        res.json({ success: true, message: 'Mensaje enviado' });
    } catch (error) {
        console.error('❌ Error enviando mensaje:', error);
        res.status(500).json({ error: error.message });
    }
});

// Procesar mensaje según flujo
async function processFlowMessage(client, message, instanceId, userId, phoneNumber) {
    try {
        // Obtener el flujo activo de la instancia
        const [flows] = await db.execute(
            `SELECT wf.* FROM whatsapp_flows wf
             WHERE wf.whatsapp_instance_id = ? AND wf.is_active = 1
             LIMIT 1`,
            [instanceId]
        );

        if (flows.length === 0) {
            console.log(`⚠️ No hay flujo activo para instanceId: ${instanceId}`);
            return;
        }

        const flow = flows[0];
        console.log(`🔄 Procesando flujo ID: ${flow.id} para ${phoneNumber}`);

        // Obtener o crear conversación del usuario
        const [conversations] = await db.execute(
            `SELECT * FROM whatsapp_conversations
             WHERE whatsapp_flow_id = ? AND phone_number = ?`,
            [flow.id, phoneNumber]
        );

        let conversation;
        let isNewConversation = false;

        if (conversations.length === 0) {
            // Crear nueva conversación
            const [result] = await db.execute(
                `INSERT INTO whatsapp_conversations
                 (whatsapp_flow_id, phone_number, current_step_order, data, status, created_at, updated_at, last_interaction)
                 VALUES (?, ?, 0, '{}', 'active', NOW(), NOW(), NOW())`,
                [flow.id, phoneNumber]
            );
            conversation = { id: result.insertId, current_step_order: 0, data: {} };
            isNewConversation = true;
            console.log(`✨ Nueva conversación creada ID: ${conversation.id}`);
        } else {
            conversation = conversations[0];
            conversation.data = JSON.parse(conversation.data || '{}');
            
            // Si la conversación está completada, no procesar más
            if (conversation.current_step_order === -1) {
                console.log(`✅ Conversación ya completada, ignorando mensaje`);
                return;
            }
            
            console.log(`📝 Conversación existente ID: ${conversation.id}, paso actual: ${conversation.current_step_order}`);
        }

        const currentStepOrder = conversation.current_step_order;

        if (isNewConversation) {
            // Si es una nueva conversación, enviar el mensaje del paso 0 primero
            const [steps] = await db.execute(
                `SELECT * FROM whatsapp_flow_steps
                 WHERE whatsapp_flow_id = ? AND step_order = 0
                 ORDER BY step_order ASC LIMIT 1`,
                [flow.id]
            );

            if (steps.length > 0) {
                const firstStep = steps[0];
                console.log(`📤 Enviando mensaje inicial del paso 0`);
                await sendStepMessage(client, message.from, firstStep);
                
                // Guardar el mensaje enviado en BD
                await db.execute(
                    `INSERT INTO whatsapp_messages
                     (whatsapp_instance_id, phone_number, contact_name, direction, type, content, message_id, is_read, created_at, updated_at)
                     VALUES (?, ?, ?, 'outgoing', 'text', ?, ?, true, NOW(), NOW())`,
                    [instanceId, phoneNumber, null, firstStep.message_content, 'flow_' + Date.now()]
                );
            }
        } else {
            // Si ya hay una conversación, procesar la respuesta del usuario
            const [steps] = await db.execute(
                `SELECT * FROM whatsapp_flow_steps
                 WHERE whatsapp_flow_id = ? AND step_order = ?`,
                [flow.id, currentStepOrder]
            );

            if (steps.length === 0) {
                // No hay más pasos, finalizar
                console.log(`✅ Flujo completado para ${phoneNumber}`);
                await client.sendMessage(message.from, '✅ Gracias! Hemos finalizado.');
                await db.execute(
                    `UPDATE whatsapp_conversations SET current_step_order = -1, status = 'completed', updated_at = NOW() WHERE id = ?`,
                    [conversation.id]
                );
                return;
            }

            const currentStep = steps[0];

            // Guardar respuesta del usuario
            conversation.data[`step_${currentStepOrder}`] = message.body;

            await db.execute(
                `UPDATE whatsapp_conversations
                 SET data = ?, updated_at = NOW(), last_interaction = NOW()
                 WHERE id = ?`,
                [JSON.stringify(conversation.data), conversation.id]
            );

            console.log(`💾 Respuesta guardada para paso ${currentStepOrder}`);

            // Ejecutar acción del paso actual
            await executeStepAction(client, message, currentStep, conversation, userId, instanceId);

            // Avanzar al siguiente paso
            const nextStepOrder = currentStepOrder + 1;
            const [nextSteps] = await db.execute(
                `SELECT * FROM whatsapp_flow_steps
                 WHERE whatsapp_flow_id = ? AND step_order = ?
                 ORDER BY step_order ASC LIMIT 1`,
                [flow.id, nextStepOrder]
            );

            if (nextSteps.length > 0) {
                const nextStep = nextSteps[0];

                // Enviar mensaje del siguiente paso
                console.log(`📤 Enviando mensaje del paso ${nextStepOrder}`);
                await sendStepMessage(client, message.from, nextStep);
                
                // Guardar el mensaje enviado en BD
                await db.execute(
                    `INSERT INTO whatsapp_messages
                     (whatsapp_instance_id, phone_number, contact_name, direction, type, content, message_id, is_read, created_at, updated_at)
                     VALUES (?, ?, ?, 'outgoing', 'text', ?, ?, true, NOW(), NOW())`,
                    [instanceId, phoneNumber, null, nextStep.message_content, 'flow_' + Date.now()]
                );

                // Actualizar paso actual
                await db.execute(
                    `UPDATE whatsapp_conversations SET current_step_order = ?, updated_at = NOW(), last_interaction = NOW() WHERE id = ?`,
                    [nextStepOrder, conversation.id]
                );
            } else {
                // Flujo completado
                console.log(`✅ Flujo completado para ${phoneNumber}`);
                await client.sendMessage(message.from, '✅ Gracias por completar el formulario!');
                await db.execute(
                    `UPDATE whatsapp_conversations SET current_step_order = -1, status = 'completed', updated_at = NOW() WHERE id = ?`,
                    [conversation.id]
                );
            }
        }
    } catch (error) {
        console.error('❌ Error en processFlowMessage:', error);
        console.error('Stack:', error.stack);
        try {
            await client.sendMessage(message.from, '❌ Ocurrió un error. Por favor intenta de nuevo.');
        } catch (sendError) {
            console.error('Error enviando mensaje de error:', sendError);
        }
    }
}

// Ejecutar acción de un paso
async function executeStepAction(client, message, step, conversation, userId, instanceId) {
    const actionType = step.action_type;
    const actionData = JSON.parse(step.action_data || '{}');

    switch (actionType) {
        case 'send_text':
            // Ya se envió el texto en el paso anterior
            break;

        case 'send_cloned_product':
            // Enviar producto clonado
            if (actionData.cloned_ad_uuid) {
                await sendClonedProduct(client, message.from, actionData.cloned_ad_uuid, userId, instanceId);
            }
            break;

        case 'save_to_crm':
            // Guardar en CRM (implementar según necesidad)
            console.log('💾 Guardar en CRM:', conversation.data);
            break;

        default:
            console.log('⚠️ Acción no reconocida:', actionType);
    }
}

// Enviar mensaje de un paso
async function sendStepMessage(client, to, step) {
    const messageType = step.message_type;
    const messageContent = step.message_content;

    try {
        switch (messageType) {
            case 'text':
                await client.sendMessage(to, messageContent);
                break;

            case 'image':
                if (step.media_url) {
                    // En whatsapp-web.js se usa sendMessage con attachment
                    await client.sendMessage(to, {
                        body: messageContent,
                        media: step.media_url
                    });
                } else {
                    await client.sendMessage(to, messageContent);
                }
                break;

            case 'video':
                if (step.media_url) {
                    await client.sendMessage(to, {
                        body: messageContent,
                        media: step.media_url
                    });
                } else {
                    await client.sendMessage(to, messageContent);
                }
                break;

            default:
                await client.sendMessage(to, messageContent);
        }
    } catch (error) {
        console.error('❌ Error enviando mensaje del paso:', error);
        throw error;
    }
}

// Enviar producto clonado
async function sendClonedProduct(client, to, clonedAdUuid, userId, instanceId) {
    try {
        const [ads] = await db.execute(
            `SELECT * FROM cloned_ads WHERE uuid = ? AND user_id = ?`,
            [clonedAdUuid, userId]
        );

        if (ads.length === 0) {
            console.log('⚠️ Producto clonado no encontrado');
            return;
        }

        const ad = ads[0];

        // Enviar copy generado
        if (ad.generated_copy) {
            await client.sendMessage(to, ad.generated_copy);
            
            // Guardar mensaje en BD
            await db.execute(
                `INSERT INTO whatsapp_messages
                 (whatsapp_instance_id, phone_number, direction, type, content, message_id, is_read, created_at, updated_at)
                 VALUES (?, ?, 'outgoing', 'text', ?, ?, true, NOW(), NOW())`,
                [instanceId, to.replace('@c.us', ''), ad.generated_copy, 'product_' + Date.now()]
            );
        }

        // Enviar imagen si existe
        if (ad.image_path) {
            const imagePath = join(__dirname, '..', 'storage', 'app', 'public', ad.image_path);
            try {
                const fs = await import('fs/promises');
                await fs.access(imagePath);
                await client.sendMessage(to, {
                    body: ad.page_name || '',
                    media: imagePath
                });
            } catch (err) {
                console.log('⚠️ Imagen no encontrada:', imagePath);
            }
        }

        // Enviar video si existe
        if (ad.video_path) {
            const videoPath = join(__dirname, '..', 'storage', 'app', 'public', ad.video_path);
            try {
                const fs = await import('fs/promises');
                await fs.access(videoPath);
                await client.sendMessage(to, {
                    body: ad.page_name || '',
                    media: videoPath
                });
            } catch (err) {
                console.log('⚠️ Video no encontrado:', videoPath);
            }
        }

        // Enviar información del precio
        if (ad.price) {
            await client.sendMessage(to, `💰 Precio: $${ad.price}`);
        }
    } catch (error) {
        console.error('❌ Error enviando producto clonado:', error);
    }
}

// Iniciar servidor
async function startServer() {
    await connectDB();

    app.listen(PORT, () => {
        console.log(`
╔════════════════════════════════════════╗
║   🚀 WhatsApp Service (whatsapp-web.js) ║
║   📡 Puerto: ${PORT}                      ║
║   ✅ MySQL: Conectado                   ║
╚════════════════════════════════════════╝
        `);
    });
}

startServer();
