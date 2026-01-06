<?php

namespace App\Services;

use phpseclib3\Crypt\RSA;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Crypt\RSA\PrivateKey;
use phpseclib3\Crypt\RSA\PublicKey;

class SshKeyService
{
    /**
     * Generate an RSA keypair for SSH authentication.
     *
     * @param string $comment
     * @return array
     */
    public function generateKeyPair(string $comment = 'appcontrol@domain'): array
    {
        // Generate RSA keypair using the static method
        $keyPair = RSA::createKey(4096);
        
        if (!$keyPair) {
            throw new \Exception('Failed to generate SSH keypair');
        }
        
        // Get the private key string
        $privateKeyString = $keyPair->toString('PKCS8');
        
        // Get the public key string in OpenSSH format
        $publicKeyString = $keyPair->getPublicKey()->toString('OpenSSH') . ' ' . $comment;
        
        return [
            'public_key'  => $publicKeyString,
            'private_key' => $privateKeyString,
        ];
    }
    
    /**
     * Get the fingerprint of a public key.
     *
     * @param string $publicKey
     * @return string
     */
    public function getFingerprint(string $publicKey): string
    {
        try {
            $key = PublicKeyLoader::load($publicKey);
            return $key->getFingerprint('sha256');
        } catch (\Exception $e) {
            return 'Unable to generate fingerprint';
        }
    }
}
