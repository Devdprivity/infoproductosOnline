<?php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

$instances = App\Models\WhatsAppInstance::all();

echo "Total instancias: " . $instances->count() . "\n\n";

foreach ($instances as $instance) {
    echo "ID: {$instance->id}\n";
    echo "User ID: {$instance->user_id}\n";
    echo "Session Name: {$instance->session_name}\n";
    echo "Status: {$instance->status}\n";
    echo "Created: {$instance->created_at}\n";
    echo "Updated: {$instance->updated_at}\n";
    echo "QR Code: " . ($instance->qr_code ? 'Sí (oculto)' : 'No') . "\n";
    echo "---\n";
}
