<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ApifyService
{
    private const MAX_WAIT_TIME = 30; // Reducido para evitar timeout de 60s en Laravel Cloud
    private const CHECK_INTERVAL = 2; // 2 segundos para ser más rápido

    private const COUNTRY_NAMES = [
        'CL' => 'Chile',
        'PE' => 'Perú',
        'MX' => 'México',
        'AR' => 'Argentina',
        'CO' => 'Colombia',
        'EC' => 'Ecuador',
        'BO' => 'Bolivia',
        'VE' => 'Venezuela',
    ];

    private ?string $apiToken = null;
    private ?string $actorId = null;

    /**
     * Configurar credenciales de Apify
     */
    public function setCredentials(?string $apiToken, ?string $actorId): self
    {
        $this->apiToken = $apiToken;
        $this->actorId = $actorId;
        return $this;
    }

    /**
     * Obtener token API (del usuario o del config)
     */
    private function getApiToken(): string
    {
        // Primero intentar obtener del usuario autenticado
        $user = auth()->user();
        if ($user && $user->apify_api_token) {
            Log::info('🔍 Usando API Token del usuario autenticado');
            return $user->apify_api_token;
        }
        
        // Si no, usar el configurado en el sistema
        $token = $this->apiToken ?? config('services.apify.token');
        
        Log::info('🔍 Debug API Token:', [
            'user_token' => $user ? ($user->apify_api_token ? '***configurado***' : 'null') : 'no_auth',
            'user_actor_id' => $user ? ($user->apify_actor_id ? '***configurado***' : 'null') : 'no_auth',
            'config_token' => config('services.apify.token') ? '***configurado***' : 'null',
            'env_token' => env('APIFY_API_TOKEN') ? '***configurado***' : 'null'
        ]);
        
        if (!$token) {
            Log::error('❌ API Token de Apify no configurado');
            throw new \Exception('API Token de Apify no está configurado. Configúralo en tu perfil de usuario o en el archivo .env');
        }
        
        return $token;
    }

    /**
     * Obtener Actor ID (del usuario o del config)
     */
    private function getActorId(): string
    {
        // Primero intentar obtener del usuario autenticado
        $user = auth()->user();
        if ($user && $user->apify_actor_id) {
            Log::info('🔍 Usando Actor ID del usuario autenticado');
            return $user->apify_actor_id;
        }
        
        // Si no, usar el configurado en el sistema
        $actorId = $this->actorId ?? config('services.apify.actor_id');
        
        Log::info('🔍 Debug Actor ID:', [
            'user_actor_id' => $user ? ($user->apify_actor_id ? '***configurado***' : 'null') : 'no_auth',
            'config_actor_id' => config('services.apify.actor_id') ? '***configurado***' : 'null',
            'final_actor_id' => $actorId ? '***configurado***' : 'null',
            'env_actor_id' => env('APIFY_ACTOR_ID') ? '***configurado***' : 'null'
        ]);
        
        if (!$actorId) {
            Log::error('❌ Actor ID de Apify no configurado');
            throw new \Exception('Actor ID de Apify no está configurado. Configúralo en tu perfil de usuario o en el archivo .env');
        }
        
        return $actorId;
    }

    /**
     * Obtener primeros resultados rápidamente (máximo 60 segundos)
     */
    public function getFirstResults(array $params): array
    {
        Log::info('⚡ Iniciando búsqueda RÁPIDA de primeros resultados');

        $allResults = [];

        // Usar solo selectedKeywords (palabras definidas)
        $keywordsToSearch = $params['selectedKeywords'];

        // Solo 1 keyword para ser súper rápido
        $limitedKeywords = array_slice($keywordsToSearch, 0, 1);

        // Solo 1 país para ser súper rápido
        $limitedCountries = array_slice($params['countries'], 0, 1);

        Log::info('⚡ [RÁPIDO] Buscando en país: ' . implode(', ', $limitedCountries));
        Log::info('⚡ [RÁPIDO] Keyword: ' . implode(', ', $limitedKeywords));

        foreach ($limitedCountries as $country) {
            foreach ($limitedKeywords as $keyword) {
                Log::info("⚡ [RÁPIDO] Ejecutando scraping para '{$keyword}' en {$country}");

                try {
                    $apifyResults = $this->runApifyActorQuick($keyword, $country, $params);

                    // Formatear resultados
                    $formattedResults = array_map(
                        fn($item) => $this->formatApifyData($item, $keyword, $country, $params),
                        $apifyResults
                    );

                    // FILTRO POST-BÚSQUEDA: Validar que los resultados sean relevantes
                    $filteredResults = $this->filterRelevantResults(
                        $formattedResults,
                        $keyword,
                        $country
                    );

                    Log::info(sprintf(
                        '⚡ [RÁPIDO] De %d anuncios de Apify, %d son relevantes para "%s" en %s',
                        count($formattedResults),
                        count($filteredResults),
                        $keyword,
                        $country
                    ));

                    $allResults = array_merge($allResults, $filteredResults);

                    // Límite aumentado para búsqueda rápida (20 resultados)
                    if (count($allResults) >= 20) {
                        Log::info('⚡ [RÁPIDO] Límite de resultados alcanzado');
                        break 2;
                    }

                } catch (\Exception $e) {
                    Log::error("❌ [RÁPIDO] Error con keyword '{$keyword}': {$e->getMessage()}");
                    continue;
                }
            }
        }

        Log::info(sprintf('⚡ [RÁPIDO] Búsqueda rápida completada: %d anuncios extraídos', count($allResults)));
        
        // Ordenar por fecha de circulación (más reciente primero)
        usort($allResults, function($a, $b) {
            $dateA = $a['ad_delivery_start_time'] ?? $a['ad_creation_time'] ?? $a['start_date'] ?? $a['created_at'] ?? $a['first_seen'] ?? 0;
            $dateB = $b['ad_delivery_start_time'] ?? $b['ad_creation_time'] ?? $b['start_date'] ?? $b['created_at'] ?? $b['first_seen'] ?? 0;
            
            // Convertir a timestamps si es necesario
            if (is_string($dateA)) {
                $dateA = strtotime($dateA) ?: 0;
            }
            if (is_string($dateB)) {
                $dateB = strtotime($dateB) ?: 0;
            }
            
            return $dateB <=> $dateA; // Descendente (más reciente primero)
        });
        
        Log::info('📅 [RÁPIDO] Anuncios ordenados por fecha de circulación (más reciente primero)');
        
        return $allResults;
    }

    /**
     * Construir URL de búsqueda de Facebook Ads con filtros
     */
    private function buildSearchUrl(string $keyword, string $country, array $params): string
    {
        // URL SIMPLE: Solo active_status=all, país y palabra clave
        // Los filtros de fecha y plataforma se aplicarán en el frontend
        $baseUrl = 'https://www.facebook.com/ads/library/?active_status=all&ad_type=all&country=%s&q=%s&search_type=keyword_unordered&media_type=all';
        
        return sprintf($baseUrl, $country, urlencode($keyword));
    }

    /**
     * Ejecutar Actor de Apify de forma rápida (máximo 60 segundos)
     */
    private function runApifyActorQuick(string $keyword, string $country, array $params): array
    {
        $searchUrl = $this->buildSearchUrl($keyword, $country, $params);

        $period = $this->calculatePeriod($params);
        Log::debug("📅 [RÁPIDO] Período calculado: '{$period}'");

        $input = [
            'urls' => [['url' => $searchUrl]],
            'count' => 100, // Más resultados para búsqueda rápida
            'period' => $period,
            'activeStatus' => 'all',
            'scrapePageAds.countryCode' => $country,
        ];

        Log::info('⚡ [RÁPIDO] Llamando a Apify Actor: ' . $this->getActorId());

        $response = Http::timeout(30)
        ->withHeaders([
            'Authorization' => 'Bearer ' . $this->getApiToken(),
        ])
        ->withOptions(['verify' => false])
        ->post("https://api.apify.com/v2/acts/" . $this->getActorId() . "/runs", $input);

        if (!$response->successful()) {
            Log::error("❌ [RÁPIDO] Error al iniciar Apify Actor: {$response->status()}");
            throw new \Exception("Apify API error: {$response->status()}");
        }

        $runData = $response->json();

        if (!isset($runData['data']['id'])) {
            Log::error("❌ [RÁPIDO] No se encontró ID en la respuesta de Apify");
            throw new \Exception("No se pudo iniciar el Actor de Apify");
        }

        $runId = $runData['data']['id'];
        Log::info("⚡ [RÁPIDO] Esperando resultados de Apify (Run ID: {$runId})");

        return $this->waitForApifyResultsQuick($runId);
    }

    /**
     * Esperar resultados de Apify de forma rápida (máximo 30 segundos)
     */
    private function waitForApifyResultsQuick(string $runId): array
    {
        $startTime = time();
        $maxWaitTime = 25; // 25 segundos para búsqueda rápida
        $checkInterval = 3; // 3 segundos entre checks

        while ((time() - $startTime) < $maxWaitTime) {
            $statusResponse = Http::withHeaders([
                'Authorization' => 'Bearer ' . $this->getApiToken(),
            ])
            ->withOptions(['verify' => false])
            ->get("https://api.apify.com/v2/actor-runs/{$runId}");

            if (!$statusResponse->successful()) {
                Log::error("❌ [RÁPIDO] Error al obtener estado de Apify: {$statusResponse->status()}");
                throw new \Exception("Error al consultar estado de Apify: {$statusResponse->status()}");
            }

            $statusData = $statusResponse->json();

            if (!isset($statusData['data']) || !isset($statusData['data']['status'])) {
                Log::error("❌ [RÁPIDO] Respuesta de Apify inválida");
                throw new \Exception('Respuesta de Apify no tiene la estructura esperada');
            }

            $status = $statusData['data']['status'];

            Log::info("⚡ [RÁPIDO] Estado de Apify: {$status}");

            if ($status === 'SUCCEEDED') {
                if (!isset($statusData['data']['defaultDatasetId'])) {
                    Log::error("❌ [RÁPIDO] No se encontró defaultDatasetId");
                    throw new \Exception('No se encontró defaultDatasetId en la respuesta de Apify');
                }

                $datasetId = $statusData['data']['defaultDatasetId'];
                Log::info("⚡ [RÁPIDO] Dataset ID: {$datasetId}");

                $resultsResponse = Http::withHeaders([
                    'Authorization' => 'Bearer ' . $this->getApiToken(),
                ])
                ->withOptions(['verify' => false])
                ->get("https://api.apify.com/v2/datasets/{$datasetId}/items");

                if (!$resultsResponse->successful()) {
                    Log::error("❌ [RÁPIDO] Error al obtener resultados del dataset: {$resultsResponse->status()}");
                    throw new \Exception("Error al obtener resultados del dataset");
                }

                $results = $resultsResponse->json();

                if (!is_array($results)) {
                    Log::error("❌ [RÁPIDO] Los resultados no son un array");
                    $results = [];
                }

                Log::info(sprintf('⚡ [RÁPIDO] Apify completado: %d resultados obtenidos', count($results)));
                return $results;

            } elseif ($status === 'FAILED') {
                $errorMessage = $statusData['data']['error'] ?? 'Error desconocido';
                Log::error("❌ [RÁPIDO] Apify Actor falló: {$errorMessage}");
                throw new \Exception("Apify Actor falló: {$errorMessage}");
            }

            sleep($checkInterval);
        }

        Log::warning("⚠️ [RÁPIDO] Timeout esperando resultados de Apify (25 segundos)");
        return []; // Devolver array vacío en lugar de lanzar excepción
    }

    /**
     * Obtener datos de anuncios usando Apify
     */
    public function getAdsData(array $params): array
    {
        Log::info('🔥 Iniciando scraping con Apify Facebook Ad Library Scraper');

        $allResults = [];

        // Usar solo selectedKeywords (palabras definidas)
        $keywordsToSearch = $params['selectedKeywords'];

        $limitedKeywords = array_slice($keywordsToSearch, 0, 3);

        // Buscar en TODOS los países seleccionados (máximo 3 para no saturar)
        $limitedCountries = array_slice($params['countries'], 0, 3);

        Log::info('🎯 Buscando en países: ' . implode(', ', $limitedCountries));
        Log::info('🔑 Keywords exactas: ' . implode(', ', $limitedKeywords));

        foreach ($limitedCountries as $country) {
            foreach ($limitedKeywords as $keyword) {
                Log::info("🔍 Ejecutando scraping para '{$keyword}' en {$country}");

                try {
                    $apifyResults = $this->runApifyActor($keyword, $country, $params);

                    // Formatear resultados
                    $formattedResults = array_map(
                        fn($item) => $this->formatApifyData($item, $keyword, $country, $params),
                        $apifyResults
                    );

                    // FILTRO POST-BÚSQUEDA: Validar que los resultados sean relevantes
                    $filteredResults = $this->filterRelevantResults(
                        $formattedResults,
                        $keyword,
                        $country
                    );

                    Log::info(sprintf(
                        '📊 De %d anuncios de Apify, %d son relevantes para "%s" en %s',
                        count($formattedResults),
                        count($filteredResults),
                        $keyword,
                        $country
                    ));

                    // Contar cuántos tienen WhatsApp (para estadísticas)
                    $whatsappCount = count(array_filter(
                        $filteredResults,
                        fn($ad) => $ad['has_whatsapp'] ?? false
                    ));

                    Log::info(sprintf(
                        '💬 De los %d relevantes, %d contienen WhatsApp',
                        count($filteredResults),
                        $whatsappCount
                    ));

                    // Contar ganadores y potenciales
                    $winnersCount = count(array_filter(
                        $filteredResults,
                        fn($ad) => $ad['is_winner'] ?? false
                    ));

                    $potentialsCount = count(array_filter(
                        $filteredResults,
                        fn($ad) => $ad['is_potential'] ?? false
                    ));

                    Log::info(sprintf(
                        '🏆 Clasificación: %d GANADORES, %d POTENCIALES, %d normales',
                        $winnersCount,
                        $potentialsCount,
                        count($filteredResults) - $winnersCount - $potentialsCount
                    ));

                    $allResults = array_merge($allResults, $filteredResults);

                    if (count($allResults) >= 200) {
                        Log::info('🛑 Límite de resultados alcanzado');
                        break 2;
                    }

                    sleep(1);
                } catch (\Exception $e) {
                    Log::error("❌ Error con keyword '{$keyword}': {$e->getMessage()}");
                    continue;
                }
            }
        }

        Log::info(sprintf('✅ Apify completado: %d anuncios REALES y RELEVANTES extraídos', count($allResults)));
        
        // Ordenar por fecha de circulación (más reciente primero)
        usort($allResults, function($a, $b) {
            $dateA = $a['ad_delivery_start_time'] ?? $a['ad_creation_time'] ?? $a['start_date'] ?? $a['created_at'] ?? $a['first_seen'] ?? 0;
            $dateB = $b['ad_delivery_start_time'] ?? $b['ad_creation_time'] ?? $b['start_date'] ?? $b['created_at'] ?? $b['first_seen'] ?? 0;
            
            // Convertir a timestamps si es necesario
            if (is_string($dateA)) {
                $dateA = strtotime($dateA) ?: 0;
            }
            if (is_string($dateB)) {
                $dateB = strtotime($dateB) ?: 0;
            }
            
            return $dateB <=> $dateA; // Descendente (más reciente primero)
        });
        
        Log::info('📅 Anuncios ordenados por fecha de circulación (más reciente primero)');
        
        return $allResults;
    }

    /**
     * Filtrar resultados relevantes (post-búsqueda)
     * Valida que el anuncio realmente sea relevante a la keyword y país buscado
     */
    private function filterRelevantResults(array $results, string $keyword, string $country): array
    {
        return array_filter($results, function($ad) use ($keyword, $country) {
            // 1. VALIDACIÓN ESTRICTA DEL PAÍS
            $adCountry = $ad['country_code'] ?? '';

            // Log para debug: ver qué país viene en los datos
            if ($adCountry !== $country) {
                Log::debug("❌ Anuncio '{$ad['page_name']}' RECHAZADO: país incorrecto (tiene '{$adCountry}', esperado '{$country}')");
                return false;
            }

            // 1.5 VALIDACIÓN DE WHATSAPP: Si tiene WhatsApp, verificar que el código de país coincida
            $whatsappNumber = $ad['whatsapp_number'] ?? '';
            if (!empty($whatsappNumber) && $this->isInternationalPhoneNumber($whatsappNumber)) {
                $phoneCountry = $this->getCountryFromPhone($whatsappNumber);

                // Si detectamos que el número es de otro país, rechazar
                if ($phoneCountry && $phoneCountry !== $country) {
                    Log::debug("❌ Anuncio '{$ad['page_name']}' RECHAZADO: WhatsApp de otro país (número de '{$phoneCountry}', esperado '{$country}')");
                    return false;
                }
            }

            // 2. Validar que contenga la keyword en el texto del anuncio o nombre de página
            $searchText = $this->removeAccents(strtolower($ad['ad_text'] . ' ' . $ad['page_name']));

            // Tokenizar keyword en palabras individuales
            // "Curso de programacion" → ["curso", "programacion"]
            $keywordWords = $this->tokenizeKeyword($keyword);

            // VALIDACIÓN: Si la keyword no genera palabras significativas, rechazar
            if (empty($keywordWords)) {
                Log::debug("⚠️ Keyword '{$keyword}' no generó palabras significativas para buscar");
                return false;
            }

            // Buscar cada palabra en el texto (con variaciones)
            $matchedWords = [];
            foreach ($keywordWords as $word) {
                $variations = $this->getWordVariations($word);

                foreach ($variations as $variation) {
                    if (str_contains($searchText, $variation)) {
                        $matchedWords[] = $word;
                        break; // Ya encontramos una variación de esta palabra
                    }
                }
            }

            // Se requiere que al menos UNA palabra clave aparezca
            if (empty($matchedWords)) {
                Log::debug("❌ Anuncio '{$ad['page_name']}' RECHAZADO: no contiene ninguna palabra de '{$keyword}' (buscó: " . implode(', ', $keywordWords) . ")");
                return false;
            }

            Log::debug("✅ Anuncio '{$ad['page_name']}' ACEPTADO: país={$adCountry}, palabras=" . implode(', ', $matchedWords));

            // 3. Si pasa todas las validaciones, es relevante
            return true;
        });
    }

    /**
     * Tokenizar keyword en palabras significativas
     * "Curso de programacion" → ["curso", "programacion"]
     * "html, go, java" → ["html", "java"] (go es muy corta)
     */
    private function tokenizeKeyword(string $keyword): array
    {
        // Palabras a ignorar (artículos, preposiciones, etc.)
        $stopWords = ['de', 'del', 'la', 'el', 'los', 'las', 'un', 'una', 'en', 'y', 'o', 'a', 'para'];

        // Limpiar puntuación y separar por espacios o comas
        $cleaned = preg_replace('/[,;:|]+/', ' ', $keyword); // Reemplazar puntuación por espacios
        $words = preg_split('/\s+/', strtolower(trim($cleaned)));

        // Filtrar palabras vacías y stop words
        $significantWords = array_filter($words, function($word) use ($stopWords) {
            $word = trim($this->removeAccents($word));
            // Permitir palabras de 2+ caracteres para incluir "go", "js", etc.
            return strlen($word) >= 2 && !in_array($word, $stopWords);
        });

        return array_values($significantWords);
    }

    /**
     * Generar variaciones de UNA palabra individual
     * "curso" → ["curso", "cursos"]
     * "programacion" → ["programacion", "programaciones"]
     */
    private function getWordVariations(string $word): array
    {
        $word = $this->removeAccents(strtolower($word));
        $variations = [$word];

        // Agregar plural simple (añadir 's' o 'es')
        if (!str_ends_with($word, 's')) {
            $variations[] = $word . 's';

            // Palabras terminadas en consonante pueden llevar 'es'
            if (!in_array(substr($word, -1), ['a', 'e', 'i', 'o', 'u'])) {
                $variations[] = $word . 'es';
            }
        }

        // Agregar singular (quitar 's' o 'es' final)
        if (str_ends_with($word, 'es') && strlen($word) > 4) {
            $variations[] = substr($word, 0, -2);
        } elseif (str_ends_with($word, 's') && strlen($word) > 3) {
            $variations[] = substr($word, 0, -1);
        }

        return array_unique($variations);
    }

    /**
     * Detectar si un número tiene formato internacional (+XX)
     */
    private function isInternationalPhoneNumber(string $phone): bool
    {
        return str_starts_with($phone, '+');
    }

    /**
     * Obtener código de país desde número de WhatsApp
     * Mapea los prefijos telefónicos internacionales a códigos de país ISO
     */
    private function getCountryFromPhone(string $phone): ?string
    {
        // Limpiar el número
        $phone = trim(str_replace([' ', '-', '(', ')'], '', $phone));

        // Mapa de códigos telefónicos a códigos ISO de país
        $phoneToCountry = [
            '+56' => 'CL',   // Chile
            '+51' => 'PE',   // Perú
            '+52' => 'MX',   // México
            '+54' => 'AR',   // Argentina
            '+57' => 'CO',   // Colombia
            '+593' => 'EC',  // Ecuador
            '+591' => 'BO',  // Bolivia
            '+34' => 'ES',   // España
            '+1' => 'US',    // USA/Canadá
            '+58' => 'VE',   // Venezuela
        ];

        // Buscar el prefijo más largo que coincida
        foreach ($phoneToCountry as $prefix => $countryCode) {
            if (str_starts_with($phone, $prefix)) {
                return $countryCode;
            }
        }

        return null;
    }

    /**
     * Remover acentos de un texto
     */
    private function removeAccents(string $text): string
    {
        $search = ['á', 'é', 'í', 'ó', 'ú', 'ñ', 'Á', 'É', 'Í', 'Ó', 'Ú', 'Ñ'];
        $replace = ['a', 'e', 'i', 'o', 'u', 'n', 'A', 'E', 'I', 'O', 'U', 'N'];
        return str_replace($search, $replace, $text);
    }

    /**
     * Ejecutar el Actor de Apify (versión optimizada)
     */
    private function runApifyActorOptimized(string $keyword, string $country, array $params): array
    {
        $searchUrl = $this->buildSearchUrl($keyword, $country, $params);

        $input = [
            'urls' => [['url' => $searchUrl]],
            'count' => min($params['count'] ?? 100, 100), // Máximo 100 para Jobs
            'period' => $this->calculatePeriod($params),
            'activeStatus' => 'all',
            'scrapePageAds.countryCode' => $country,
        ];

        Log::info('📡 [OPTIMIZADO] Llamando a Apify Actor: ' . $this->getActorId());
        Log::info('🔗 [OPTIMIZADO] URL de búsqueda: ' . $searchUrl);

        $response = Http::timeout(30)
        ->withHeaders([
            'Authorization' => 'Bearer ' . $this->getApiToken(),
        ])
        ->withOptions(['verify' => false])
        ->post("https://api.apify.com/v2/acts/" . $this->getActorId() . "/runs", $input);

        if (!$response->successful()) {
            Log::error("❌ [OPTIMIZADO] Error al iniciar Apify Actor: {$response->status()}");
            throw new \Exception("Apify API error: {$response->status()}");
        }

        $runData = $response->json();

        if (!isset($runData['data']['id'])) {
            Log::error("❌ [OPTIMIZADO] No se encontró ID en la respuesta de Apify");
            throw new \Exception("No se pudo iniciar el Actor de Apify");
        }

        $runId = $runData['data']['id'];
        Log::info("⏳ [OPTIMIZADO] Esperando resultados de Apify (Run ID: {$runId})");

        return $this->waitForApifyResults($runId);
    }

    /**
     * Ejecutar el Actor de Apify (versión original)
     */
    private function runApifyActor(string $keyword, string $country, array $params): array
    {
        $searchUrl = $this->buildSearchUrl($keyword, $country, $params);

        $period = $this->calculatePeriod($params);
        Log::debug("📅 Período calculado: '{$period}'");

        $input = [
            'urls' => [['url' => $searchUrl]],
            'count' => $params['count'] ?? 500, // Usar parámetro del usuario, default 500 para traer más resultados
            'period' => $period,
            'activeStatus' => 'all',
            'scrapePageAds.countryCode' => $country, // IMPORTANTE: Usar país específico, no 'ALL'
        ];

        Log::info('📡 Llamando a Apify Actor: ' . $this->getActorId());
        Log::info('🔗 URL de búsqueda: ' . $searchUrl);
        Log::info('📝 Input para Apify: ' . json_encode($input, JSON_PRETTY_PRINT));

        $response = Http::timeout(30)
        ->withHeaders([
            'Authorization' => 'Bearer ' . $this->getApiToken(),
        ])
        ->withOptions(['verify' => false]) // Solo para desarrollo
        ->post("https://api.apify.com/v2/acts/" . $this->getActorId() . "/runs", $input);

        if (!$response->successful()) {
            Log::error("❌ Error al iniciar Apify Actor: {$response->status()}");
            Log::error("Respuesta: {$response->body()}");
            throw new \Exception("Apify API error: {$response->status()} - {$response->body()}");
        }

        $runData = $response->json();

        if (!isset($runData['data']['id'])) {
            Log::error("❌ No se encontró ID en la respuesta de Apify:");
            Log::error(json_encode($runData, JSON_PRETTY_PRINT));
            throw new \Exception("No se pudo iniciar el Actor de Apify");
        }

        $runId = $runData['data']['id'];

        Log::info("⏳ Esperando resultados de Apify (Run ID: {$runId})");

        return $this->waitForApifyResults($runId);
    }

    /**
     * Esperar resultados de Apify (versión optimizada)
     */
    private function waitForApifyResultsOptimized(string $runId): array
    {
        $startTime = time();
        $maxWaitTime = 25; // 25 segundos para búsqueda optimizada (margen de 35s)

        while ((time() - $startTime) < $maxWaitTime) {
            $statusResponse = Http::withHeaders([
                'Authorization' => 'Bearer ' . $this->getApiToken(),
            ])
            ->withOptions(['verify' => false])
            ->get("https://api.apify.com/v2/actor-runs/{$runId}");

            if (!$statusResponse->successful()) {
                Log::error("❌ [OPTIMIZADO] Error al obtener estado de Apify: {$statusResponse->status()}");
                throw new \Exception("Error al consultar estado de Apify: {$statusResponse->status()}");
            }

            $statusData = $statusResponse->json();

            if (!isset($statusData['data']) || !isset($statusData['data']['status'])) {
                Log::error("❌ [OPTIMIZADO] Respuesta de Apify inválida");
                throw new \Exception('Respuesta de Apify no tiene la estructura esperada');
            }

            $status = $statusData['data']['status'];

            Log::info("📊 [OPTIMIZADO] Estado de Apify: {$status}");

            if ($status === 'SUCCEEDED') {
                if (!isset($statusData['data']['defaultDatasetId'])) {
                    Log::error("❌ [OPTIMIZADO] No se encontró defaultDatasetId");
                    throw new \Exception('No se encontró defaultDatasetId en la respuesta de Apify');
                }

                $datasetId = $statusData['data']['defaultDatasetId'];
                Log::info("📦 [OPTIMIZADO] Dataset ID: {$datasetId}");

                $resultsResponse = Http::withHeaders([
                    'Authorization' => 'Bearer ' . $this->getApiToken(),
                ])
                ->withOptions(['verify' => false])
                ->get("https://api.apify.com/v2/datasets/{$datasetId}/items");

                if (!$resultsResponse->successful()) {
                    Log::error("❌ [OPTIMIZADO] Error al obtener resultados del dataset: {$resultsResponse->status()}");
                    throw new \Exception("Error al obtener resultados del dataset");
                }

                $results = $resultsResponse->json();

                if (!is_array($results)) {
                    Log::error("❌ [OPTIMIZADO] Los resultados no son un array");
                    $results = [];
                }

                Log::info(sprintf('✅ [OPTIMIZADO] Apify completado: %d resultados obtenidos', count($results)));
                return $results;

            } elseif ($status === 'FAILED') {
                $errorMessage = $statusData['data']['error'] ?? 'Error desconocido';
                Log::error("❌ [OPTIMIZADO] Apify Actor falló: {$errorMessage}");
                throw new \Exception("Apify Actor falló: {$errorMessage}");
            }

            sleep(self::CHECK_INTERVAL);
        }

        throw new \Exception('Timeout esperando resultados de Apify (optimizado)');
    }

    /**
     * Esperar resultados de Apify (versión original)
     */
    private function waitForApifyResults(string $runId): array
    {
        $startTime = time();
        $maxWaitTime = 240; // 240 segundos (4 minutos) para ver si funciona

        while ((time() - $startTime) < $maxWaitTime) {
            $statusResponse = Http::withHeaders([
                'Authorization' => 'Bearer ' . $this->getApiToken(),
            ])
            ->withOptions(['verify' => false])
            ->get("https://api.apify.com/v2/actor-runs/{$runId}");

            if (!$statusResponse->successful()) {
                Log::error("❌ Error al obtener estado de Apify: {$statusResponse->status()}");
                Log::error("Respuesta: {$statusResponse->body()}");
                throw new \Exception("Error al consultar estado de Apify: {$statusResponse->status()}");
            }

            $statusData = $statusResponse->json();

            if (!isset($statusData['data']) || !isset($statusData['data']['status'])) {
                Log::error("❌ Respuesta de Apify inválida:");
                Log::error(json_encode($statusData, JSON_PRETTY_PRINT));
                throw new \Exception('Respuesta de Apify no tiene la estructura esperada');
            }

            $status = $statusData['data']['status'];

            Log::info("📊 Estado de Apify: {$status}");

            if ($status === 'SUCCEEDED') {
                if (!isset($statusData['data']['defaultDatasetId'])) {
                    Log::error("❌ No se encontró defaultDatasetId en la respuesta");
                    Log::error(json_encode($statusData, JSON_PRETTY_PRINT));
                    throw new \Exception('No se encontró defaultDatasetId en la respuesta de Apify');
                }

                $datasetId = $statusData['data']['defaultDatasetId'];
                Log::info("📦 Dataset ID: {$datasetId}");
                
                // Log de estadísticas de Apify
                if (isset($statusData['data']['stats'])) {
                    Log::info("📊 Estadísticas de Apify: " . json_encode($statusData['data']['stats'], JSON_PRETTY_PRINT));
                }

                $resultsResponse = Http::withHeaders([
                    'Authorization' => 'Bearer ' . $this->getApiToken(),
                ])
                ->withOptions(['verify' => false])
                ->get("https://api.apify.com/v2/datasets/{$datasetId}/items");

                if (!$resultsResponse->successful()) {
                    Log::error("❌ Error al obtener resultados del dataset: {$resultsResponse->status()}");
                    throw new \Exception("Error al obtener resultados del dataset");
                }

                $results = $resultsResponse->json();

                if (!is_array($results)) {
                    Log::error("❌ Los resultados no son un array");
                    Log::error("Tipo: " . gettype($results));
                    $results = [];
                }

                Log::info(sprintf('✅ Apify completado: %d resultados obtenidos del dataset', count($results)));
                
                // Log detallado de los primeros resultados
                if (count($results) > 0) {
                    Log::debug("📝 Primer resultado de Apify: " . json_encode(array_slice($results, 0, 1), JSON_PRETTY_PRINT));
                } else {
                    Log::warning("⚠️ Apify no devolvió ningún resultado desde el dataset");
                }

                return $results;
            } elseif ($status === 'FAILED') {
                $errorMessage = $statusData['data']['error'] ?? 'Error desconocido';
                Log::error("❌ Apify Actor falló: {$errorMessage}");
                throw new \Exception("Apify Actor falló: {$errorMessage}");
            }

            sleep(self::CHECK_INTERVAL);
        }

        Log::warning('⚠️ Timeout esperando resultados de Apify (240 segundos)');
        return []; // Devolver array vacío en lugar de lanzar excepción
    }

    /**
     * Formatear datos de Apify
     */
    private function formatApifyData(array $apifyItem, string $keyword, string $country, array $params = []): array
    {
        $snapshot = $apifyItem['snapshot'] ?? [];

        // Extraer texto del anuncio
        $adText = $snapshot['body'] ??
                 $snapshot['ad_creative_body'] ??
                 $snapshot['text'] ??
                 $snapshot['description'] ??
                 $apifyItem['body'] ??
                 'Sin texto disponible';

        // Manejar diferentes tipos de datos
        if (is_array($adText)) {
            $adText = $adText['text'] ?? $adText['body'] ?? json_encode($adText);
        } elseif (is_object($adText)) {
            $adText = $adText->text ?? $adText->body ?? json_encode($adText);
        }

        $adText = (string)$adText;

        // Extraer imagen
        $adImageUrl = $this->extractImageUrl($apifyItem);

        // Extraer video
        $adVideoUrl = $this->extractVideoUrl($snapshot);

        // Calcular días de ejecución
        $adStartDate = $apifyItem['ad_delivery_start_time'] ??
                       $apifyItem['ad_creation_time'] ??
                       $apifyItem['start_date'] ??
                       $apifyItem['created_at'] ??
                       $apifyItem['first_seen'] ??
                       null;

        // Almacenar información de fechas originales de Apify para debug y cálculo posterior
        $apifyDateInfo = $this->extractApifyDateInfo($apifyItem, $adStartDate, $params);
        $daysRunning = $this->calculateDaysRunning($adStartDate, $params);

        // Clasificar anuncio
        $hasWhatsApp = $this->checkForWhatsApp($adText) ||
                      $this->checkForWhatsApp($apifyItem['page_name'] ?? '') ||
                      $this->checkForWhatsAppFromApifyFields($apifyItem);

        $isWinner = $daysRunning >= 30 && $hasWhatsApp;
        $isPotential = ($daysRunning >= 7 && $daysRunning < 30 && $hasWhatsApp) ||
                      ($daysRunning >= 30);

        // LOG TRANSPARENTE: Mostrar por qué es o no es ganador/potencial
        $pageName = $apifyItem['page_name'] ?? 'Sin nombre';
        $classification = $isWinner ? '🏆 GANADOR' : ($isPotential ? '⭐ POTENCIAL' : '📊 NORMAL');

        Log::debug("📋 Clasificación '{$pageName}': {$classification} | " .
                   "Días activo: {$daysRunning} | " .
                   "WhatsApp: " . ($hasWhatsApp ? 'SÍ' : 'NO') . " | " .
                   "Fecha inicio: " . ($adStartDate ?: 'NO DISPONIBLE'));

        // Explicar por qué NO es ganador si no lo es
        if (!$isWinner && !$isPotential) {
            if ($daysRunning < 7) {
                Log::debug("   ↳ Razón: Anuncio muy nuevo (necesita 7+ días para ser potencial)");
            } elseif ($daysRunning < 30 && !$hasWhatsApp) {
                Log::debug("   ↳ Razón: Necesita WhatsApp para ser potencial (tiene {$daysRunning} días)");
            }
        } elseif ($isPotential && !$isWinner) {
            if ($daysRunning >= 30 && !$hasWhatsApp) {
                Log::debug("   ↳ Potencial sin WhatsApp (para ser GANADOR necesita WhatsApp)");
            } elseif ($daysRunning < 30) {
                Log::debug("   ↳ Potencial joven (para ser GANADOR necesita 30+ días)");
            }
        }

        return [
            'page_name' => $apifyItem['page_name'] ?? $apifyItem['pageName'] ?? 'Página sin nombre',
            'page_url' => $apifyItem['page_url'] ?? ($apifyItem['page_id'] ?? null ? "https://facebook.com/{$apifyItem['page_id']}" : '#'),
            'ads_library_url' => $apifyItem['ad_snapshot_url'] ?? '',
            'ad_text' => $adText,
            'ad_image_url' => $adImageUrl,
            'ad_video_url' => $adVideoUrl,
            'ads_count' => 1,
            'days_running' => $daysRunning,
            'country' => self::COUNTRY_NAMES[$country] ?? $country,
            'country_code' => $country,
            'platforms' => $apifyItem['platforms'] ?? ['Facebook'],
            'demographics' => $apifyItem['demographics'] ?? null,
            'has_whatsapp' => $hasWhatsApp,
            'whatsapp_number' => $this->extractWhatsApp($adText) ?? 
                                 $this->extractWhatsAppFromApifyFields($apifyItem),
            'matched_keywords' => ["apify | {$keyword}"],
            'search_keyword' => $keyword,
            'is_winner' => $isWinner,
            'is_potential' => $isPotential,
            'ad_id' => $apifyItem['ad_archive_id'] ?? $apifyItem['ad_id'] ?? $apifyItem['id'] ?? null,
            'page_id' => $apifyItem['page_id'] ?? null,
            'library_id' => $apifyItem['ad_archive_id'] ?? $apifyItem['library_id'] ?? null,
            'ad_start_date' => $this->parseDate($apifyItem['ad_delivery_start_time'] ?? null),
            'ad_end_date' => $this->parseDate($apifyItem['ad_delivery_stop_time'] ?? null),
            'last_seen' => $this->parseDate($apifyItem['last_seen'] ?? null),
            'creation_date' => $this->parseDate($apifyItem['ad_creation_time'] ?? null),
            'ad_delivery_start_time' => $this->parseDate($apifyItem['ad_delivery_start_time'] ?? null),
            'ad_delivery_stop_time' => $this->parseDate($apifyItem['ad_delivery_stop_time'] ?? null),
            'total_running_time' => $apifyItem['total_time_running'] ?? null,
            'ad_spend' => $apifyItem['spend'] ?? $apifyItem['spend_range'] ?? null,
            'impressions' => $apifyItem['impressions'] ?? $apifyItem['impressions_range'] ?? null,
            'targeting_info' => $apifyItem['targeting'] ?? $apifyItem['target_audience'] ?? null,
            'ad_type' => $apifyItem['ad_type'] ?? null,
            'ad_format' => $apifyItem['format'] ?? null,
            'ad_status' => $apifyItem['status'] ?? null,
            'is_real_data' => true,
            'is_apify_data' => true,
            'data_source' => 'apify',
            'raw_data' => $apifyItem,
            // Campos para almacenar fechas originales de Apify
            'apify_original_timestamp' => $apifyDateInfo['original_timestamp'],
            'apify_original_date_string' => $apifyDateInfo['original_date_string'],
            'apify_parsed_date' => $apifyDateInfo['parsed_date'],
            'apify_date_debug_info' => $apifyDateInfo['debug_info'],
        ];
    }

    /**
     * Extraer información de fechas originales de Apify para almacenamiento y debug
     */
    private function extractApifyDateInfo(array $apifyItem, $adStartDate, array $params = []): array
    {
        $debugInfo = [
            'timestamp_original' => $adStartDate,
            'timestamp_type' => gettype($adStartDate),
            'params_circulation_from' => $params['circulationDateFrom'] ?? null,
            'params_circulation_to' => $params['circulationDateTo'] ?? null,
            'calculation_time' => now()->toISOString(),
            'available_date_fields' => []
        ];

        // Recopilar todos los campos de fecha disponibles en el item de Apify
        $dateFields = [
            'ad_delivery_start_time',
            'ad_delivery_stop_time', 
            'ad_creation_time',
            'start_date',
            'created_at',
            'first_seen',
            'last_seen',
            'snapshot.created_at',
            'snapshot.start_date'
        ];

        foreach ($dateFields as $field) {
            $value = null;
            if (strpos($field, '.') !== false) {
                // Campo anidado como 'snapshot.created_at'
                $parts = explode('.', $field);
                $value = $apifyItem[$parts[0]][$parts[1]] ?? null;
            } else {
                $value = $apifyItem[$field] ?? null;
            }
            
            if ($value !== null) {
                $debugInfo['available_date_fields'][$field] = [
                    'value' => $value,
                    'type' => gettype($value),
                    'timestamp' => is_numeric($value) ? $value : null
                ];
            }
        }

        // Determinar timestamp original
        $originalTimestamp = null;
        $originalDateString = null;
        $parsedDate = null;

        if (is_numeric($adStartDate)) {
            $originalTimestamp = (int)$adStartDate;
            $originalDateString = (string)$adStartDate;
            
            // Intentar parsear la fecha
            try {
                if ($originalTimestamp > 1000000000) { // Timestamp Unix válido
                    $parsedDate = \Carbon\Carbon::createFromTimestamp($originalTimestamp);
                } else {
                    // Podría ser timestamp en milisegundos
                    $parsedDate = \Carbon\Carbon::createFromTimestamp($originalTimestamp / 1000);
                }
            } catch (\Exception $e) {
                $debugInfo['parse_error'] = $e->getMessage();
            }
        } elseif (is_string($adStartDate)) {
            $originalDateString = $adStartDate;
            try {
                $parsedDate = \Carbon\Carbon::parse($adStartDate);
                $originalTimestamp = $parsedDate->timestamp;
            } catch (\Exception $e) {
                $debugInfo['parse_error'] = $e->getMessage();
            }
        }

        // Log detallado para debug
        Log::debug("📅 Información de fechas Apify:", [
            'original_timestamp' => $originalTimestamp,
            'original_date_string' => $originalDateString,
            'parsed_date' => $parsedDate ? $parsedDate->toISOString() : null,
            'debug_info' => $debugInfo
        ]);

        return [
            'original_timestamp' => $originalTimestamp,
            'original_date_string' => $originalDateString,
            'parsed_date' => $parsedDate,
            'debug_info' => $debugInfo
        ];
    }

    /**
     * Extraer URL de imagen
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

        // Buscar campos directos en snapshot
        $snapshot = $apifyItem['snapshot'] ?? [];
        $imageUrl = $snapshot['image_url'] ??
                   $snapshot['original_image_url'] ??
                   $snapshot['resized_image_url'] ??
                   $apifyItem['image_url'] ??
                   null;

        // Buscar en cards
        if (!$imageUrl && isset($snapshot['cards']) && is_array($snapshot['cards'])) {
            foreach ($snapshot['cards'] as $card) {
                if (!empty($card['image_url'])) {
                    $imageUrl = $card['image_url'];
                    break;
                }
            }
        }

        return $imageUrl;
    }

    /**
     * Extraer URL de video
     */
    private function extractVideoUrl(array $snapshot): ?string
    {
        // Buscar en cards
        if (isset($snapshot['cards']) && is_array($snapshot['cards'])) {
            foreach ($snapshot['cards'] as $card) {
                if (!empty($card['video_hd_url'])) {
                    return $card['video_hd_url'];
                }
                if (!empty($card['video_sd_url'])) {
                    return $card['video_sd_url'];
                }
            }
        }

        return $snapshot['video_url'] ??
               $snapshot['video_hd_url'] ??
               $snapshot['video_sd_url'] ??
               null;
    }

    /**
     * Calcular período para Apify basado en fechas de circulación
     */
    private function calculatePeriod(array $params): string
    {
        // NO usar período específico - traer todos los anuncios
        // Los filtros se aplicarán en el frontend
        Log::debug("📅 Sin período específico (filtros en frontend)");
        return '';
    }
    private function calculateDaysRunning($dateInput, array $params = []): int
    {
        if (!$dateInput) {
            return 0;
        }

        try {
            // Convertir la fecha de Apify a Carbon
            if (is_numeric($dateInput)) {
                $timestamp = (int)$dateInput;
                
                // Verificar si es un timestamp válido (no futuro)
                $currentTimestamp = time();
                
                // Si es un timestamp futuro o muy antiguo, devolver 0
                if ($timestamp > $currentTimestamp || $timestamp < strtotime('-5 years')) {
                    return 0;
                }
                
                $adDate = Carbon::createFromTimestamp($timestamp);
            } else {
                $adDate = Carbon::parse($dateInput);
            }

            // Calcular diferencia en días desde la fecha del anuncio hasta hoy
            $daysDiff = now()->diffInDays($adDate);
            
            // Asegurar que no sea negativo
            return max(0, $daysDiff);
            
        } catch (\Exception $e) {
            // Si hay error, devolver 0
            return 0;
        }
    }

    /**
     * Verificar si contiene WhatsApp usando campos específicos de Apify
     */
    private function checkForWhatsAppFromApifyFields(array $apifyItem): bool
    {
        // Verificar campos específicos de Apify que indican WhatsApp
        $whatsappFields = [
            'cta_type' => 'WHATSAPP_MESSAGE',
            'cta_text' => ['send whatsapp message', 'whatsapp', 'enviar mensaje whatsapp'],
            'caption' => ['whatsapp'],
            'title' => ['api.whatsapp.com', 'wa.me'],
            'link_url' => ['api.whatsapp.com', 'wa.me']
        ];

        // Verificar cta_type
        if (isset($apifyItem['snapshot']['cta_type']) && 
            $apifyItem['snapshot']['cta_type'] === 'WHATSAPP_MESSAGE') {
            return true;
        }

        // Verificar cta_text
        if (isset($apifyItem['snapshot']['cta_text'])) {
            $ctaText = strtolower($apifyItem['snapshot']['cta_text']);
            if (str_contains($ctaText, 'whatsapp') || str_contains($ctaText, 'send whatsapp')) {
                return true;
            }
        }

        // Verificar caption
        if (isset($apifyItem['snapshot']['caption'])) {
            $caption = strtolower($apifyItem['snapshot']['caption']);
            if (str_contains($caption, 'whatsapp')) {
                return true;
            }
        }

        // Verificar title
        if (isset($apifyItem['snapshot']['title'])) {
            $title = strtolower($apifyItem['snapshot']['title']);
            if (str_contains($title, 'api.whatsapp.com') || str_contains($title, 'wa.me')) {
                return true;
            }
        }

        // Verificar link_url
        if (isset($apifyItem['snapshot']['link_url'])) {
            $linkUrl = strtolower($apifyItem['snapshot']['link_url']);
            if (str_contains($linkUrl, 'api.whatsapp.com') || str_contains($linkUrl, 'wa.me')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Verificar si contiene WhatsApp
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

        // Buscar números de teléfono con formatos comunes
        // +56912345678, +1234567890, 912345678, etc.
        if (preg_match('/(\+?\d{1,3}[\s-]?\d{3,4}[\s-]?\d{3,4}[\s-]?\d{0,4})/', $text)) {
            return true;
        }

        // Buscar emojis de teléfono o WhatsApp
        if (preg_match('/📱|📞|💬|✉️/', $text)) {
            return true;
        }

        return false;
    }

    /**
     * Extraer número de WhatsApp desde campos específicos de Apify
     */
    private function extractWhatsAppFromApifyFields(array $apifyItem): ?string
    {
        // Verificar link_url para números de WhatsApp
        if (isset($apifyItem['snapshot']['link_url'])) {
            $linkUrl = $apifyItem['snapshot']['link_url'];
            
            // Buscar números en enlaces wa.me
            if (preg_match('/wa\.me\/(\+?\d+)/', $linkUrl, $matches)) {
                return $matches[1];
            }
            
            // Buscar números en api.whatsapp.com
            if (preg_match('/api\.whatsapp\.com\/send\?phone=(\+?\d+)/', $linkUrl, $matches)) {
                return $matches[1];
            }
        }

        // Verificar title para números
        if (isset($apifyItem['snapshot']['title'])) {
            $title = $apifyItem['snapshot']['title'];
            $number = $this->extractWhatsApp($title);
            if ($number) {
                return $number;
            }
        }

        // Verificar caption para números
        if (isset($apifyItem['snapshot']['caption'])) {
            $caption = $apifyItem['snapshot']['caption'];
            $number = $this->extractWhatsApp($caption);
            if ($number) {
                return $number;
            }
        }

        return null;
    }

    /**
     * Extraer número de WhatsApp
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

    /**
     * Parsear fecha
     */
    private function parseDate(?string $dateString): ?Carbon
    {
        if (!$dateString) {
            return null;
        }

        try {
            return Carbon::parse($dateString);
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Probar conexión con Apify
     */
    public function testConnection(): bool
    {
        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $this->getApiToken(),
            ])
            ->withOptions(['verify' => false])
            ->get("https://api.apify.com/v2/acts/" . $this->getActorId());

            if ($response->successful()) {
                Log::info('✅ Conexión con Apify OK');
                return true;
            }

            Log::error('❌ Error de conexión con Apify: ' . $response->status());
            return false;
        } catch (\Exception $e) {
            Log::error('❌ Error probando Apify: ' . $e->getMessage());
            return false;
        }
    }
}
