<?php

namespace App\Console\Commands;

use App\Models\FacebookAd;
use Illuminate\Console\Command;

class UpdateAdIds extends Command
{
    protected $signature = 'ads:update-ids {search_id?}';
    protected $description = 'Update ad_id from library_id for existing ads';

    public function handle()
    {
        $searchId = $this->argument('search_id');
        
        $query = FacebookAd::whereNull('ad_id')->whereNotNull('library_id');
        
        if ($searchId) {
            $query->where('ad_search_id', $searchId);
        }
        
        $ads = $query->get();
        
        $this->info("Actualizando {$ads->count()} anuncios...");
        
        $updated = 0;
        
        foreach ($ads as $ad) {
            if ($ad->library_id) {
                $ad->ad_id = $ad->library_id;
                $ad->save();
                $updated++;
                $this->line("✅ {$ad->page_name}: {$ad->ad_id}");
            }
        }
        
        $this->info("✅ Proceso completado. {$updated} anuncios actualizados.");
    }
}
