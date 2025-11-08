import express from 'express';
import cors from 'cors';
import dotenv from 'dotenv';
import QRCode from 'qrcode';
import venom from 'venom-bot';
import mysql from 'mysql2/promise';
import { fileURLToPath } from 'url';
import { dirname, join } from 'path';
import fs from 'fs/promises';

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
    host: process.env.DB_HOST || 'localhost',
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
    } catch (error) {
        console.error('Error actualizando estado de instancia:', error);
    }
}

// Crear cliente de Venom para un usuario
async function createClient(userId, sessionName) {
    const clientKey = `${userId}_${sessionName}`;

    if (activeClients.has(clientKey)) {
        console.log(`Cliente ${clientKey} ya existe`);
        return activeClients.get(clientKey);
    }

    console.log(`🔄 Creando cliente para ${clientKey}...`);

    try {
        console.log(`🌐 Iniciando navegador headless para ${sessionName}...`);

        const client = await venom.create(
            sessionName,
            (base64Qr, asciiQR, attempts, urlCode) => {
                console.log(`📱 QR Code generado para ${sessionName} (intento ${attempts})`);
                qrCodes.set(clientKey, base64Qr);
                updateInstanceStatus(userId, sessionName, 'qr_pending', base64Qr);
            },
            (statusSession, session) => {
                console.log(`📊 Status ${clientKey}: ${statusSession}`);

                if (statusSession === 'isLogged') {
                    console.log(`✅ ${clientKey} conectado exitosamente`);
                    updateInstanceStatus(userId, sessionName, 'connected', null);
                    qrCodes.delete(clientKey);
                } else if (statusSession === 'qrReadFail') {
                    console.log(`⚠️ ${clientKey} falló al leer QR`);
                    updateInstanceStatus(userId, sessionName, 'qr_failed', null);
                } else if (statusSession === 'notLogged') {
                    console.log(`🔴 ${clientKey} desconectado`);
                    updateInstanceStatus(userId, sessionName, 'disconnected', null);
                }
            },
            {
                folderNameToken: join(__dirname, 'tokens'),
                headless: true,
                useChrome: false,
                logQR: false,
                browserArgs: [
                    '--no-sandbox',
                    '--disable-setuid-sandbox',
                    '--disable-dev-shm-usage',
                    '--disable-accelerated-2d-canvas',
                    '--no-first-run',
                    '--no-zygote',
                    '--disable-gpu'
                ]
            }
        );

        activeClients.set(clientKey, client);
        console.log(`✅ Cliente ${clientKey} creado exitosamente`);

        // Configurar listeners de mensajes
        await setupMessageListeners(client, userId, sessionName);

        return client;
    } catch (error) {
        console.error(`❌ Error creando cliente ${clientKey}:`, error);
        console.error(`Stack trace:`, error.stack);
        console.error(`Error name:`, error.name);
        console.error(`Error message:`, error.message);
        await updateInstanceStatus(userId, sessionName, 'error', null);
        throw error;
    }
}

// Configurar listeners de mensajes
async function setupMessageListeners(client, userId, sessionName) {
    client.onMessage(async (message) => {
        try {
            if (message.isGroupMsg) return; // Ignorar grupos por ahora

            console.log(`📩 Mensaje recibido de ${message.from}: ${message.body}`);

            // Obtener el flujo activo del usuario
            const [flows] = await db.execute(
                `SELECT wf.* FROM whatsapp_flows wf
                 INNER JOIN whatsapp_instances wi ON wi.id = wf.whatsapp_instance_id
                 WHERE wi.user_id = ? AND wi.session_name = ? AND wf.is_active = 1
                 LIMIT 1`,
                [userId, sessionName]
            );

            if (flows.length === 0) {
                // No hay flujo activo, responder mensaje por defecto
                await client.sendText(message.from, '👋 Hola! Este es un bot automatizado.');
                return;
            }

            const flow = flows[0];

            // Procesar mensaje según el flujo
            await processFlowMessage(client, message, flow, userId);
        } catch (error) {
            console.error('Error procesando mensaje:', error);
        }
    });
}

