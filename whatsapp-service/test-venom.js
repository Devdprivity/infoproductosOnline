import venom from 'venom-bot';
import { fileURLToPath } from 'url';
import { dirname, join } from 'path';

const __filename = fileURLToPath(import.meta.url);
const __dirname = dirname(__filename);

console.log('🧪 Iniciando test de Venom Bot...');
console.log('📁 Directorio actual:', __dirname);
console.log('📂 Carpeta tokens:', join(__dirname, 'tokens'));

async function testVenom() {
    try {
        console.log('🔄 Intentando crear cliente de prueba...');

        const client = await venom.create(
            'test-session',
            (base64Qr, asciiQR, attempts) => {
                console.log(`✅ QR generado! (intento ${attempts})`);
                console.log('📱 QR base64 length:', base64Qr.length);
            },
            (statusSession) => {
                console.log(`📊 Status: ${statusSession}`);
            },
            {
                folderNameToken: join(__dirname, 'tokens'),
                headless: true,
                useChrome: false,
                logQR: true,
                browserArgs: [
                    '--no-sandbox',
                    '--disable-setuid-sandbox',
                    '--disable-dev-shm-usage',
                ]
            }
        );

        console.log('✅ Cliente creado exitosamente!');
        console.log('🔍 Cliente info:', typeof client);

        // Cerrar después de 5 segundos
        setTimeout(async () => {
            console.log('🔚 Cerrando cliente...');
            await client.close();
            process.exit(0);
        }, 5000);

    } catch (error) {
        console.error('❌ Error en test:', error);
        console.error('📋 Stack:', error.stack);
        console.error('🏷️  Name:', error.name);
        console.error('💬 Message:', error.message);
        process.exit(1);
    }
}

testVenom();
