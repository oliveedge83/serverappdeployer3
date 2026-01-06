# ServerAvatar Filament Application - Implementation Architecture

## System Architecture Diagram

```
┌────────────────────────────────────────────────────────────────┐
│                    FILAMENT ADMIN INTERFACE                    │
│ Laravel Filament v4 with Livewire Components, running inside a Laravel 12 app             │
├────────────────────────────────────────────────────────────────┤
│                      7-Step Wizard Form                        │
│  ┌─────────────────────────────────────────────────────────┐  │
│  │  Step 1: Provider │ Step 2: Config │ Step 3: Server    │  │
│  │  Step 4: App      │ Step 5: Domain │ Step 6: Creds     │  │
│  │  Step 7: Review   │                                     │  │
│  └─────────────────────────────────────────────────────────┘  │
└────────────────────────────────────────────────────────────────┘
                            │
                            ▼
┌────────────────────────────────────────────────────────────────┐
│                   LARAVEL APPLICATION LAYER                    │
│  (Controllers, Services, Models, Validation)                   │
├────────────────────────────────────────────────────────────────┤
│                                                                 │
│  ┌──────────────────────────────────────────────────────────┐ │
│  │  ServerAvatarService                                     │ │
│  │  ├─ getHetznerRegions()                                  │ │
│  │  ├─ createServer()                                       │ │
│  │  ├─ createApplication()                                  │ │
│  │  ├─ createDatabase()                                     │ │
│  │  ├─ createSystemUser()                                   │ │
│  │  ├─ getWpLanguages() [Cached]                            │ │
│  │  ├─ getTimezones() [Cached]                              │ │
│  │  └─ pollServerStatus()                                   │ │
│  └──────────────────────────────────────────────────────────┘ │
│                                                                 │
│  ┌──────────────────────────────────────────────────────────┐ │
│  │  ProvisioningController                                  │ │
│  │  ├─ handleStep1() [Provider selection]                   │ │
│  │  ├─ handleStep2() [Server config]                        │ │
│  │  ├─ handleStep3() [Web server]                           │ │
│  │  ├─ handleStep4() [Application]                          │ │
│  │  ├─ handleStep5() [Domain]                               │ │
│  │  ├─ handleStep6() [Credentials]                          │ │
│  │  └─ submitProvisioning() [Step 7]                        │ │
│  └──────────────────────────────────────────────────────────┘ │
│                                                                 │
│  ┌──────────────────────────────────────────────────────────┐ │
│  │  ProvisioningJob (Queued)                                │ │
│  │  ├─ createServerAsync()                                  │ │
│  │  ├─ pollAndWaitForServer()                               │ │
│  │  ├─ deployApplication()                                  │ │
│  │  ├─ encryptAndStoreCredentials()                         │ │
│  │  └─ sendCredentialsEmail()                               │ │
│  └──────────────────────────────────────────────────────────┘ │
│                                                                 │
│  ┌──────────────────────────────────────────────────────────┐ │
│  │  CredentialService                                       │ │
│  │  ├─ generateRandomCredential($length)                    │ │
│  │  ├─ encryptCredential($value)                            │ │
│  │  ├─ decryptCredential($encrypted)                        │ │
│  │  └─ validateFormat($type, $value)                        │ │
│  └──────────────────────────────────────────────────────────┘ │
│                                                                 │
│  ┌──────────────────────────────────────────────────────────┐ │
│  │  Models                                                  │ │
│  │  ├─ ProvisioningRequest                                  │ │
│  │  ├─ GeneratedCredential                                  │ │
│  │  └─ ApplicationConfig                                    │ │
│  └──────────────────────────────────────────────────────────┘ │
│                                                                 │
└────────────────────────────────────────────────────────────────┘
                            │
                            ▼
┌────────────────────────────────────────────────────────────────┐
│                   EXTERNAL API LAYER                           │
├────────────────────────────────────────────────────────────────┤
│                                                                 │
│  ┌──────────────────┐  ┌──────────────────┐                   │
│  │ ServerAvatar API │  │ Hetzner API      │                   │
│  │ (via SA)         │  │ (via ServerAvatar)                   │
│  │                  │  │                  │                   │
│  │ ├─ /servers      │  │ ├─ Regions       │                   │
│  │ ├─ /applications │  │ ├─ Sizes         │                   │
│  │ ├─ /databases    │  │ └─ Creation      │                   │
│  │ ├─ /system-users │  └──────────────────┘                   │
│  │ ├─ /regions      │                                          │
│  │ └─ /timezones    │  ┌──────────────────┐                   │
│  └──────────────────┘  │ Email Service    │                   │
│                        │ (Mailgun/SMTP)   │                   │
│                        │                  │                   │
│                        │ ├─ Send creds    │                   │
│                        │ └─ Notifications │                   │
│                        └──────────────────┘                   │
│                                                                 │
└────────────────────────────────────────────────────────────────┘
                            │
                            ▼
┌────────────────────────────────────────────────────────────────┐
│                    DATABASE LAYER                              │
│  (MySQL / PostgreSQL)                                          │
├────────────────────────────────────────────────────────────────┤
│                                                                 │
│  ├─ provisioning_requests                                      │
│  ├─ generated_credentials (encrypted)                          │
│  ├─ provisioning_audit_logs                                    │
│  └─ application_configs                                        │
│                                                                 │
└────────────────────────────────────────────────────────────────┘
```