// Procesar mensaje según flujo
async function processFlowMessage(client, message, flow, userId) {
    try {
        // Obtener o crear conversación del usuario
        const phoneNumber = message.from.replace('@c.us', '');

        const [conversations] = await db.execute(
            `SELECT * FROM whatsapp_conversations
             WHERE whatsapp_flow_id = ? AND phone_number = ?`,
            [flow.id, phoneNumber]
        );

        let conversation;
        let currentStepOrder = 0;

        if (conversations.length === 0) {
            // Crear nueva conversación
            const [result] = await db.execute(
                `INSERT INTO whatsapp_conversations
                 (whatsapp_flow_id, phone_number, current_step_order, data, created_at, updated_at)
                 VALUES (?, ?, 0, '{}', NOW(), NOW())`,
                [flow.id, phoneNumber]
            );
            conversation = { id: result.insertId, current_step_order: 0, data: {} };
        } else {
            conversation = conversations[0];
            currentStepOrder = conversation.current_step_order;
            conversation.data = JSON.parse(conversation.data || '{}');
        }

        // Obtener paso actual
        const [steps] = await db.execute(
            `SELECT * FROM whatsapp_flow_steps
             WHERE whatsapp_flow_id = ? AND step_order = ?`,
            [flow.id, currentStepOrder]
        );

        if (steps.length === 0) {
            // No hay más pasos, finalizar
            await client.sendText(message.from, '✅ Gracias! Hemos finalizado.');
            await db.execute(
                `UPDATE whatsapp_conversations SET current_step_order = -1 WHERE id = ?`,
                [conversation.id]
            );
            return;
        }

        const currentStep = steps[0];

        // Guardar respuesta del usuario
        conversation.data[`step_${currentStepOrder}`] = message.body;

        await db.execute(
            `UPDATE whatsapp_conversations
             SET data = ?, updated_at = NOW()
             WHERE id = ?`,
            [JSON.stringify(conversation.data), conversation.id]
        );

        // Ejecutar acción del paso actual
        await executeStepAction(client, message, currentStep, conversation, userId);

        // Avanzar al siguiente paso
        const nextStepOrder = currentStepOrder + 1;
        const [nextSteps] = await db.execute(
            `SELECT * FROM whatsapp_flow_steps
             WHERE whatsapp_flow_id = ? AND step_order = ?`,
            [flow.id, nextStepOrder]
        );

        if (nextSteps.length > 0) {
            const nextStep = nextSteps[0];

            // Enviar mensaje del siguiente paso
            await sendStepMessage(client, message.from, nextStep, userId);

            // Actualizar paso actual
            await db.execute(
                `UPDATE whatsapp_conversations SET current_step_order = ? WHERE id = ?`,
                [nextStepOrder, conversation.id]
            );
        } else {
            // Flujo completado
            await client.sendText(message.from, '✅ Gracias por completar el formulario!');
            await db.execute(
                `UPDATE whatsapp_conversations SET current_step_order = -1 WHERE id = ?`,
                [conversation.id]
            );
        }
    } catch (error) {
        console.error('Error en processFlowMessage:', error);
        await client.sendText(message.from, '❌ Ocurrió un error. Por favor intenta de nuevo.');
    }
}

// Ejecutar acción de un paso
async function executeStepAction(client, message, step, conversation, userId) {
    const actionType = step.action_type;
    const actionData = JSON.parse(step.action_data || '{}');

    switch (actionType) {
        case 'send_text':
            // Ya se envió el texto en el paso anterior
            break;

        case 'send_cloned_product':
            // Enviar producto clonado
            if (actionData.cloned_ad_uuid) {
                await sendClonedProduct(client, message.from, actionData.cloned_ad_uuid, userId);
            }
            break;

        case 'save_to_crm':
            // Guardar en CRM (implementar según necesidad)
            console.log('Guardar en CRM:', conversation.data);
            break;

        default:
            console.log('Acción no reconocida:', actionType);
    }
}

// Enviar mensaje de un paso
async function sendStepMessage(client, to, step, userId) {
    const messageType = step.message_type;
    const messageContent = step.message_content;

    switch (messageType) {
        case 'text':
            await client.sendText(to, messageContent);
            break;

        case 'image':
            if (step.media_url) {
                await client.sendImage(to, step.media_url, 'image', messageContent);
            }
            break;

        case 'video':
            if (step.media_url) {
                await client.sendVideoAsGif(to, step.media_url, 'video', messageContent);
            }
            break;

        default:
            await client.sendText(to, messageContent);
    }
}

