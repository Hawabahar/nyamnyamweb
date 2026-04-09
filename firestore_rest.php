<?php

/* ==============================
   BASE64 URL ENCODE
============================== */
function base64url_encode($data)
{
    return rtrim(
        strtr(base64_encode($data), '+/', '-_'),
        '='
    );
}

/* ==============================
   GET OAUTH ACCESS TOKEN (CACHED)
   ⚡ Performance: Caches token for 50 minutes
   💡 This saves 200-500ms per page load!
============================== */
function getAccessToken()
{
    // Check if cached token exists and is still valid
    if (isset($_SESSION['firebase_token']) && 
        isset($_SESSION['firebase_token_expiry']) && 
        time() < $_SESSION['firebase_token_expiry']) {
        return $_SESSION['firebase_token'];
    }

    $key = json_decode(
        file_get_contents(__DIR__ . '/serviceAccountKey.json'),
        true
    );

    $header = base64url_encode(json_encode([
        'alg' => 'RS256',
        'typ' => 'JWT'
    ]));

    $time = time();

    $payload = base64url_encode(json_encode([
        'iss'   => $key['client_email'],
        'scope' => 'https://www.googleapis.com/auth/datastore',
        'aud'   => 'https://oauth2.googleapis.com/token',
        'iat'   => $time,
        'exp'   => $time + 3600
    ]));

    openssl_sign(
        "$header.$payload",
        $signature,
        $key['private_key'],
        'SHA256'
    );

    $jwt = "$header.$payload." . base64url_encode($signature);

    $ch = curl_init('https://oauth2.googleapis.com/token');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_POSTFIELDS     => http_build_query([
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion'  => $jwt
        ])
    ]);

    $response = json_decode(curl_exec($ch), true);
    curl_close($ch);

    if (!isset($response['access_token'])) {
        die('Failed to get access token: ' . json_encode($response));
    }

    // ⚡ Cache token for 50 minutes (token is valid for 60 minutes)
    $_SESSION['firebase_token'] = $response['access_token'];
    $_SESSION['firebase_token_expiry'] = time() + 3000; // 50 minutes

    return $response['access_token'];
}

/* ==============================
   INSERT / UPDATE DOCUMENT
============================== */
function firestoreInsert($collection, $docId, $data)
{
    $projectId = 'nyam-nyam-77a54';
    $token     = getAccessToken();

    $url = "https://firestore.googleapis.com/v1/projects/$projectId/databases/(default)/documents/$collection/$docId";

    $fields = [];

    foreach ($data as $key => $value) {
        // Handle special timestamp keys
        if (($key === 'createdAt' || $key === 'updatedAt' || $key === 'resolvedAt') && is_string($value)) {
            // Convert to Firestore timestamp format
            $fields[$key] = ['timestampValue' => $value];
        } elseif (is_string($value)) {
            $fields[$key] = ['stringValue' => $value];
        } elseif (is_int($value)) {
            $fields[$key] = ['integerValue' => $value];
        } elseif (is_float($value)) {
            $fields[$key] = ['doubleValue' => $value];
        } elseif (is_bool($value)) {
            $fields[$key] = ['booleanValue' => $value];
        }
    }

    $payload = json_encode([
        'fields' => $fields
    ]);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => 'PATCH',
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_HTTPHEADER     => [
            "Authorization: Bearer $token",
            "Content-Type: application/json",
            "Connection: keep-alive"
        ],
        CURLOPT_POSTFIELDS     => $payload
    ]);

    $result = curl_exec($ch);
    curl_close($ch);

    return $result;
}

/* ==============================
   GET DOCUMENT BY FIELD (LOGIN)
============================== */
function firestoreGetByField($collection, $field, $value)
{
    $projectId = 'nyam-nyam-77a54';
    $token     = getAccessToken();

    $url = "https://firestore.googleapis.com/v1/projects/$projectId/databases/(default)/documents:runQuery";

    $query = [
        'structuredQuery' => [
            'from' => [
                ['collectionId' => $collection]
            ],
            'where' => [
                'fieldFilter' => [
                    'field' => ['fieldPath' => $field],
                    'op'    => 'EQUAL',
                    'value' => ['stringValue' => $value]
                ]
            ],
            'limit' => 1
        ]
    ];

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_HTTPHEADER     => [
            "Authorization: Bearer $token",
            "Content-Type: application/json",
            "Connection: keep-alive"
        ],
        CURLOPT_POSTFIELDS     => json_encode($query)
    ]);

    $response = json_decode(curl_exec($ch), true);
    curl_close($ch);

    if (empty($response[0]['document'])) {
        return null;
    }

    return $response[0]['document'];
}

