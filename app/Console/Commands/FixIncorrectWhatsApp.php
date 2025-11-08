<?php

namespace App\Console\Commands;

use App\Models\FacebookAd;
use Illuminate\Console\Command;

class FixIncorrectWhatsApp extends Command
{
    protected $signature = 'whatsapp:fix-incorrect {search_id?}';
    protected $description = 'Fix incorrectly marked WhatsApp ads';

    public function handle()
    {
        $searchId = $this->argument('search_id');
        
        $query = FacebookAd::where('has_whatsapp', true);
        
        if ($searchId) {
            $query->where('ad_search_id', $searchId);
        }
        
        $ads = $query->get();
        
        $this->info("Revisando {$ads->count()} anuncios marcados como WhatsApp...");
        
        $fixed = 0;
        
        foreach ($ads as $ad) {
            $hasRealWhatsApp = $this->checkForWhatsApp($ad->ad_text) || 
                              $this->checkForWhatsApp($ad->page_name);
            
            if (!$hasRealWhatsApp) {
                $ad->has_whatsapp = false;
                $ad->whatsapp_number = null;
                $ad->save();
                $fixed++;
                $this->line("❌ Corregido: {$ad->page_name} (no tiene WhatsApp real)");
            } else {
                $this->line("✅ Correcto: {$ad->page_name} (tiene WhatsApp real)");
            }
        }
        
        $this->info("✅ Proceso completado. {$fixed} anuncios corregidos.");
    }
    
    /**
     * Verificar si contiene WhatsApp (método refinado)
     */
    private function checkForWhatsApp(string $text): bool
    {
        if (empty($text)) {
            return false;
        }

        $lowerText = strtolower($text);

        // Patrones específicos de WhatsApp (más restrictivos)
        $patterns = [
            'whatsapp', 'wa.me', 'api.whatsapp.com', 'chat.whatsapp.com',
            'whatssap', 'whassap', 'whats app', 'wsp', 'wsapp',
            'grupo de whatsapp', 'grupo whatsapp', 'whatsapp group',
            'contacto whatsapp', 'whatsapp contacto',
        ];

        foreach ($patterns as $pattern) {
            if (str_contains($lowerText, $pattern)) {
                return true;
            }
        }

        return false;
    }
}