## Step-by-Step Data Flow

### Step 1: Provider Selection

```
User selects "Hetzner" or "Custom VPS"
        │
        ▼
Filament Form State Update
        │
        ▼
Session Cache: provider_type = 'hetzner' | 'custom'
        │
        ▼
Conditional Rendering
        ├─ If 'hetzner' → Show Step 2A (Regions/Plans)
        └─ If 'custom' → Show Step 2B (IP/Password)
```

### Step 2A: Hetzner Region & Plan Selection

```
User clicks "Select Region"
        │
        ▼
Livewire Event: "fetchHetznerRegions"
        │
        ▼
ServerAvatarService::getHetznerRegions($providerId)
        │
        ▼
Cache Check:
├─ Cache HIT → Return cached regions (1 hour TTL)
└─ Cache MISS → API call to ServerAvatar
                ├─ GET /organizations/{org}/cloud-server-providers/{id}/regions
                │
                ▼ Response: [
                    { name: "Virginia", value: "us-east-1", ... },
                    { name: "Nuremberg", value: "eu-central-1", ... },
                    ...
                  ]
                │
                ▼
                Cache::put('hetzner_regions', $regions, 3600)
        │
        ▼
Populate Dropdown Options
        │
        ▼
User selects Region + Plan (2GB/4GB/8GB)
        │
        ▼
Session State Update:
{
    hetzner_region: 'us-east-1',
    hetzner_plan: 'cx21' // 4GB
}
```

### Step 3-6: Dynamic Form Rendering

```
Web Server Selection (Step 3)
        │
        ▼
App::where('supports_web_server', $webServer)
        │
        ▼
Filter Available Apps (Step 4)
        │
        ├─ If 'openlitespeed' → [wordpress, wordpress_recipe]
        ├─ If 'nginx'         → [all 11+ apps]
        ├─ If 'apache2'       → [all 11+ apps]
        └─ If 'mern'          → [n8n, uptimekuma, nodered, nodebb]
        │
        ▼
User Selects App (Step 4)
        │
        ▼
Load App-Specific Fields (Step 6)
        │
        ├─ If 'wordpress':
        │   └─ Show: [wp_admin_email, wp_admin_user, wp_admin_password,
        │             wp_site_title, wp_timezone, wp_site_language,
        │             wp_install_litespeed_cache (if openlitespeed)]
        │
        ├─ If 'mautic':
        │   └─ Show: [mautic_admin_email, mautic_first_name, mautic_last_name,
        │             mautic_admin_user, mautic_admin_password,
        │             mautic_mailer_name, mautic_mailer_host,
        │             mautic_mailer_port, mautic_mailer_user,
        │             mautic_mailer_password]
        │
        └─ If other: [Phase 2 - Coming Soon]
```

### Step 7: Final Submission & Provisioning

