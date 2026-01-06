<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

class GeneratedCredential extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'provisioning_request_id',
        'credential_type',
        'username',
        'password',
        'additional_data',
    ];

    protected $casts = [
        'additional_data' => 'encrypted',
    ];

    // We handle encryption manually to use text columns instead of string
    public function setUsernameAttribute($value)
    {
        $this->attributes['username'] = Crypt::encryptString($value);
    }
    
    public function setPasswordAttribute($value)
    {
        $this->attributes['password'] = Crypt::encryptString($value);
    }
    
    public function getUsername(): string
    {
        try {
            return Crypt::decryptString($this->attributes['username']);
        } catch (\Exception $e) {
            return 'decryption_error';
        }
    }

    public function getPassword(): string
    {
        try {
            return Crypt::decryptString($this->attributes['password']);
        } catch (\Exception $e) {
            return 'decryption_error';
        }
    }

    public function getMaskedUsername(): string
    {
        return Str::mask($this->getUsername(), '*', 2);
    }

    public function getMaskedPassword(): string
    {
        return '********';
    }

    public function provisioningRequest(): BelongsTo
    {
        return $this->belongsTo(ProvisioningRequest::class);
    }
}