// Enviar producto clonado
async function sendClonedProduct(client, to, clonedAdUuid, userId) {
    try {
        const [ads] = await db.execute(
            `SELECT * FROM cloned_ads WHERE uuid = ? AND user_id = ?`,
            [clonedAdUuid, userId]
        );

        if (ads.length === 0) {
            console.log('Producto clonado no encontrado');
            return;
        }

        const ad = ads[0];

        // Enviar copy generado
        if (ad.generated_copy) {
            await client.sendText(to, ad.generated_copy);
        }

        // Enviar imagen si existe
        if (ad.image_path) {
            const imagePath = join(__dirname, '..', 'storage', 'app', 'public', ad.image_path);
            try {
                await fs.access(imagePath);
                await client.sendImage(to, imagePath, 'product-image', ad.page_name || '');
            } catch (err) {
                console.log('Imagen no encontrada:', imagePath);
            }
        }

        // Enviar video si existe
        if (ad.video_path) {
            const videoPath = join(__dirname, '..', 'storage', 'app', 'public', ad.video_path);
            try {
                await fs.access(videoPath);
                await client.sendVideoAsGif(to, videoPath, 'product-video', ad.page_name || '');
            } catch (err) {
                console.log('Video no encontrado:', videoPath);
            }
        }

        // Enviar información del precio
        if (ad.price) {
            await client.sendText(to, `💰 Precio: $${ad.price}`);
        }
    } catch (error) {
        console.error('Error enviando producto clonado:', error);
    }
}

// ==================== RUTAS API ====================

// Healthcheck
app.get('/health', (req, res) => {
    res.json({ status: 'ok', timestamp: new Date().toISOString() });
});

// Crear instancia
app.post('/api/instances/create', async (req, res) => {
    try {
        const { userId, sessionName } = req.body;

        if (!userId || !sessionName) {
            return res.status(400).json({ error: 'userId y sessionName son requeridos' });
        }

        console.log(`📥 Petición para crear instancia: ${userId}_${sessionName}`);

        // Crear cliente de forma asíncrona (no bloqueante)
        createClient(userId, sessionName).catch(error => {
            console.error(`Error creando cliente ${userId}_${sessionName}:`, error);
        });

        // Responder inmediatamente
        res.json({
            success: true,
            message: 'Cliente en proceso de creación. El QR se generará en unos segundos.',
        });
    } catch (error) {
        console.error('Error en /api/instances/create:', error);
        res.status(500).json({ error: error.message });
    }
});

// Obtener QR
app.get('/api/instances/:userId/:sessionName/qr', async (req, res) => {
    try {
        const { userId, sessionName } = req.params;
        const clientKey = `${userId}_${sessionName}`;

        const qrCode = qrCodes.get(clientKey);

        if (!qrCode) {
            return res.status(404).json({ error: 'QR no disponible' });
        }

        res.json({ qrCode });
    } catch (error) {
        console.error('Error obteniendo QR:', error);
        res.status(500).json({ error: error.message });
    }
});

// Verificar estado de la instancia
app.get('/api/instances/:userId/:sessionName/status', async (req, res) => {
    try {
        const { userId, sessionName } = req.params;
        const clientKey = `${userId}_${sessionName}`;

        const client = activeClients.get(clientKey);

        if (!client) {
            return res.json({ status: 'inactive', connected: false });
        }

        const isConnected = await client.getConnectionState();

        res.json({
            status: 'active',
            connected: isConnected === 'CONNECTED',
            connectionState: isConnected
        });
    } catch (error) {
        console.error('Error verificando estado:', error);
        res.status(500).json({ error: error.message });
    }
});

// Desconectar instancia
app.post('/api/instances/:userId/:sessionName/disconnect', async (req, res) => {
    try {
        const { userId, sessionName } = req.params;
        const clientKey = `${userId}_${sessionName}`;

        const client = activeClients.get(clientKey);

        if (!client) {
            return res.status(404).json({ error: 'Cliente no encontrado' });
        }

        await client.close();
        activeClients.delete(clientKey);
        qrCodes.delete(clientKey);

        await updateInstanceStatus(userId, sessionName, 'disconnected', null);

        res.json({ success: true, message: 'Cliente desconectado' });
    } catch (error) {
        console.error('Error desconectando:', error);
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

        const formattedNumber = phoneNumber.includes('@c.us')
            ? phoneNumber
            : `${phoneNumber}@c.us`;

        await client.sendText(formattedNumber, message);

        res.json({ success: true, message: 'Mensaje enviado' });
    } catch (error) {
        console.error('Error enviando mensaje:', error);
        res.status(500).json({ error: error.message });
    }
});

// Iniciar servidor
async function startServer() {
    await connectDB();

    app.listen(PORT, () => {
        console.log(`🚀 Servidor Venom Bot corriendo en puerto ${PORT}`);
    });
}

startServer();
