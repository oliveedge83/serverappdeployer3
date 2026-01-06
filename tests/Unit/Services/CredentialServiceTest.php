<?php

namespace Tests\Unit\Services;

use App\Services\CredentialService;
use Tests\TestCase;

class CredentialServiceTest extends TestCase
{
    protected CredentialService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new CredentialService();
    }

    public function test_generate_random_credential_has_correct_length()
    {
        $credential = $this->service->generateRandomCredential(16);
        $this->assertEquals(16, strlen($credential));
    }

    public function test_encryption_and_decryption_works()
    {
        $original = 'my-secret-password';
        $encrypted = $this->service->encryptCredential($original);
        $decrypted = $this->service->decryptCredential($encrypted);

        $this->assertNotEquals($original, $encrypted);
        $this->assertEquals($original, $decrypted);
    }

    /**
     * @dataProvider validationDataProvider
     */
    public function test_format_validation($type, $value, $expected)
    {
        $this->assertEquals($expected, $this->service->validateFormat($type, $value));
    }

    public static function validationDataProvider(): array
    {
        return [
            ['username', 'validuser', true],
            ['username', 'short', false],
            ['username', 'invalid-char', false],
            ['password', 'validpass123', true],
            ['password', 'short', false],
            ['database', 'valid_db_name', true],
            ['database', 'a', false],
            ['email', 'test@example.com', true],
            ['email', 'invalid-email', false],
            ['domain', 'example.com', true],
            ['domain', 'invalid_domain', false],
        ];
    }
}
