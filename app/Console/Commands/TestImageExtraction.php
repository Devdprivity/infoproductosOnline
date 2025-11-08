<?php

namespace App\Console\Commands;

use App\Models\AdSearch;
use App\Models\FacebookAd;
use App\Services\FacebookAdsService;
use App\Services\ApifyService;
use Illuminate\Console\Command;

class TestImageExtraction extends Command
{
    protected $signature = 'ads:test-images';
    protected $description = 'Test image extraction with a small search';

    public function handle(ApifyService $apifyService)
    {
        $this->info("🧪 Probando extracción de imágenes...");
        
        // Crear una búsqueda pequeña de prueba
        $params = [
            'selectedKeywords' => ['recetas'],
            'countries' => ['VE'],
            'dataSource' => 'apify'
        ];
        
        $facebookAdsService = new FacebookAdsService($apifyService);
        
        try {
            // Crear registro de búsqueda
            $adSearch = $facebookAdsService->createSearchRecord($params, auth()->id());
            $this->info("✅ Búsqueda creada: ID {$adSearch->id}");
            
            // Procesar búsqueda
            $facebookAdsService->processSearchDirectly($params, $adSearch->id);
            
            // Verificar resultados
            $ads = FacebookAd::where('ad_search_id', $adSearch->id)->get();
            $adsWithImages = $ads->whereNotNull('ad_image_url');
            
            $this->info("📊 Resultados:");
            $this->info("   Total anuncios: {$ads->count()}");
            $this->info("   Con imágenes: {$adsWithImages->count()}");
            
            if ($adsWithImages->count() > 0) {
                $this->info("\n🖼️ Primeras imágenes encontradas:");
                foreach ($adsWithImages->take(3) as $ad) {
                    $this->line("   ✅ {$ad->page_name}: {$ad->ad_image_url}");
                }
            } else {
                $this->warn("⚠️ No se encontraron imágenes en los anuncios");
            }
            
        } catch (\Exception $e) {
            $this->error("❌ Error: " . $e->getMessage());
        }
        
        $this->info("\n✅ Prueba completada.");
    }
}
