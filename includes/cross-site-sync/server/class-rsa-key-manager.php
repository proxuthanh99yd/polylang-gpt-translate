<?php

/**
 * RSA Key Manager (Server-side)
 * Manage RSA keys and verify signatures from Web A
 */

namespace PLGT\CrossSiteSync\Server;

use PLGT\PLGT_Logger;

if (!defined('ABSPATH')) {
    exit;
}

class RSA_Key_Manager
{
    /**
     * Verify RSA signature using client's public key
     * 
     * @param string $data Original data that was signed
     * @param string $signature Base64 encoded signature
     * @param string $client_public_key Client's public key (from header)
     * @return bool True if signature is valid
     */
    public static function verify_signature($data, $signature, $client_public_key)
    {
        if (empty($client_public_key)) {
            PLGT_Logger::cross_site_sync('Verification failed: No public key provided', [], 'warning');
            return false;
        }

        // Decode signature from base64
        $signature_binary = base64_decode($signature);
        if ($signature_binary === false) {
            PLGT_Logger::cross_site_sync('Verification failed: Invalid signature encoding', [], 'warning');
            return false;
        }

        // Verify signature with client's public key
        $result = openssl_verify($data, $signature_binary, $client_public_key, OPENSSL_ALGO_SHA256);

        if ($result === 1) {
            PLGT_Logger::cross_site_sync('Signature verified successfully', [], 'info');
            return true;
        } elseif ($result === 0) {
            PLGT_Logger::cross_site_sync('Verification failed: Invalid signature', [], 'warning');
            return false;
        } else {
            $error = openssl_error_string();
            PLGT_Logger::cross_site_sync('Verification error: ' . $error, [], 'error');
            return false;
        }
    }

    /**
     * Store client's public key (optional - for IP whitelist or other features)
     * 
     * @param string $source_site Source site URL
     * @param string $public_key Client's public key
     * @return bool
     */
    public static function store_client_public_key($source_site, $public_key)
    {
        $key = 'plgt_sync_client_key_' . md5($source_site);
        update_option($key, $public_key);

        PLGT_Logger::cross_site_sync('Client public key stored', [
            'source_site' => $source_site,
            'key_hash' => md5($public_key)
        ], 'info');

        return true;
    }

    /**
     * Get stored client public key (optional)
     * 
     * @param string $source_site Source site URL
     * @return string|false Public key or false
     */
    public static function get_client_public_key($source_site)
    {
        $key = 'plgt_sync_client_key_' . md5($source_site);
        return get_option($key, false);
    }
}