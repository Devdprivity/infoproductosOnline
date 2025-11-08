# Servicio WhatsApp con Venom Bot

## Inicio Rápido

```bash
# Instalar dependencias
npm install

# Iniciar servicio
npm start
```

## Proceso de Generación del QR

Cuando creas una nueva instancia de WhatsApp, el proceso es el siguiente:

1. **Laravel envía petición** → `/api/instances/create`
2. **Servicio Node.js inicia** → Navegador headless (Chromium)
3. **Primera vez**: Descarga Chromium (~150MB) - puede tardar 2-5 minutos
4. **Navegador se inicia** → Se conecta a WhatsApp Web
5. **QR se genera** → Disponible en `/api/instances/:userId/:sessionName/qr`
6. **Frontend hace polling** → Cada 3 segundos para obtener el QR

## Tiempos Esperados

- **Primera ejecución**: 2-5 minutos (descarga de Chromium)
- **Ejecuciones posteriores**: 10-30 segundos (iniciar navegador)
- **Generación del QR**: 5-15 segundos después de iniciar el navegador

## Logs a Observar

Cuando creas una instancia, deberías ver en la consola:

```
📥 Petición para crear instancia: 2_mi_whatsapp
🔄 Creando cliente para 2_mi_whatsapp...
🌐 Iniciando navegador headless para mi_whatsapp...
[venom-bot] Iniciando navegador...
[venom-bot] Navegador iniciado
📱 QR Code generado para mi_whatsapp (intento 1)
✅ Cliente 2_mi_whatsapp creado exitosamente
```

## Problemas Comunes

### 1. "Generando código QR..." por más de 1 minuto

**Causa**: Primera ejecución descargando Chromium o navegador lento al iniciar

**Solución**:
- Revisa los logs de la consola
- Espera pacientemente (puede tardar hasta 5 minutos la primera vez)
- Verifica que tienes espacio en disco (Chromium ocupa ~150MB)

### 2. QR nunca aparece

**Causa**: Error al iniciar el navegador headless

**Solución**:
```bash
# Detén el servicio (CTRL+C)
# Elimina tokens antiguos
rm -rf tokens/*
# Reinicia el servicio
npm start
```

### 3. "Error: Access denied for user 'root'@'localhost'"

**Causa**: Credenciales incorrectas de MySQL en `.env`

**Solución**:
Edita `whatsapp-service/.env` con las credenciales correctas:
```env
DB_HOST=127.0.0.1
DB_DATABASE=Infoproductos
DB_USER=root
DB_PASSWORD=tu_password
```

### 4. QR Code vence antes de escanearlo

**Causa**: El QR de WhatsApp expira después de ~60 segundos

**Solución**:
- Click en "Generar Nuevo QR" en la interfaz
- O recarga la página

## Estructura de Archivos

```
whatsapp-service/
├── index.js          # Servidor principal
├── package.json      # Dependencias
├── .env             # Configuración
├── tokens/          # Sesiones de WhatsApp (se crea automáticamente)
└── README.md        # Este archivo
```

## Variables de Entorno

```env
PORT=3001                    # Puerto del servicio
DB_HOST=127.0.0.1           # Host de MySQL
DB_PORT=3306                # Puerto de MySQL
DB_DATABASE=Infoproductos   # Nombre de la base de datos
DB_USER=root                # Usuario de MySQL
DB_PASSWORD=root            # Contraseña de MySQL
```

## Endpoints API

### GET /health
Verifica que el servicio está activo
```bash
curl http://localhost:3001/health
```

### POST /api/instances/create
Crea una nueva instancia de WhatsApp
```bash
curl -X POST http://localhost:3001/api/instances/create \
  -H "Content-Type: application/json" \
  -d '{"userId": 1, "sessionName": "test"}'
```

### GET /api/instances/:userId/:sessionName/qr
Obtiene el código QR
```bash
curl http://localhost:3001/api/instances/1/test/qr
```

### GET /api/instances/:userId/:sessionName/status
Verifica el estado de la instancia
```bash
curl http://localhost:3001/api/instances/1/test/status
```

### POST /api/instances/:userId/:sessionName/disconnect
Desconecta la instancia
```bash
curl -X POST http://localhost:3001/api/instances/1/test/disconnect
```

## Reiniciar el Servicio

Si algo no funciona correctamente:

```bash
# 1. Detén el servicio (CTRL+C)
# 2. Limpia los tokens (opcional, borra sesiones)
rm -rf tokens/*
# 3. Reinicia
npm start
```

## Verificar que Funciona

```bash
# 1. Verifica que el servicio está activo
curl http://localhost:3001/health

# 2. Mira los logs en la consola
# Deberías ver: "🚀 Servidor Venom Bot corriendo en puerto 3001"
```

## Troubleshooting Avanzado

### Ver procesos de Chromium
```bash
# Windows
tasklist | findstr chrome

# Linux/Mac
ps aux | grep chrome
```

### Verificar puerto en uso
```bash
# Windows
netstat -ano | findstr :3001

# Linux/Mac
lsof -i :3001
```

## Soporte

Si tienes problemas:
1. Revisa los logs de la consola del servicio
2. Verifica el archivo `storage/logs/laravel.log` en Laravel
3. Asegúrate de que MySQL está corriendo
4. Revisa que el puerto 3001 esté libre
