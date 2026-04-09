<?php
require __DIR__ . '/firestore_rest.php';

header('Content-Type: application/json');

$stallId = $_GET['id'] ?? '';

if (empty($stallId)) {
    echo json_encode(['success' => false, 'message' => 'Stall ID is required']);
    exit();
}

try {
    /* ===== GET STALL DOCUMENT ===== */
    $stallDoc = firestoreGetDocument('stall', $stallId);

    if (!$stallDoc || !isset($stallDoc['fields'])) {
        echo json_encode(['success' => false, 'message' => 'Stall not found']);
        exit();
    }

    $f = $stallDoc['fields'];

    $stall = [
        'stallId'          => $stallId,
        'stallName'        => $f['stallName']['stringValue']        ?? '-',
        'stallAddress'     => $f['stallAddress']['stringValue']     ?? '-',
        'latitude'         => isset($f['latitude']['doubleValue'])
                                ? (float)$f['latitude']['doubleValue']
                                : (isset($f['latitude']['integerValue'])
                                    ? (float)$f['latitude']['integerValue'] : null),
        'longitude'        => isset($f['longitude']['doubleValue'])
                                ? (float)$f['longitude']['doubleValue']
                                : (isset($f['longitude']['integerValue'])
                                    ? (float)$f['longitude']['integerValue'] : null),
        'distanceKm'       => $f['distanceKm']['doubleValue']
                                ?? $f['distanceKm']['integerValue']  ?? '-',
        'updateStatus'     => $f['updateStatus']['stringValue']     ?? 'Pending',
        'businessPhone'    => $f['businessPhone']['stringValue']    ?? '-',
        'operatingHours'   => $f['operatingHours']['stringValue']   ?? '-',
        'daysOpen'         => $f['daysOpen']['stringValue']         ?? '-',
        'halalStatus'      => $f['halalStatus']['stringValue']      ?? '-',
        'vegetarianOption' => $f['vegetarianOption']['stringValue'] ?? '-',
        'ownerId'          => $f['ownerId']['stringValue']          ?? '',

        // UniKL coordinates (for map line)
        'uniklLatitude'    => 3.1593343,
        'uniklLongitude'   => 101.7013095,
    ];

    /* ===== GET CUISINE NAME ===== */
    $cuisineId = $f['cuisineId']['stringValue'] ?? '';
    $stall['cuisineName'] = '-';

    if (!empty($cuisineId)) {
        $cuisineDoc = firestoreGetDocument('cuisine', $cuisineId);
        if ($cuisineDoc && isset($cuisineDoc['fields'])) {
            // cuisine collection uses 'name' field (not 'cuisineName')
            $stall['cuisineName'] = $cuisineDoc['fields']['name']['stringValue'] ?? '-';
        }
    }

    /* ===== GET STALL PHOTOS from stall_photos collection ===== */
    // stall_photos documents have: stallId, photoUrl, slot, createdAt
    $stall['photos'] = [];

    $photoDocs = firestoreListDocuments('stall_photos');

    if ($photoDocs && isset($photoDocs['documents'])) {
        $photos = [];
        foreach ($photoDocs['documents'] as $doc) {
            $pf = $doc['fields'];
            $docStallId = $pf['stallId']['stringValue'] ?? '';

            if ($docStallId === $stallId) {
                $slot     = (int)($pf['slot']['integerValue'] ?? $pf['slot']['doubleValue'] ?? 0);
                $photoUrl = $pf['photoUrl']['stringValue'] ?? '';

                if (!empty($photoUrl)) {
                    $photos[$slot] = $photoUrl;
                }
            }
        }

        // Sort by slot
        ksort($photos);
        $stall['photos'] = array_values($photos);
    }

    echo json_encode(['success' => true, 'stall' => $stall]);

} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}