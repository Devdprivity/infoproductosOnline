<?php

namespace App\Console\Commands;

use App\Models\FacebookAd;
use Illuminate\Console\Command;

class TestApifyWhatsAppDetection extends Command
{
    protected $signature = 'whatsapp:test-apify {search_id?}';
    protected $description = 'Test WhatsApp detection using Apify fields';

    public function handle()
    {
        $searchId = $this->argument('search_id');
        
        $query = FacebookAd::where('has_whatsapp', true);
        
        if ($searchId) {
            $query->where('ad_search_id', $searchId);
        }
        
        $ads = $query->take(10)->get();
        
        $this->info("Probando detección de WhatsApp en {$ads->count()} anuncios...");
        
        foreach ($ads as $ad) {
            $this->line("\n📱 {$ad->page_name}:");
            $this->line("   WhatsApp: " . ($ad->has_whatsapp ? 'SÍ' : 'NO'));
            $this->line("   Número: " . ($ad->whatsapp_number ?: 'N/A'));
            $this->line("   Ad ID: " . ($ad->ad_id ?: 'N/A'));
            $this->line("   Page ID: " . ($ad->page_id ?: 'N/A'));
            $this->line("   Library ID: " . ($ad->library_id ?: 'N/A'));
            
            // Mostrar parte del texto del anuncio
            $textPreview = substr($ad->ad_text, 0, 100) . '...';
            $this->line("   Texto: {$textPreview}");
        }
        
        $this->info("\n✅ Prueba completada.");
    }
}
