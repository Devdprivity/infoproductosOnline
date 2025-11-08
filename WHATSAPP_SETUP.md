# WhatsApp Automation - Guía de Configuración

## Descripción General

Este sistema de automatización de WhatsApp permite crear instancias de WhatsApp individuales para cada usuario, configurar flujos de atención automatizados y enviar productos clonados (copy, imágenes y videos) a través de WhatsApp, similar a sistemas como Kommo.

### Características Principales

- ✅ **Instancias Múltiples**: Cada usuario puede tener su propia instancia de WhatsApp
- ✅ **Conexión por QR**: Configuración simple mediante escaneo de código QR
- ✅ **Flujos de Atención**: Crea chatbots con múltiples pasos
- ✅ **Productos Clonados**: Envía anuncios clonados con copy, imágenes y videos
- ✅ **Respuestas Automáticas**: Mensajes automáticos basados en palabras clave
- ✅ **Gestión de Conversaciones**: Tracking de todas las conversaciones

## Arquitectura

El sistema consta de dos partes:

1. **Laravel Backend**: API y gestión de datos
2. **Node.js Service (Venom Bot)**: Manejo de conexiones WhatsApp

```
┌─────────────────┐         ┌──────────────────┐         ┌─────────────┐
│  React Frontend │ ◄─────► │  Laravel Backend │ ◄─────► │   MySQL DB  │
└─────────────────┘         └──────────────────┘         └─────────────┘
                                      │
                                      │ HTTP
                                      ▼
                            ┌──────────────────┐
                            │ Node.js + Venom  │
                            │   (Puerto 3001)  │
                            └──────────────────┘
                                      │
                                      ▼
                            ┌──────────────────┐
                            │    WhatsApp Web  │
                            └──────────────────┘
```

## Instalación

### Paso 1: Instalar Dependencias del Servicio Node.js

```bash
cd whatsapp-service
npm install
```

### Paso 2: Configurar Variables de Entorno

Edita el archivo `whatsapp-service/.env`:

```env
PORT=3001
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=infoproductos
DB_USER=root
DB_PASSWORD=tu_password

LARAVEL_API_URL=http://localhost:8000
LARAVEL_API_KEY=your-api-key-here
```

### Paso 3: Configurar Laravel

Agrega esta línea a tu `.env` principal de Laravel:

```env
VENOM_SERVICE_URL=http://localhost:3001
```

### Paso 4: Ejecutar las Migraciones

Las migraciones ya están ejecutadas, pero si necesitas ejecutarlas nuevamente:

```bash
php artisan migrate
```

## Iniciar los Servicios

### Opción 1: Iniciar Todo en Paralelo (Recomendado)

```bash
# Terminal 1: Laravel + Queue + Vite
composer dev

# Terminal 2: Servicio WhatsApp
cd whatsapp-service
npm start
```

### Opción 2: Iniciar Servicios Separadamente

```bash
# Terminal 1: Laravel
php artisan serve

# Terminal 2: Queue (necesario para procesamiento asíncrono)
php artisan queue:listen

# Terminal 3: Vite (frontend)
npm run dev

# Terminal 4: Servicio WhatsApp
cd whatsapp-service
npm start
```

## Uso del Sistema

### 1. Crear una Instancia de WhatsApp

1. Ve a **WhatsApp** en el menú principal
2. Click en **"Nueva Instancia"**
3. Ingresa un nombre único (ej: `ventas_principal`)
4. Click en **"Crear"**

### 2. Conectar con QR

1. Después de crear la instancia, serás redirigido a la página de detalles
2. Espera a que se genere el código QR (unos segundos)
3. Abre WhatsApp en tu teléfono
4. Ve a **Configuración → Dispositivos vinculados**
5. Toca **"Vincular un dispositivo"**
6. Escanea el código QR mostrado en la pantalla
7. La instancia cambiará a estado **"Conectado"** ✅

### 3. Crear un Flujo de Atención

1. En la instancia conectada, click en **"Flujos"**
2. Click en **"Nuevo Flujo"**
3. Completa los datos:
   - **Nombre**: Ej: "Atención de Ventas"
   - **Descripción**: Breve descripción del flujo
   - **Palabra Clave**: (Opcional) Ej: "VENTAS" para activar este flujo
   - **Flujo Predeterminado**: Marca si quieres que sea el flujo por defecto
4. Click en **"Crear Flujo"**

### 4. Configurar Pasos del Flujo

1. En el editor de flujo, click en **"Agregar Paso"**
2. Configura cada paso:

   **Ejemplo - Paso 1: Bienvenida**
   - Nombre: "Mensaje de Bienvenida"
   - Tipo de Mensaje: "Texto"
   - Contenido: "¡Hola! 👋 Bienvenido a nuestro servicio. ¿En qué puedo ayudarte?"
   - Acción: "Ninguna"

   **Ejemplo - Paso 2: Enviar Producto**
   - Nombre: "Enviar Producto Destacado"
   - Tipo de Mensaje: "Texto"
   - Contenido: "Te comparto nuestro producto estrella:"
   - Acción: **"Enviar Producto Clonado"**
   - Selecciona el producto clonado de la lista

   > 💡 **Nota**: El sistema enviará automáticamente el copy generado, la imagen y el video del producto seleccionado.

3. Click en **"Crear Paso"**
4. Repite para agregar más pasos

### 5. Activar el Flujo

1. En la configuración del flujo, marca **"Flujo Activo"**
2. Click en **"Guardar Configuración"**

## Cómo Funciona

### Flujo de Conversación

