<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class VenomService
{
    protected $baseUrl;

    public function __construct()
    {
        $this->baseUrl = config('services.venom.url', 'http://localhost:3001');
    }

    /**
     * Crear una nueva instancia de WhatsApp
     */
    public function createInstance(int $userId, string $sessionName): array
    {
        try {
            $response = Http::timeout(30)->post("{$this->baseUrl}/api/instances/create", [
                'userId' => $userId,
                'sessionName' => $sessionName,
            ]);

            if ($response->successful()) {
                return [
                    'success' => true,
                    'data' => $response->json(),
                ];
            }

            return [
                'success' => false,
                'error' => $response->json()['error'] ?? 'Error desconocido',
            ];
        } catch (\Exception $e) {
            Log::error('Error creando instancia de WhatsApp', [
                'userId' => $userId,
                'sessionName' => $sessionName,
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Obtener código QR de una instancia
     */
    public function getQRCode(int $userId, string $sessionName): ?string
    {
        try {
            $response = Http::timeout(10)->get("{$this->baseUrl}/api/instances/{$userId}/{$sessionName}/qr");

            if ($response->successful()) {
                return $response->json()['qrCode'] ?? null;
            }

            return null;
        } catch (\Exception $e) {
            Log::error('Error obteniendo QR code', [
                'userId' => $userId,
                'sessionName' => $sessionName,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Verificar estado de la instancia
     */
    public function getInstanceStatus(int $userId, string $sessionName): array
    {
        try {
            $response = Http::timeout(10)->get("{$this->baseUrl}/api/instances/{$userId}/{$sessionName}/status");

            if ($response->successful()) {
                return $response->json();
            }

            return [
                'status' => 'error',
                'connected' => false,
            ];
        } catch (\Exception $e) {
            Log::error('Error verificando estado de instancia', [
                'userId' => $userId,
                'sessionName' => $sessionName,
                'error' => $e->getMessage(),
            ]);

            return [
                'status' => 'error',
                'connected' => false,
            ];
        }
    }

    /**
     * Desconectar una instancia
     */
    public function disconnectInstance(int $userId, string $sessionName): bool
    {
        try {
            $response = Http::timeout(30)->post("{$this->baseUrl}/api/instances/{$userId}/{$sessionName}/disconnect");

            return $response->successful();
        } catch (\Exception $e) {
            Log::error('Error desconectando instancia', [
                'userId' => $userId,
                'sessionName' => $sessionName,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Enviar mensaje de prueba
     */
    public function sendTestMessage(int $userId, string $sessionName, string $phoneNumber, string $message): array
    {
        try {
            $response = Http::timeout(30)->post("{$this->baseUrl}/api/instances/{$userId}/{$sessionName}/send-test", [
                'phoneNumber' => $phoneNumber,
                'message' => $message,
            ]);

            if ($response->successful()) {
                return [
                    'success' => true,
                    'message' => 'Mensaje enviado correctamente',
                ];
            }

            return [
                'success' => false,
                'error' => $response->json()['error'] ?? 'Error desconocido',
            ];
        } catch (\Exception $e) {
            Log::error('Error enviando mensaje de prueba', [
                'userId' => $userId,
                'sessionName' => $sessionName,
                'phoneNumber' => $phoneNumber,
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Verificar salud del servicio
     */
    public function healthCheck(): bool
    {
        try {
            $response = Http::timeout(5)->get("{$this->baseUrl}/health");

            return $response->successful();
        } catch (\Exception $e) {
            Log::error('Error en health check de Venom service', [
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }
}
