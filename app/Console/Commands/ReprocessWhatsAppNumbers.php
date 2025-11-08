<?php

namespace App\Console\Commands;

use App\Models\FacebookAd;
use Illuminate\Console\Command;

class ReprocessWhatsAppNumbers extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'whatsapp:reprocess {search_id?}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Reprocess WhatsApp numbers for existing ads';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $searchId = $this->argument('search_id');
        
        $query = FacebookAd::where('has_whatsapp', true)->whereNull('whatsapp_number');
        
        if ($searchId) {
            $query->where('ad_search_id', $searchId);
        }
        
        $ads = $query->get();
        
        $this->info("Reprocesando {$ads->count()} anuncios con WhatsApp...");
        
        $updated = 0;
        
        foreach ($ads as $ad) {
            $whatsappNumber = $this->extractWhatsApp($ad->ad_text);
            
            if ($whatsappNumber) {
                $ad->whatsapp_number = $whatsappNumber;
                $ad->save();
                $updated++;
                $this->line("✅ {$ad->page_name}: {$whatsappNumber}");
            }
        }
        
        $this->info("✅ Proceso completado. {$updated} números actualizados.");
    }
    
    /**
     * Extract WhatsApp number from text
     */
    private function extractWhatsApp(string $text): ?string
    {
        // Buscar números con formato internacional (+56912345678)
        if (preg_match('/\+\d{1,3}[\s-]?\d{3,4}[\s-]?\d{3,4}[\s-]?\d{0,4}/', $text, $matches)) {
            return trim(str_replace([' ', '-'], '', $matches[0]));
        }

        // Buscar números en enlaces wa.me
        if (preg_match('/wa\.me\/(\+?\d+)/', $text, $matches)) {
            return $matches[1];
        }

        // Buscar números venezolanos (0412-5212269, 0414 4008404)
        if (preg_match('/0\d{3}[\s-]?\d{7}/', $text, $matches)) {
            $number = str_replace([' ', '-'], '', $matches[0]);
            return '+58' . $number; // Convertir a formato internacional
        }

        // Buscar números locales (912345678, 987654321)
        if (preg_match('/\b\d{9,12}\b/', $text, $matches)) {
            return $matches[0];
        }

        // Si solo menciona WhatsApp sin número específico, devolver "WhatsApp"
        if (preg_match('/whatsapp/i', $text)) {
            return 'WhatsApp';
        }

        return null;
    }
}
