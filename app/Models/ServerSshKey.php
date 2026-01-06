<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServerSshKey extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'provisioned_server_id',
        'public_key',
        'private_key',
        'fingerprint',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array
     */
    protected $casts = [
        'private_key' => 'encrypted',
    ];

    /**
     * Get the provisioned server that owns the SSH key.
     */
    public function provisionedServer(): BelongsTo
    {
        return $this->belongsTo(ProvisionedServer::class);
    }
}