```
User Clicks "Provision Server"
        │
        ▼
Validate Complete State
        │
        ├─ All required fields present? ✓
        ├─ All formats valid? ✓
        └─ Domain format correct? ✓
        │
        ▼
Save ProvisioningRequest to DB
        │
        ├─ status: 'pending'
        ├─ request_data: $encryptedState
        └─ request_id: UUID
        │
        ▼
Dispatch ProvisioningJob (Async Queue)
        │
        └─ On background worker:
        │
        ├───────────────────────────────────┐
        │ 1. CREATE SERVER                  │
        │                                   │
        │ If Hetzner:                       │
        │ POST /organizations/{org}/servers │
        │ {                                 │
        │   name: "wp-{timestamp}",         │
        │   provider: "hetzner",            │
        │   region: "us-east-1",            │
        │   sizeSlug: "cx21",               │
        │   web_server: "nginx",            │
        │   database_type: "mysql"          │
        │ }                                 │
        │                                   │
        │ If Custom:                        │
        │ POST /direct-installation/        │
        │ generate-command                  │
        │ {                                 │
        │   name: "wp-{timestamp}",         │
        │   ip: "192.0.2.100",              │
        │   root_password: "****",          │
        │   web_server: "nginx",            │
        │   database_type: "mysql"          │
        │ }                                 │
        │                                   │
        │ Response: { server: { id: 123 } }│
        │                                   │
        │ Update DB:                        │
        │ status = 'server_creating'        │
        │ server_id = 123                   │
        └─────────────────────────────────┘
        │
        ├─────────────────────────────┐
        │ 2. POLL SERVER STATUS       │
        │                             │
        │ Loop until ready (max 20min)│
        │ Every 5 seconds:            │
        │ GET /organizations/{org}/    │
        │ servers/{server_id}         │
        │                             │
        │ Check:                      │
        │ agent_status === '1'        │
        │ ssh_status === '1'          │
        │                             │
        │ Update DB:                  │
        │ status = 'server_ready'     │
        │ server_ip = response.ip     │
        └─────────────────────────────┘
        │
        ├────────────────────────────────────────┐
        │ 3. CREATE DATABASE & DATABASE USER     │
        │                                        │
        │ POST /organizations/{org}/servers/     │
        │ {server_id}/databases                  │
        │ {                                      │
        │   name: "wordpress_db",                │
        │   username: "dbuser_abc123",           │
        │   password: "DbPass456def",            │
        │   connection_preference: "localhost"   │
        │ }                                      │
        │                                        │
        │ Response: { message: "created" }      │
        │                                        │
        │ Store Credential:                      │
        │ CREATE GeneratedCredential {           │
        │   type: 'database_user',               │
        │   username: encrypted,                 │
        │   password: encrypted                  │
        │ }                                      │
        └────────────────────────────────────────┘
        │
        ├──────────────────────────────────────┐
        │ 4. CREATE SYSTEM USER (Optional)     │
        │                                      │
        │ POST /organizations/{org}/servers/   │
        │ {server_id}/system-users             │
        │ {                                    │
        │   username: "appuser_xyz789",        │
        │   password: "AppPass012mno",         │
        │   password_confirmation: "..."       │
        │ }                                    │
        │                                      │
        │ Response: { systemUser: { id: 456 }}│
        │                                      │
        │ Store Credential:                    │
        │ CREATE GeneratedCredential {         │
        │   type: 'system_user',               │
        │   username: encrypted,               │
        │   password: encrypted                │
        │ }                                    │
        └──────────────────────────────────────┘
        │
        ├────────────────────────────────────────┐
        │ 5. CREATE APPLICATION (WordPress)      │
        │                                        │
        │ POST /organizations/{org}/servers/     │
        │ {server_id}/applications              │
        │ {                                      │
        │   name: "wordpress-site",             │
        │   method: "one_click",                │
        │   framework: "wordpress",             │
        │   hostname: "example.com",            │
        │   systemUser: "new",                  │
        │   systemUserInfo: {                   │
        │     username: "appuser_xyz789",       │
        │     password: "AppPass012mno"         │
        │   },                                  │
        │   email: "admin@example.com",         │
        │   title: "My Website",                │
        │   username: "wpAdmin",                │
        │   password: "WpAdminPass456",         │
        │   database_name: "wordpress_db",      │
        │   php_version: "8.2",                 │
        │   timezone: "America/New_York",       │
        │   site_language: "en",                │
        │   install_litespeed_cache_plugin: 0   │
        │ }                                      │
        │                                        │
        │ Response: { application: { id: 789 }} │
        │                                        │
        │ Update DB:                            │
        │ status = 'app_deploying'              │
        │ application_id = 789                  │
        │                                        │
        │ Store Credential:                     │
        │ CREATE GeneratedCredential {          │
        │   type: 'wp_admin',                   │
        │   username: encrypted,                │
        │   password: encrypted                 │
        │ }                                     │
        └────────────────────────────────────────┘
        │
        ├─────────────────────────────────┐
        │ 6. POLL APP STATUS              │
        │                                 │
        │ Loop until active (max 10min)   │
        │ Every 10 seconds:               │
        │ GET /organizations/{org}/       │
        │ servers/{server_id}/applications│
        │ /{application_id}               │
        │                                 │
        │ Check: status === 'active'      │
        │                                 │
        │ Update DB:                      │
        │ status = 'app_active'           │
        │ completed_at = now()            │
        └─────────────────────────────────┘
        │
        └──────────────────────────────────┐
                                            │
                                            ▼
                        ┌────────────────────────────────┐
                        │ 7. SEND CREDENTIALS EMAIL      │
                        │                                │
                        │ CredentialService::            │
                        │ sendCredentialsEmail(          │
                        │   user,                        │
                        │   decrypted_credentials,       │
                        │   server_ip,                   │
                        │   application_url              │
                        │ )                              │
                        │                                │
                        │ Email contains:                │
                        │ - WordPress admin URL          │
                        │ - WordPress username           │
                        │ - WordPress password           │
                        │ - Database credentials         │
                        │ - System user credentials      │
                        │ - Server IP                    │
                        │ - Next steps guide             │
                        └────────────────────────────────┘
```

