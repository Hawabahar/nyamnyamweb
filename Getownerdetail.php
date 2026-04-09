<?php
require __DIR__ . '/firestore_rest.php';

header('Content-Type: application/json');

$ownerId = $_GET['id'] ?? '';

if (empty($ownerId)) {
    echo json_encode(['success' => false, 'message' => 'Owner ID is required']);
    exit();
}

try {
    // Get owner document
    $ownerDoc = firestoreGetDocument('stall_owners', $ownerId);

    if (!$ownerDoc || !isset($ownerDoc['fields'])) {
        echo json_encode(['success' => false, 'message' => 'Owner not found']);
        exit();
    }

    $ownerFields = $ownerDoc['fields'];

    $owner = [
        'ownerId'        => $ownerId,
        'ownerName'      => $ownerFields['ownerName']['stringValue']      ?? '-',
        'email'          => $ownerFields['email']['stringValue']          ?? '-',
        'mobilePhone'    => $ownerFields['mobilePhone']['stringValue']    ?? '-',
        'companyName'    => $ownerFields['companyName']['stringValue']    ?? '-',
        'businessProof'  => $ownerFields['businessProof']['stringValue']  ?? '',
        'approvalStatus' => $ownerFields['approvalStatus']['stringValue'] ?? 'Pending',
    ];

    // Get stall document linked to this owner
    $stallDoc = firestoreGetByField('stall', 'ownerId', $ownerId);

    $stall = [
        'stallName'    => '-',
        'stallAddress' => '-',
        'latitude'     => null,
        'longitude'    => null,
        'distanceKm'   => '-',
        'updateStatus' => '-',
    ];

    if ($stallDoc && isset($stallDoc['fields'])) {
        $stallFields = $stallDoc['fields'];
        $stall = [
            'stallName'    => $stallFields['stallName']['stringValue']    ?? '-',
            'stallAddress' => $stallFields['stallAddress']['stringValue'] ?? '-',
            'latitude'     => isset($stallFields['latitude']['doubleValue'])
                                ? (float)$stallFields['latitude']['doubleValue']
                                : (isset($stallFields['latitude']['integerValue'])
                                    ? (float)$stallFields['latitude']['integerValue']
                                    : null),
            'longitude'    => isset($stallFields['longitude']['doubleValue'])
                                ? (float)$stallFields['longitude']['doubleValue']
                                : (isset($stallFields['longitude']['integerValue'])
                                    ? (float)$stallFields['longitude']['integerValue']
                                    : null),
            'distanceKm'   => $stallFields['distanceKm']['doubleValue']
                                ?? $stallFields['distanceKm']['integerValue']
                                ?? '-',
            'updateStatus' => $stallFields['updateStatus']['stringValue'] ?? '-',
        ];
    }

    echo json_encode([
        'success' => true,
        'owner'   => $owner,
        'stall'   => $stall,
    ]);

} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}