```
Usuario envía mensaje
       │
       ▼
¿Hay palabra clave?  ──Sí──► Activa flujo específico
       │
      No
       │
       ▼
Usa flujo predeterminado
       │
       ▼
Ejecuta pasos en orden:
  1. Envía mensaje (texto/imagen/video)
  2. Ejecuta acción (si hay)
     - send_cloned_product: Envía copy + imagen + video
     - save_to_crm: Guarda datos
     - webhook: Llama API externa
  3. Espera respuesta del usuario
  4. Avanza al siguiente paso
```

### Envío de Productos Clonados

Cuando se configura la acción **"Enviar Producto Clonado"**:

1. ✅ Se envía el **copy generado** como mensaje de texto
2. ✅ Se envía la **imagen** del producto (si existe)
3. ✅ Se envía el **video** del producto (si existe)
4. ✅ Se envía el **precio** (si está configurado)

Esto permite compartir productos completos de forma automática, similar a como funciona Kommo.

## Tipos de Mensajes

### 1. Texto
Mensaje simple de texto. Soporta emojis y saltos de línea.

### 2. Imagen
Envía una imagen. Necesitas proporcionar la URL de la imagen.

### 3. Video
Envía un video. Necesitas proporcionar la URL del video.

### 4. Documento
Envía un archivo/documento.

## Tipos de Acciones

### 1. Ninguna
Solo envía el mensaje, sin acción adicional.

### 2. Enviar Texto
Envía un texto adicional después del mensaje principal.

### 3. **Enviar Producto Clonado** ⭐
La acción más importante. Selecciona un producto de tu biblioteca de anuncios clonados y se enviará automáticamente:
- Copy generado
- Imagen del producto
- Video del producto
- Precio

### 4. Guardar en CRM
Guarda los datos de la conversación (para integración futura con CRM).

### 5. Webhook
Llama a una API externa con los datos de la conversación.

## Ejemplo de Flujo Completo

### Flujo: "Venta de Producto Digital"

**Paso 1: Bienvenida**
- Tipo: Texto
- Mensaje: "¡Hola! 👋 Gracias por contactarnos. ¿Te interesa conocer nuestro producto?"
- Acción: Ninguna

**Paso 2: Presentar Producto**
- Tipo: Texto
- Mensaje: "Perfecto! Te muestro lo que tenemos:"
- Acción: Enviar Producto Clonado → Seleccionar producto

**Paso 3: Solicitar Datos**
- Tipo: Texto
- Mensaje: "¿Cuál es tu correo electrónico para enviarte más información?"
- Acción: Guardar en CRM

**Paso 4: Despedida**
- Tipo: Texto
- Mensaje: "¡Gracias! Te contactaremos pronto a tu correo. 📧"
- Acción: Ninguna

## Monitoreo y Conversaciones

### Ver Conversaciones Activas

1. Ve a **Flujos** de una instancia
2. Click en **"Chats"** en el flujo deseado
3. Verás todas las conversaciones:
   - 🟢 **Activas**: En proceso
   - ✅ **Completadas**: Finalizadas
   - ⚠️ **Abandonadas**: Sin respuesta

### Datos de Conversación

Cada conversación guarda:
- Número de teléfono
- Nombre del contacto
- Paso actual
- Respuestas del usuario
- Estado
- Última interacción

## Troubleshooting

### QR No se genera

1. Verifica que el servicio Node.js esté corriendo (`http://localhost:3001`)
2. Revisa los logs en la terminal del servicio Node.js
3. Reinicia el servicio: `cd whatsapp-service && npm start`

### Instancia no se conecta

1. Asegúrate de escanear el QR en menos de 60 segundos
2. Verifica que WhatsApp en tu teléfono esté actualizado
3. Intenta generar un nuevo QR (botón "Generar Nuevo QR")

### Mensajes no se envían

1. Verifica que la instancia esté en estado **"Conectado"**
2. Revisa que el flujo esté **activo**
3. Verifica los logs del servicio Node.js para errores

### Producto clonado no se envía

1. Verifica que el producto tenga:
   - Copy generado
   - Rutas correctas a imagen/video
2. Verifica que los archivos existan en `storage/app/public/`

## Estructura de Base de Datos

### Tablas Creadas

1. **whatsapp_instances**: Instancias de WhatsApp por usuario
2. **whatsapp_flows**: Flujos de atención
3. **whatsapp_flow_steps**: Pasos de cada flujo
4. **whatsapp_conversations**: Conversaciones activas

## Comandos Útiles

```bash
# Ver logs del servicio WhatsApp
cd whatsapp-service
npm start

# Limpiar tokens de WhatsApp (si hay problemas)
rm -rf whatsapp-service/tokens/*

# Ver cola de Laravel
php artisan queue:listen

# Reiniciar todo el stack
# CTRL+C en todas las terminales, luego:
composer dev
cd whatsapp-service && npm start
```

## Seguridad

- Las instancias de WhatsApp están vinculadas a usuarios específicos
- Cada usuario solo puede ver y gestionar sus propias instancias
- Los códigos QR expiran automáticamente
- Las conexiones son seguras a través de Venom Bot

## Próximas Mejoras

- [ ] Integración con CRM completo
- [ ] Estadísticas de conversiones
- [ ] Templates de flujos predefinidos
- [ ] Envío masivo programado
- [ ] Webhooks configurables
- [ ] Respuestas con IA (GPT)

## Soporte

Para problemas o preguntas, revisa los logs en:
- Laravel: `storage/logs/laravel.log`
- Node.js: Output en terminal del servicio

---

**¡Listo!** Ya tienes WhatsApp Automation completamente configurado. 🎉
