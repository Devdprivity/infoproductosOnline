<?php

namespace App\Jobs;

use App\Models\AdSearch;
use App\Services\ApifyService;
use App\Services\FacebookAdsService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ProcessFacebookAdsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $timeout = 300; // 5 minutos máximo
    public $tries = 3;

    private array $searchData;
    private int $adSearchId;

    /**
     * Create a new job instance.
     */
    public function __construct(array $searchData, int $adSearchId)
    {
        $this->searchData = $searchData;
        $this->adSearchId = $adSearchId;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        Log::info("🚀 Iniciando Job de Facebook Ads para búsqueda ID: {$this->adSearchId}");

        try {
            // Actualizar estado de la búsqueda
            $adSearch = AdSearch::find($this->adSearchId);
            if ($adSearch) {
                $adSearch->update(['status' => 'processing']);
            }

            // Procesar con ApifyService optimizado
            $apifyService = new ApifyService();
            $results = $apifyService->getAdsDataOptimized($this->searchData);

            // Guardar resultados
            $facebookAdsService = new FacebookAdsService();
            $facebookAdsService->saveAdsData($results, $this->adSearchId);

            // Actualizar estado final
            if ($adSearch) {
                $adSearch->update([
                    'status' => 'completed',
                    'results_count' => count($results),
                    'completed_at' => now()
                ]);
            }

            Log::info("✅ Job completado exitosamente: {$this->adSearchId}");

        } catch (\Exception $e) {
            Log::error("❌ Error en Job Facebook Ads: {$e->getMessage()}");
            
            // Actualizar estado de error
            $adSearch = AdSearch::find($this->adSearchId);
            if ($adSearch) {
                $adSearch->update([
                    'status' => 'failed',
                    'error_message' => $e->getMessage()
                ]);
            }

            throw $e; // Re-lanzar para que Laravel maneje el retry
        }
    }

    /**
     * Handle a job failure.
     */
    public function failed(\Throwable $exception): void
    {
        Log::error("💥 Job Facebook Ads falló definitivamente: {$exception->getMessage()}");
        
        $adSearch = AdSearch::find($this->adSearchId);
        if ($adSearch) {
            $adSearch->update([
                'status' => 'failed',
                'error_message' => $exception->getMessage()
            ]);
        }
    }
}
