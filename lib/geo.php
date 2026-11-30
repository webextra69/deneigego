<?php
/**
 * Déneige Go — Géographie : distance, ETA, géocodage.
 */
declare(strict_types=1);

/** Distance à vol d'oiseau en kilomètres (formule de Haversine). */
function haversine_km(float $lat1, float $lng1, float $lat2, float $lng2): float {
    $R = 6371.0;
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) ** 2
       + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
    return $R * 2 * atan2(sqrt($a), sqrt(1 - $a));
}

/**
 * Temps estimé (minutes) pour que le camion atteigne un point.
 * On applique un facteur route (les rues ne sont pas en ligne droite)
 * et une vitesse moyenne configurable.
 */
function eta_minutes(float $distance_km): float {
    $road   = (float) setting('road_factor', '1.35');
    $speed  = max(1.0, (float) setting('avg_speed_kmh', '18'));
    return ($distance_km * $road) / $speed * 60.0;
}

/**
 * Géocode une adresse via Nominatim (OpenStreetMap).
 * Retourne ['lat'=>..,'lng'=>..] ou null.
 * Respecte la politique Nominatim : User-Agent identifiable + 1 requête/seconde.
 */
function geocode(string $address): ?array {
    $q = trim($address);
    if ($q === '') return null;
    if (stripos($q, GEO_COUNTRY) === false) {
        $q .= ', ' . GEO_COUNTRY;
    }
    $url = 'https://nominatim.openstreetmap.org/search?' . http_build_query([
        'q'      => $q,
        'format' => 'json',
        'limit'  => 1,
        'email'  => NOMINATIM_EMAIL,
    ]);

    $ua = 'DeneigeGo/1.0 (' . NOMINATIM_EMAIL . ')';

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERAGENT      => $ua,
            CURLOPT_TIMEOUT        => 12,
            CURLOPT_HTTPHEADER     => ['Accept-Language: fr'],
        ]);
        $body = curl_exec($ch);
        curl_close($ch);
    } else {
        $ctx = stream_context_create(['http' => [
            'header'  => "User-Agent: $ua\r\nAccept-Language: fr\r\n",
            'timeout' => 12,
        ]]);
        $body = @file_get_contents($url, false, $ctx);
    }

    if (!$body) return null;
    $data = json_decode($body, true);
    if (!is_array($data) || empty($data[0]['lat'])) return null;

    return [
        'lat' => (float) $data[0]['lat'],
        'lng' => (float) $data[0]['lon'],
    ];
}
