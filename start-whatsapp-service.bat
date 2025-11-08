@echo off
echo ====================================
echo Iniciando Servicio WhatsApp Venom
echo ====================================
echo.

cd whatsapp-service

if not exist node_modules (
    echo Instalando dependencias...
    call npm install
)

if not exist .env (
    echo Copiando archivo .env.example a .env
    copy .env.example .env
    echo.
    echo IMPORTANTE: Edita whatsapp-service/.env con tu configuracion
    pause
)

echo.
echo Servicio corriendo en http://localhost:3001
echo.
echo Presiona Ctrl+C para detener el servicio
echo.

npm start