/* ==============================
   GET DOCUMENT BY ID
============================== */
function firestoreGetDocument($collection, $documentId)
{
    $projectId = 'nyam-nyam-77a54';
    $token = getAccessToken();
    
    $url = "https://firestore.googleapis.com/v1/projects/$projectId/databases/(default)/documents/$collection/$documentId";
    
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_HTTPHEADER => [
            "Authorization: Bearer $token",
            "Content-Type: application/json",
            "Connection: keep-alive"
        ]
    ]);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($httpCode === 200) {
        return json_decode($response, true);
    }
    
    return null;
}

/* ==============================
   LIST ALL DOCUMENTS IN COLLECTION
   ⚡ NEW FUNCTION - Get all documents
============================== */
function firestoreListDocuments($collection)
{
    $projectId = 'nyam-nyam-77a54';
    $token = getAccessToken();
    
    $url = "https://firestore.googleapis.com/v1/projects/$projectId/databases/(default)/documents/$collection";
    
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_HTTPHEADER => [
            "Authorization: Bearer $token",
            "Content-Type: application/json",
            "Connection: keep-alive"
        ]
    ]);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($httpCode === 200) {
        return json_decode($response, true);
    }
    
    return ['documents' => []];
}

/* ==============================
   UPDATE DOCUMENT (Partial Update - Preserves other fields!)
============================== */
function firestoreUpdate($collection, $documentId, $data)
{
    $projectId = 'nyam-nyam-77a54';
    $token = getAccessToken();
    
    // Build update mask to only update specified fields
    $updateMask = array_keys($data);
    $maskParam = implode('&updateMask.fieldPaths=', $updateMask);
    
    $url = "https://firestore.googleapis.com/v1/projects/$projectId/databases/(default)/documents/$collection/$documentId?updateMask.fieldPaths=$maskParam";
    
    // Convert data to Firestore format
    $fields = [];
    foreach ($data as $key => $value) {
        // Handle special timestamp keys
        if (($key === 'createdAt' || $key === 'updatedAt' || $key === 'resolvedAt') && is_string($value)) {
            $fields[$key] = ['timestampValue' => $value];
        } elseif (is_string($value)) {
            $fields[$key] = ['stringValue' => $value];
        } elseif (is_int($value)) {
            $fields[$key] = ['integerValue' => $value];
        } elseif (is_float($value) || is_double($value)) {
            $fields[$key] = ['doubleValue' => $value];
        } elseif (is_bool($value)) {
            $fields[$key] = ['booleanValue' => $value];
        }
    }
    
    $payload = json_encode(['fields' => $fields]);
    
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => 'PATCH',
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_HTTPHEADER => [
            "Authorization: Bearer $token",
            "Content-Type: application/json",
            "Connection: keep-alive"
        ],
        CURLOPT_POSTFIELDS => $payload
    ]);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    return ($httpCode === 200);
}

/* ==============================
   DELETE DOCUMENT
============================== */
function firestoreDelete($collection, $documentId)
{
    $projectId = 'nyam-nyam-77a54';
    $token = getAccessToken();
    
    $url = "https://firestore.googleapis.com/v1/projects/$projectId/databases/(default)/documents/$collection/$documentId";
    
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => 'DELETE',
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_HTTPHEADER => [
            "Authorization: Bearer $token",
            "Content-Type: application/json",
            "Connection: keep-alive"
        ]
    ]);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    return ($httpCode === 200 || $httpCode === 204);
}

/* ==============================
   BATCH GET DOCUMENTS (Performance Boost!)
   ⚡ Get multiple documents in one request
============================== */
function firestoreBatchGet($collection, $documentIds)
{
    $projectId = 'nyam-nyam-77a54';
    $token = getAccessToken();
    
    $url = "https://firestore.googleapis.com/v1/projects/$projectId/databases/(default)/documents:batchGet";
    
    $documents = [];
    foreach ($documentIds as $docId) {
        $documents[] = "projects/$projectId/databases/(default)/documents/$collection/$docId";
    }
    
    $payload = json_encode(['documents' => $documents]);
    
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_HTTPHEADER => [
            "Authorization: Bearer $token",
            "Content-Type: application/json",
            "Connection: keep-alive"
        ],
        CURLOPT_POSTFIELDS => $payload
    ]);
    
    $response = json_decode(curl_exec($ch), true);
    curl_close($ch);
    
    return $response;
}