## Database Schema

```sql
-- provisioning_requests
CREATE TABLE provisioning_requests (
    id UUID PRIMARY KEY,
    user_id UUID NOT NULL,
    organization_id UUID NOT NULL,
    status ENUM('pending', 'server_creating', 'server_ready', 
                'app_deploying', 'app_active', 'failed'),
    provider_type VARCHAR(20),
    server_id INTEGER,
    application_id INTEGER,
    request_data LONGTEXT, -- Encrypted JSON
    response_data LONGTEXT, -- Encrypted JSON
    error_message TEXT,
    created_at TIMESTAMP,
    completed_at TIMESTAMP,
    expires_at TIMESTAMP -- Auto-delete after 90 days
);

-- generated_credentials
CREATE TABLE generated_credentials (
    id UUID PRIMARY KEY,
    provisioning_request_id UUID,
    credential_type ENUM('system_user', 'database_user', 'wp_admin'),
    username VARCHAR(255), -- Encrypted
    password VARCHAR(255), -- Encrypted
    created_at TIMESTAMP,
    FOREIGN KEY (provisioning_request_id) REFERENCES provisioning_requests(id)
);

-- provisioning_audit_logs
CREATE TABLE provisioning_audit_logs (
    id UUID PRIMARY KEY,
    provisioning_request_id UUID,
    action VARCHAR(100),
    details LONGTEXT,
    api_response_code INTEGER,
    created_at TIMESTAMP
);

-- application_configs
CREATE TABLE application_configs (
    id UUID PRIMARY KEY,
    provisioning_request_id UUID,
    framework VARCHAR(50),
    domain VARCHAR(255),
    server_id INTEGER,
    application_id INTEGER,
    created_at TIMESTAMP
);
```

## Key Service Classes

### ServerAvatarService

