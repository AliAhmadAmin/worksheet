<?php
/**
 * Pure-PHP Standards-Compliant Web Push (RFC 8291 aes128gcm + RFC 8292 VAPID ES256)
 * Zero external dependencies — works out-of-the-box on PHP 8+ OpenSSL + cURL (Windows XAMPP & Linux)
 */

function dpPushBase64UrlEncode($bin) {
    return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
}

function dpPushBase64UrlDecode($str) {
    $pad = strlen($str) % 4;
    if ($pad) $str .= str_repeat('=', 4 - $pad);
    return base64_decode(strtr($str, '-_', '+/'));
}

function dpPushFindOpenSslCnf() {
    $candidates = [
        'C:/xampp/apache/conf/openssl.cnf',
        'C:/xampp/php/extras/ssl/openssl.cnf',
        'C:/xampp/apache/bin/openssl.cnf',
        '/etc/ssl/openssl.cnf',
        '/etc/pki/tls/openssl.cnf'
    ];
    foreach ($candidates as $c) {
        if (is_file($c)) return $c;
    }
    return null;
}

function dpPushOpenSslConfig() {
    $cfg = ['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC];
    $cnf = dpPushFindOpenSslCnf();
    if ($cnf) $cfg['config'] = $cnf;
    return $cfg;
}

/**
 * Convert raw 65-byte uncompressed EC P-256 public key (0x04 || x || y) into PEM format for OpenSSL
 */
function dpPushRawPublicKeyToPem($rawPub65) {
    // SubjectPublicKeyInfo ASN.1 header for prime256v1 (secp256r1) uncompressed point (65 bytes)
    $derHeader = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200');
    $der = $derHeader . $rawPub65;
    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

/**
 * Convert OpenSSL ASN.1 DER ECDSA signature into raw 64-byte IEEE P1363 (R || S) for JWT ES256
 */
function dpPushDerSigToRaw64($der) {
    if (strlen($der) < 8 || ord($der[0]) !== 0x30) return false;
    $pos = 2;
    if (ord($der[1]) & 0x80) {
        $pos += (ord($der[1]) & 0x7f);
    }
    if (ord($der[$pos]) !== 0x02) return false;
    $rLen = ord($der[$pos + 1]);
    $r = substr($der, $pos + 2, $rLen);
    $pos += 2 + $rLen;

    if (ord($der[$pos]) !== 0x02) return false;
    $sLen = ord($der[$pos + 1]);
    $s = substr($der, $pos + 2, $sLen);

    $r = str_pad(ltrim($r, "\x00"), 32, "\x00", STR_PAD_LEFT);
    $s = str_pad(ltrim($s, "\x00"), 32, "\x00", STR_PAD_LEFT);
    return substr($r, -32) . substr($s, -32);
}

/**
 * HKDF-SHA256 helper (RFC 5869)
 */
function dpPushHkdf($salt, $ikm, $info, $length) {
    $prk = hash_hmac('sha256', $ikm, $salt, true);
    $okm = '';
    $t = '';
    $counter = 1;
    while (strlen($okm) < $length) {
        $t = hash_hmac('sha256', $t . $info . chr($counter), $prk, true);
        $okm .= $t;
        $counter++;
    }
    return substr($okm, 0, $length);
}

/**
 * Ensure VAPID keys table exists and return the active P-256 keypair (auto-generated once)
 */
function dpGetOrCreateVapidKeys(PDO $pdo) {
    static $cached = null;
    if ($cached !== null) return $cached;

    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS push_vapid_keys (
                id INT AUTO_INCREMENT PRIMARY KEY,
                public_key VARCHAR(255) NOT NULL,
                private_pem TEXT NOT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $row = $pdo->query("SELECT public_key, private_pem FROM push_vapid_keys ORDER BY id ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        if ($row && !empty($row['public_key']) && !empty($row['private_pem'])) {
            $cached = $row;
            return $cached;
        }

        if (!extension_loaded('openssl')) return null;

        $cfg = dpPushOpenSslConfig();
        $res = @openssl_pkey_new($cfg);
        if (!$res) return null;

        $details = openssl_pkey_get_details($res);
        $x = str_pad($details['ec']['x'] ?? '', 32, "\x00", STR_PAD_LEFT);
        $y = str_pad($details['ec']['y'] ?? '', 32, "\x00", STR_PAD_LEFT);
        $rawPub = "\x04" . $x . $y;
        $pubB64 = dpPushBase64UrlEncode($rawPub);

        $privPem = '';
        if (!@openssl_pkey_export($res, $privPem, null, $cfg)) {
            return null;
        }

        $stmt = $pdo->prepare("INSERT INTO push_vapid_keys (public_key, private_pem) VALUES (?, ?)");
        $stmt->execute([$pubB64, $privPem]);

        $cached = ['public_key' => $pubB64, 'private_pem' => $privPem];
        return $cached;
    } catch (Exception $e) {
        return null;
    }
}

/**
 * Encrypt JSON payload per RFC 8291 (aes128gcm)
 */
function dpEncryptWebPushPayload($payloadJson, $userPubB64, $userAuthB64) {
    if (!function_exists('openssl_pkey_derive')) return null;

    $userPubRaw = dpPushBase64UrlDecode($userPubB64);
    $userAuth = dpPushBase64UrlDecode($userAuthB64);
    if (strlen($userPubRaw) !== 65 || strlen($userAuth) < 16) return null;

    $cfg = dpPushOpenSslConfig();
    $localKey = @openssl_pkey_new($cfg);
    if (!$localKey) return null;

    $localDet = openssl_pkey_get_details($localKey);
    $lx = str_pad($localDet['ec']['x'] ?? '', 32, "\x00", STR_PAD_LEFT);
    $ly = str_pad($localDet['ec']['y'] ?? '', 32, "\x00", STR_PAD_LEFT);
    $localPubRaw = "\x04" . $lx . $ly;

    $userPubPem = dpPushRawPublicKeyToPem($userPubRaw);
    $sharedSecret = @openssl_pkey_derive($userPubPem, $localKey, 32);
    if (!$sharedSecret || strlen($sharedSecret) !== 32) return null;

    $salt = random_bytes(16);

    // RFC 8291 Key Derivation
    $keyInfo = "WebPush: info\x00" . $userPubRaw . $localPubRaw;
    $ikm = dpPushHkdf($userAuth, $sharedSecret, $keyInfo, 32);
    $cek = dpPushHkdf($salt, $ikm, "Content-Encoding: aes128gcm\x00", 16);
    $nonce = dpPushHkdf($salt, $ikm, "Content-Encoding: nonce\x00", 12);

    // Pad with RFC 8188 delimiter 0x02
    $plaintext = $payloadJson . "\x02";
    $tag = '';
    $ciphertext = @openssl_encrypt($plaintext, 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
    if ($ciphertext === false || strlen($tag) !== 16) return null;

    // RFC 8188 Coding Header: salt(16) || rs(4, uint32 BE = 4096) || idlen(1 = 65) || keyid(65)
    $header = $salt . pack('N', 4096) . chr(65) . $localPubRaw;
    return $header . $ciphertext . $tag;
}

/**
 * Create RFC 8292 VAPID Authorization header
 */
function dpBuildVapidAuthHeader($endpoint, $vapidPubB64, $vapidPrivPem, $subject = 'mailto:admin@discoverpakistan.tv') {
    $parsed = parse_url($endpoint);
    if (empty($parsed['scheme']) || empty($parsed['host'])) return null;
    $aud = $parsed['scheme'] . '://' . $parsed['host'] . (!empty($parsed['port']) ? ':' . $parsed['port'] : '');

    $header = dpPushBase64UrlEncode(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
    $claims = dpPushBase64UrlEncode(json_encode([
        'aud' => $aud,
        'exp' => time() + 43200, // 12 hours
        'sub' => $subject
    ]));

    $signingInput = $header . '.' . $claims;
    $privKey = @openssl_pkey_get_private($vapidPrivPem);
    if (!$privKey) return null;

    $derSig = '';
    if (!@openssl_sign($signingInput, $derSig, $privKey, OPENSSL_ALGO_SHA256)) return null;
    $rawSig = dpPushDerSigToRaw64($derSig);
    if (!$rawSig) return null;

    $jwt = $signingInput . '.' . dpPushBase64UrlEncode($rawSig);
    return "vapid t={$jwt}, k={$vapidPubB64}";
}

/**
 * Send Web Push notifications to a list of user IDs (fast parallel curl_multi, 2s timeout, auto-cleans stale endpoints)
 */
function dpSendWebPushToUsers(PDO $pdo, array $userIds, array $payload) {
    $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
    if (empty($userIds) || !extension_loaded('curl') || !extension_loaded('openssl')) {
        return ['sent' => 0, 'failed' => 0];
    }

    $vapid = dpGetOrCreateVapidKeys($pdo);
    if (!$vapid) return ['sent' => 0, 'failed' => 0];

    try {
        $in = implode(',', array_fill(0, count($userIds), '?'));
        $stmt = $pdo->prepare("SELECT id, endpoint, p256dh, auth FROM push_subscriptions WHERE user_id IN ($in)");
        $stmt->execute($userIds);
        $subs = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        return ['sent' => 0, 'failed' => 0];
    }

    if (empty($subs)) return ['sent' => 0, 'failed' => 0];

    $payloadJson = json_encode($payload, JSON_UNESCAPED_UNICODE);
    $mh = curl_multi_init();
    $handles = [];

    foreach ($subs as $sub) {
        $body = dpEncryptWebPushPayload($payloadJson, $sub['p256dh'], $sub['auth']);
        $authHeader = dpBuildVapidAuthHeader($sub['endpoint'], $vapid['public_key'], $vapid['private_pem']);
        if (!$body || !$authHeader) continue;

        $ch = curl_init($sub['endpoint']);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => 3,
            CURLOPT_SSL_VERIFYPEER => false, // Avoid XAMPP missing CA bundle issues on local Windows
            CURLOPT_HTTPHEADER => [
                'Authorization: ' . $authHeader,
                'Content-Encoding: aes128gcm',
                'Content-Type: application/octet-stream',
                'TTL: 86400',
                'Urgency: normal',
                'Content-Length: ' . strlen($body)
            ]
        ]);
        curl_multi_add_handle($mh, $ch);
        $handles[] = ['ch' => $ch, 'id' => (int)$sub['id']];
    }

    if (empty($handles)) {
        curl_multi_close($mh);
        return ['sent' => 0, 'failed' => 0];
    }

    $running = null;
    do {
        $status = curl_multi_exec($mh, $running);
        if ($running) {
            curl_multi_select($mh, 0.2);
        }
    } while ($running && $status === CURLM_OK);

    $sent = 0;
    $failed = 0;
    $staleIds = [];
    foreach ($handles as $h) {
        $code = (int)curl_getinfo($h['ch'], CURLINFO_HTTP_CODE);
        if ($code >= 200 && $code < 300) {
            $sent++;
        } else {
            $failed++;
            if ($code === 404 || $code === 410) {
                $staleIds[] = $h['id'];
            }
        }
        curl_multi_remove_handle($mh, $h['ch']);
        curl_close($h['ch']);
    }
    curl_multi_close($mh);

    if (!empty($staleIds)) {
        try {
            $inS = implode(',', array_fill(0, count($staleIds), '?'));
            $pdo->prepare("DELETE FROM push_subscriptions WHERE id IN ($inS)")->execute($staleIds);
        } catch (Exception $e) {}
    }

    return ['sent' => $sent, 'failed' => $failed];
}
