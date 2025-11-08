<?php

namespace App\Console\Commands;

use App\Models\FacebookAd;
use App\Services\ApifyService;
use Illuminate\Console\Command;

class ReprocessAdImages extends Command
{
    protected $signature = 'ads:reprocess-images {search_id?}';
    protected $description = 'Reprocess ad images from Apify data';

    public function handle()
    {
        $searchId = $this->argument('search_id');
        
        $query = FacebookAd::whereNull('ad_image_url');
        
        if ($searchId) {
            $query->where('ad_search_id', $searchId);
        }
        
        $ads = $query->get();
        
        $this->info("Reprocesando imágenes en {$ads->count()} anuncios...");
        
        $apifyService = new ApifyService();
        $updated = 0;
        
        foreach ($ads as $ad) {
            // Simular estructura de Apify para extraer imagen
            $apifyItem = [
                'snapshot' => [
                    'images' => [
                        [
                            'resized_image_url' => $ad->ad_image_url,
                            'original_image_url' => $ad->ad_image_url
                        ]
                    ]
                ]
            ];
            
            // Intentar extraer imagen usando el método mejorado
            $imageUrl = $this->extractImageUrl($apifyItem);
            
            if ($imageUrl && $imageUrl !== $ad->ad_image_url) {
                $ad->ad_image_url = $imageUrl;
                $ad->save();
                $updated++;
                $this->line("✅ {$ad->page_name}: {$imageUrl}");
            } else {
                $this->line("❌ {$ad->page_name}: Sin imagen");
            }
        }
        
        $this->info("✅ Proceso completado. {$updated} imágenes actualizadas.");
    }
    
    /**
     * Extraer URL de imagen (mismo método que ApifyService)
     */
    private function extractImageUrl(array $apifyItem): ?string
    {
        // Buscar en snapshot.images (estructura de Apify)
        if (isset($apifyItem['snapshot']['images']) && is_array($apifyItem['snapshot']['images'])) {
            $firstImage = $apifyItem['snapshot']['images'][0] ?? null;
            if (is_array($firstImage)) {
                // Priorizar resized_image_url (mejor calidad/rendimiento)
                return $firstImage['resized_image_url'] ?? 
                       $firstImage['original_image_url'] ?? 
                       $firstImage['url'] ?? 
                       $firstImage['src'] ?? 
                       null;
            }
        }

        return null;
    }
}