```php
class ServerAvatarService {
    protected $apiToken;
    protected $orgId;
    protected $client; // Guzzle HTTP client
    
    // Region Management
    public function getHetznerRegions($providerId) {
        return Cache::remember(
            "hetzner_regions.{$providerId}",
            3600,
            fn() => $this->client->get("/organizations/{$this->orgId}/cloud-server-providers/{$providerId}/regions")
        );
    }
    
    // Server Provisioning
    public function createServer($payload) {
        return $this->client->post(
            "/organizations/{$this->orgId}/servers",
            ['json' => $payload]
        );
    }
    
    public function generateInstallCommand($payload) {
        return $this->client->post(
            "/organizations/{$this->orgId}/direct-installation/generate-command",
            ['json' => $payload]
        );
    }
    
    public function getServer($serverId) {
        return $this->client->get(
            "/organizations/{$this->orgId}/servers/{$serverId}"
        );
    }
    
    // Application Deployment
    public function createApplication($serverId, $payload) {
        return $this->client->post(
            "/organizations/{$this->orgId}/servers/{$serverId}/applications",
            ['json' => $payload]
        );
    }
    
    public function getApplication($serverId, $appId) {
        return $this->client->get(
            "/organizations/{$this->orgId}/servers/{$serverId}/applications/{$appId}"
        );
    }
    
    // Database Management
    public function createDatabase($serverId, $payload) {
        return $this->client->post(
            "/organizations/{$this->orgId}/servers/{$serverId}/databases",
            ['json' => $payload]
        );
    }
    
    // System User Management
    public function createSystemUser($serverId, $payload) {
        return $this->client->post(
            "/organizations/{$this->orgId}/servers/{$serverId}/system-users",
            ['json' => $payload]
        );
    }
    
    // Static Data
    public function getWpLanguages() {
        return Cache::remember(
            'wp_languages',
            3600,
            fn() => $this->client->get('/wp/languages')
        );
    }
    
    public function getTimezones() {
        return Cache::remember(
            'timezones',
            3600,
            fn() => $this->client->get('/timezone')
        );
    }
}
```

### CredentialService

```php
class CredentialService {
    public function generateRandomCredential($length = 12) {
        $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        $str = '';
        for ($i = 0; $i < $length; $i++) {
            $str .= $chars[rand(0, strlen($chars) - 1)];
        }
        return $str;
    }
    
    public function encryptCredential($value) {
        return encrypt($value);
    }
    
    public function decryptCredential($encrypted) {
        return decrypt($encrypted);
    }
    
    public function validateFormat($type, $value) {
        return match($type) {
            'username' => preg_match('/^[a-zA-Z0-9_]{5,32}$/', $value),
            'password' => preg_match('/^[a-zA-Z0-9]{8,32}$/', $value),
            'database' => preg_match('/^[a-zA-Z0-9_]{3,64}$/', $value),
            'email' => filter_var($value, FILTER_VALIDATE_EMAIL),
            'domain' => preg_match('/^([a-z0-9](-?[a-z0-9])*\.)+[a-z]{2,}$/i', $value),
        };
    }
}
```

## Configuration Structure

```php
// config/serveravatar.php
return [
    'api_token' => env('SERVERAVATAR_API_TOKEN'),
    'organization_id' => env('SERVERAVATAR_ORG_ID'),
    'base_url' => env('SERVERAVATAR_BASE_URL', 'https://api.serveravatar.com'),
    
    'rate_limit' => [
        'requests_per_minute' => 120, // Adjust based on plan
        'backoff_multiplier' => 2,
    ],
    
    'timeout' => [
        'server_creation' => 1200, // 20 minutes
        'app_deployment' => 600,   // 10 minutes
    ],
    
    'hetzner' => [
        'plans' => [
            'cx11' => ['ram' => 2, 'cpu' => 1, 'storage' => 40],
            'cx21' => ['ram' => 4, 'cpu' => 2, 'storage' => 80],
            'cx31' => ['ram' => 8, 'cpu' => 4, 'storage' => 160],
        ],
    ],
];

// config/provisioning-apps.php
return [
    'applications' => [
        'wordpress' => [
            'name' => 'WordPress',
            'framework' => 'wordpress',
            'method' => 'one_click',
            'web_servers' => ['openlitespeed', 'nginx', 'apache2'],
            'database_types' => ['mysql', 'mariadb'],
            'fields' => [
                'wp_admin_email' => ['type' => 'email', 'required' => true],
                'wp_admin_user' => ['type' => 'string', 'required' => true, 'min' => 3],
                'wp_admin_password' => ['type' => 'password', 'required' => true, 'min' => 8],
                'wp_site_title' => ['type' => 'string', 'required' => true],
                'wp_timezone' => ['type' => 'select', 'required' => true, 'source' => 'api'],
                'wp_site_language' => ['type' => 'select', 'required' => true, 'source' => 'api'],
            ],
        ],
        // ... other apps
    ],
];
```

---

**Architecture Document Version:** 1.0  
**Last Updated:** December 2025  
**Ready for Implementation:** Yes
