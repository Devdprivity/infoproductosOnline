<?php

namespace App\Console\Commands;

use App\Models\FacebookAd;
use Illuminate\Console\Command;

class CheckAdImages extends Command
{
    protected $signature = 'ads:check-images {search_id?}';
    protected $description = 'Check ad images from Apify data';

    public function handle()
    {
        $searchId = $this->argument('search_id');
        
        $query = FacebookAd::whereNotNull('ad_image_url');
        
        if ($searchId) {
            $query->where('ad_search_id', $searchId);
        }
        
        $ads = $query->take(10)->get();
        
        $this->info("Verificando imágenes en {$ads->count()} anuncios...");
        
        foreach ($ads as $ad) {
            $this->line("\n🖼️ {$ad->page_name}:");
            $this->line("   Imagen: " . ($ad->ad_image_url ?: 'N/A'));
            $this->line("   Video: " . ($ad->ad_video_url ?: 'N/A'));
            $this->line("   Ad ID: " . ($ad->ad_id ?: 'N/A'));
            
            // Verificar si la URL de imagen es válida
            if ($ad->ad_image_url) {
                $isValid = filter_var($ad->ad_image_url, FILTER_VALIDATE_URL);
                $this->line("   URL válida: " . ($isValid ? '✅ SÍ' : '❌ NO'));
            }
        }
        
        $this->info("\n✅ Verificación completada.");
    }
}
