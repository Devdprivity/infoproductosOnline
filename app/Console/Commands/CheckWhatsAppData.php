<?php

namespace App\Console\Commands;

use App\Models\AdSearch;
use Illuminate\Console\Command;

class CheckWhatsAppData extends Command
{
    protected $signature = 'whatsapp:check {search_id}';
    protected $description = 'Check WhatsApp data for a search';

    public function handle()
    {
        $searchId = $this->argument('search_id');
        
        $search = AdSearch::with('facebookAds')->find($searchId);
        
        if (!$search) {
            $this->error("Search {$searchId} not found");
            return;
        }
        
        $adsWithWhatsApp = $search->facebookAds->where('has_whatsapp', true);
        $adsWithNumbers = $adsWithWhatsApp->whereNotNull('whatsapp_number');
        
        $this->info("Search #{$searchId}:");
        $this->info("Total ads: {$search->facebookAds->count()}");
        $this->info("Ads with WhatsApp: {$adsWithWhatsApp->count()}");
        $this->info("Ads with WhatsApp numbers: {$adsWithNumbers->count()}");
        
        $this->info("\nAds with WhatsApp numbers:");
        foreach ($adsWithNumbers->take(10) as $ad) {
            $this->line("✅ {$ad->page_name}: {$ad->whatsapp_number}");
        }
    }
}
