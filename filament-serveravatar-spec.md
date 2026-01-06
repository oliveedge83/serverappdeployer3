# ServerAvatar Server & Application Provisioning System
## Laravel Filament Application - Detailed Specification

---

## 1. EXECUTIVE OVERVIEW

A **Laravel Filament-based wizard interface** that enables non-technical users to provision servers and deploy applications through ServerAvatar's API. The system provides a multi-step workflow with conditional form rendering based on user selections, automatic credential generation, and real-time integration with ServerAvatar infrastructure.

**Target Users:** SaaS administrators, course creators, digital agencies, resellers  
**Workflow Type:** Multi-step wizard with dynamic form state management  
**Primary Integration:** ServerAvatar API v1  
**Architecture:** Architecture: Laravel 12 + Filament v4 with Livewire state management inside an existing Jetstream/Inertia SaaS boilerplate. This module is built into an existing SaaS boilerplate using Jetstream (Inertia), Cashier, Socialite, Sanctum, Spatie Permission, and Filament 4; it should plug in as an internal admin module without altering auth or billing.

---

## 2. SYSTEM WORKFLOWS

### 2.1 Complete User Journey

```
┌─────────────────────────────────────────────────────────┐
│ STEP 1: SELECT INFRASTRUCTURE PROVIDER                   │
├─────────────────────────────────────────────────────────┤
│ └─ Option A: Hetzner (Cloud Provider)                   │
│    └─ STEP 2A: Select Region → RAM Plan (2GB/4GB/8GB)  │
│ └─ Option B: Self-Hosted VPS                            │
│    └─ STEP 2B: Enter IP & Root Password                │
├─────────────────────────────────────────────────────────┤
│ STEP 3: SELECT WEB SERVER STACK                         │
├─────────────────────────────────────────────────────────┤
│ ├─ OpenLiteSpeed (PHP only, WordPress optimized)       │
│ ├─ Nginx (PHP/Node)                                      │
│ ├─ Apache (PHP/Node)                                     │
│ └─ Node.js (Node-only environments)                     │
├─────────────────────────────────────────────────────────┤
│ STEP 4: SELECT APPLICATION                              │
├─────────────────────────────────────────────────────────┤
│ └─ Available apps filtered by web server selection      │
│    ├─ WordPress (Fresh install)                         │
│    ├─ WordPress Recipe (Clone from template)            │
│    ├─ Joomla, Mautic, PrestaShop, Akaunting, CraftCMS  │
│    ├─ Nextcloud, Moodle, Statamic, PhpMyAdmin          │
│    └─ Node: n8n, Uptime Kuma, Node RED, NodeBB        │
├─────────────────────────────────────────────────────────┤
│ STEP 5: CONFIGURE APPLICATION DOMAIN                    │
├─────────────────────────────────────────────────────────┤
│ ├─ Primary domain (required)                            │
│ ├─ Optional: www subdomain (checkbox)                   │
│ └─ Additional domains (repeatable, future phase)        │
├─────────────────────────────────────────────────────────┤
│ STEP 6: CREDENTIALS & OPTIONAL CUSTOMIZATION            │
├─────────────────────────────────────────────────────────┤
│ ├─ Application Username (optional, auto-generated)      │
│ ├─ Application Password (optional, auto-generated)      │
│ ├─ Database Name (optional, auto-generated)             │
│ ├─ Database Username (optional, auto-generated)         │
│ ├─ Database Password (optional, auto-generated)         │
│ └─ Framework-specific fields (based on Step 4)         │
│    ├─ WordPress: Admin Email, Admin User, Admin Pass,   │
│    │             Site Title, Site Language, Timezone   │
│    ├─ Mautic: First Name, Last Name, Admin Email,       │
│    │          Admin User, Admin Pass, Email Config (5)  │
│    ├─ Joomla: Admin User, Admin Pass, Admin Email      │
│    ├─ PrestaShop: Admin Email, First Name, Last Name,   │
│    │               Admin Pass                           │
│    ├─ Akaunting: Admin Email, Admin Pass                │
│    ├─ Craft CMS: Admin User, Admin Email, Admin Pass   │
│    └─ Node Apps: Framework-specific env vars            │
├─────────────────────────────────────────────────────────┤
│ STEP 7: REVIEW & SUBMIT                                 │
├─────────────────────────────────────────────────────────┤
│ └─ Summary of all configuration before final submission │
│
└──── PROVISION ──> [Processing State] ──> [Success/Error]
```

---

## 3. DETAILED STEP SPECIFICATIONS

### STEP 1: Infrastructure Provider Selection

**UI Component:** Filament Toggle Buttons / Radio Card Group

```
┌──────────────────────────────────────────┐
│ How would you like to host your server?  │
├──────────────────────────────────────────┤
│ ☑ Hetzner Cloud Provider                │
│ ☐ My Own VPS                             │
└──────────────────────────────────────────┘
```

**State Variables:**
- `provider_type`: 'hetzner' | 'custom'
- `hetzner_provider_id`: ?integer (from user's ServerAvatar account)

**Action Triggers:**
- If 'hetzner' selected → Show STEP 2A
- If 'custom' selected → Show STEP 2B

**Backend Requirements:**
- API call: `GET /organizations/{org}/cloud-server-providers` (list providers)
- Filter for Hetzner provider ID in current organization
- Display provider ID selection if multiple providers exist

---

### STEP 2A: Hetzner Configuration

**UI Component:** Filament Select + Multi-option Selector

**2A.1 Region Selection**

```
┌──────────────────────────────────────────┐
│ Select Region:                           │
├──────────────────────────────────────────┤
│ [Dropdown v]  (Dynamically populated)    │
│                                          │
│ Examples:                                │
│ - us-east-1 (Virginia, USA)             │
│ - eu-central-1 (Nuremberg, Germany)     │
│ - ap-south-1 (Singapore)                │
│ - etc.                                   │
└──────────────────────────────────────────┘
```

**State Variables:**
- `hetzner_region`: string (region slug)
- `availability_zones`: ?array (for Lightsail only, not needed for Hetzner)

**Backend Requirements:**
- **API Call:** `GET /organizations/{org}/cloud-server-providers/{hetzner_id}/regions`
- **Response Mapping:**
  - Loop through response array
  - Create select options with `value` → `region` mapping
  - Display `name` as label (e.g., "us-east-1 - Virginia, USA")
  - Cache results for session duration

**Frontend Logic:**
```php
// Pseudo-code
$regions = ServerAvatarService::getHetznerRegions($hetzner_provider_id);
// Returns: [
//   ['name' => 'Virginia', 'country_code' => 'US', 'value' => 'us-east-1', 'available' => true],
//   ...
// ]

// Transform to Filament Select options
$options = $regions->mapWithKeys(function($region) {
    return [$region['value'] => "{$region['value']} - {$region['name']}, {$region['country_code']}"];
});
```

**2A.2 Server Plan Selection**

```
┌──────────────────────────────────────────────────┐
│ Select Server Plan:                              │
├──────────────────────────────────────────────────┤
│ ☐ 2GB RAM - $3/month                            │
│   • 1 CPU Core                                   │
│   • 40GB SSD Storage                            │
│   • 20TB Bandwidth                              │
│                                                  │
│ ☐ 4GB RAM - $6/month                            │
│   • 2 CPU Cores                                 │
│   • 80GB SSD Storage                            │
│   • 40TB Bandwidth                              │
│                                                  │
│ ☑ 8GB RAM - $12/month (Recommended)             │
│   • 4 CPU Cores                                 │
│   • 160GB SSD Storage                           │
│   • 80TB Bandwidth                              │
└──────────────────────────────────────────────────┘
```

**State Variables:**
- `hetzner_plan`: 'cx11' | 'cx21' | 'cx31' (Hetzner size slugs)
- `server_ram`: 2 | 4 | 8 (Display only)

**UI Implementation:**
- Use Filament CheckboxList with custom formatting
- Show specs as description/help text below each option
- Default to 4GB plan

**Backend Logic:**
- Hardcode three plans (2GB, 4GB, 8GB) with fixed Hetzner size slugs
- In future: Fetch from Hetzner API for dynamic plans

**State Variables Summary:**
```php
[
    'provider_type' => 'hetzner',
    'hetzner_provider_id' => 12,
    'hetzner_region' => 'us-east-1',
    'hetzner_plan' => 'cx21',  // 4GB
    'server_ram' => 4,
]
```

---

### STEP 2B: Custom VPS Configuration

**UI Component:** Text Input + Password Input

```
┌──────────────────────────────────────────┐
│ Connect Your VPS                         │
├──────────────────────────────────────────┤
│ Server IP Address:                       │
│ [192.168.1.100________________]          │
│                                          │
│ SSH Port (default: 22):                  │
│ [22____________________]                 │
│                                          │
│ Root Password:                           │
│ [●●●●●●●●●●____________]                │
│                                          │
│ ☐ Test Connection (Future Feature)       │
└──────────────────────────────────────────┘
```

**State Variables:**
- `custom_server_ip`: string (IPv4 address)
- `custom_server_ssh_port`: integer (default: 22)
- `custom_server_root_password`: string (encrypted)

**Validation Rules:**
- IP: Valid IPv4 format (127.0.0.1 - 255.255.255.255)
- Port: Integer 1-65535
- Password: Minimum 8 characters, non-empty

**State Variables Summary:**
```php
[
    'provider_type' => 'custom',
    'custom_server_ip' => '192.168.1.100',
    'custom_server_ssh_port' => 22,
    'custom_server_root_password' => 'encrypted_password',
]
```

---

### STEP 3: Web Server Stack Selection

**UI Component:** Filament Card Group / Radio Buttons

```
┌──────────────────────────────────────────────────┐
│ Select Web Server Stack:                         │
├──────────────────────────────────────────────────┤
│                                                  │
│ [OpenLiteSpeed]  [Nginx]  [Apache]  [Node.js]   │
│                                                  │
│ Selected: Nginx                                  │
│ Description: Lightweight, high-performance,     │
│ supports PHP and Node.js applications.          │
│                                                  │
│ Supported Applications:                         │
│ WordPress, Joomla, Mautic, PrestaShop,         │
│ Akaunting, Craft CMS, Nextcloud, Moodle        │
│                                                  │
└──────────────────────────────────────────────────┘
```

**Available Options:**

| Web Server | Code | Supported Frameworks | Notes |
|------------|------|----------------------|-------|
| OpenLiteSpeed | `openlitespeed` | WordPress only | PHP optimized, includes cache |
| Nginx | `nginx` | WordPress, Joomla, Mautic, PrestaShop, Akaunting, Craft CMS, Nextcloud, Moodle, PhpMyAdmin | Lightweight, modern |
| Apache | `apache2` | All PHP frameworks + WordPress | Traditional, broader compatibility |
| Node.js | `mern` | n8n, Uptime Kuma, Node RED, NodeBB | JavaScript-based applications |

**State Variables:**
- `web_server`: 'openlitespeed' | 'nginx' | 'apache2' | 'mern'

**Frontend Logic:**
```php
// Filter available apps based on web server selection
$available_apps = match($this->state['web_server']) {
    'openlitespeed' => ['wordpress', 'wordpress_recipe'],
    'nginx' => ['wordpress', 'wordpress_recipe', 'joomla', 'mautic', 'prestashop', 'akaunting', 'craftcms', 'nextcloud', 'moodle', 'statamic', 'phpmyadmin'],
    'apache2' => ['wordpress', 'wordpress_recipe', 'joomla', 'mautic', 'prestashop', 'akaunting', 'craftcms', 'nextcloud', 'moodle', 'statamic', 'phpmyadmin'],
    'mern' => [], // No pre-built apps, only custom Node
};
```

**Action Triggers:**
- Filter STEP 4 applications based on selection
- Show only compatible database types (MySQL for PHP, MongoDB for Node)

---

### STEP 4: Application Selection

**UI Component:** Filament Card Group with descriptions

```
┌────────────────────────────────────────────────────┐
│ Select Application to Deploy:                      │
├────────────────────────────────────────────────────┤
│                                                    │
│ [✓] WordPress (Fresh Install)                     │
│     Create a new WordPress blog or website        │
│                                                    │
│ [ ] WordPress (Clone Recipe)                      │
│     Clone from your saved recipe/template         │
│     Status: Coming Soon                           │
│                                                    │
│ [ ] Joomla                                         │
│     Open-source content management system         │
│     Status: Coming Soon                           │
│                                                    │
│ [ ] Mautic                                         │
│     Open-source marketing automation              │
│     Status: Coming Soon                           │
│                                                    │
│ ... (Other apps filtered by web server)           │
│                                                    │
└────────────────────────────────────────────────────┘
```

**Application Registry** (Configurable in database/config):

| Framework | Code | Installation | PHP Versions | Database | Web Servers |
|-----------|------|--------------|--------------|----------|-------------|
| WordPress | `wordpress` | one_click | 7.2-8.4 | MySQL/MariaDB | all |
| WordPress Recipe | `wordpress_recipe` | clone | 7.2-8.4 | MySQL/MariaDB | all |
| Joomla | `joomla` | one_click | 8.1-8.3 | MySQL/MariaDB | Nginx, Apache |
| Mautic | `mautic` | one_click | 7.4, 8.0 | MySQL/MariaDB | Nginx, Apache |
| PrestaShop | `prestashop` | one_click | 8.1-8.4 | MySQL/MariaDB | Nginx, Apache |
| Akaunting | `akaunting` | one_click | 8.1-8.4 | MySQL/MariaDB | Nginx, Apache |
| Craft CMS | `craftcms` | one_click | 8.2-8.4 | MySQL/MariaDB | Nginx, Apache |
| Statamic | `statamic` | one_click | 8.2-8.4 | MySQL/MariaDB | Nginx, Apache |
| Nextcloud | `nextcloud` | one_click | 8.2-8.3 | MySQL/MariaDB | Nginx, Apache |
| Moodle | `moodle` | one_click | 8.0-8.3 | MySQL/MariaDB | Nginx, Apache |
| PhpMyAdmin | `phpmyadmin` | one_click | 7.4-8.4 | N/A | Nginx, Apache |
| n8n | `n8n` | one_click | N/A | MySQL/MongoDB | Node |
| Uptime Kuma | `uptimekuma` | one_click | N/A | (local) | Node |
| Node RED | `nodered` | one_click | N/A | (local) | Node |
| NodeBB | `nodebb` | one_click | N/A | MongoDB | Node |

**State Variables:**
- `application`: string (framework code)
- `installation_method`: 'one_click' | 'clone' | 'custom'

**Conditional Display Rules:**

```javascript
// Display Logic
const appsByWebServer = {
    'openlitespeed': ['wordpress', 'wordpress_recipe'],
    'nginx': [/* all except mern apps */],
    'apache2': [/* all except mern apps */],
    'mern': ['n8n', 'uptimekuma', 'nodered', 'nodebb']
};

// Show "Coming Soon" badge for non-first-phase apps
const phase1Apps = ['wordpress', 'wordpress_recipe'];
const isComing Soon = !phase1Apps.includes(application);
```

---

### STEP 5: Application Domain Configuration

**UI Component:** Text Input + Checkbox

```
┌─────────────────────────────────────────────┐
│ Configure Domain:                           │
├─────────────────────────────────────────────┤
│ Primary Domain:                             │
│ [example.com____________________]           │
│ ⓘ Must be pointing to server IP            │
│                                             │
│ ☑ Also add www subdomain (www.example.com) │
│                                             │
│ Additional Domains: (Coming Soon)           │
│ [Add Domain +]                              │
│                                             │
└─────────────────────────────────────────────┘
```

**State Variables:**
- `primary_domain`: string (domain name)
- `add_www_subdomain`: boolean (default: true)
- `additional_domains`: array (future phase)

**Validation Rules:**
- Domain: Valid DNS format (regex: /^([a-z0-9](-?[a-z0-9])*\.)+[a-z]{2,}$/i)
- Must not contain http://, https://, or www. prefix
- Minimum domain format: domain.tld

**Future Phase Notes:**
- UI for "www" subdomain should be disabled with "Coming Soon" label
- Multi-domain support deferred to Phase 2
- Temp domain option disabled for free servers (per API constraints)

---

### STEP 6: Credentials & Application-Specific Configuration

**6.1 Base Credentials Section**

```
┌─────────────────────────────────────────────────────┐
│ Application Credentials:                            │
├─────────────────────────────────────────────────────┤
│ Note: Leave blank to auto-generate secure values   │
│                                                     │
│ Application System User:                           │
│ [appuser1234____________] (Optional)               │
│                                                     │
│ Application Password:                              │
│ [●●●●●●●●●●____________] (Optional)                │
│                                                     │
│ Database Name:                                     │
│ [wordpress_db____________] (Optional)               │
│                                                     │
│ Database Username:                                 │
│ [db_user_001____________] (Optional)                │
│                                                     │
│ Database Password:                                 │
│ [●●●●●●●●●●____________] (Optional)                │
│                                                     │
│ [✓] Regenerate All (Creates new random values)    │
│                                                     │
└─────────────────────────────────────────────────────┘
```

**State Variables:**
- `app_system_user`: ?string
- `app_system_password`: ?string
- `database_name`: ?string
- `database_user`: ?string
- `database_password`: ?string
- `regenerate_credentials`: boolean

**Auto-Generation Logic:**

```php
// If not provided, generate random alphanumeric strings
private function generateCredential($length = 12): string {
    // Only use simple alphanumeric (a-zA-Z0-9)
    $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    $str = '';
    for ($i = 0; $i < $length; $i++) {
        $str .= $chars[rand(0, strlen($chars) - 1)];
    }
    return $str;
}

// Called on form load if fields are empty
if (empty($this->state['database_name'])) {
    $this->state['database_name'] = 'db_' . $this->generateCredential(10);
    $this->state['database_user'] = 'dbuser_' . $this->generateCredential(10);
    $this->state['database_password'] = $this->generateCredential(12);
    $this->state['app_system_user'] = 'appuser_' . $this->generateCredential(8);
    $this->state['app_system_password'] = $this->generateCredential(12);
}
```

**Validation Rules:**
- All fields: Alphanumeric (a-zA-Z0-9) only
- Usernames: Minimum 5 characters
- Passwords: Minimum 8 characters
- Database names: Alphanumeric + underscore

**6.2 Application-Specific Fields** (Dynamic rendering based on STEP 4 selection)

#### WordPress-Specific Fields

```
┌─────────────────────────────────────────────────┐
│ WordPress Configuration:                        │
├─────────────────────────────────────────────────┤
│                                                 │
│ WordPress Admin Email: *                        │
│ [admin@example.com___________]                  │
│                                                 │
│ WordPress Admin Username: *                     │
│ [wpAdmin_________________]                      │
│                                                 │
│ WordPress Admin Password: *                     │
│ [●●●●●●●●●●____________]                        │
│                                                 │
│ WordPress Site Title: *                         │
│ [My Awesome Website________]                    │
│                                                 │
│ Site Language: *                                │
│ [English (en) v] (Fetched from API)            │
│                                                 │
│ Timezone: *                                     │
│ [America/New_York v]                           │
│                                                 │
│ Install LiteSpeed Cache: (if openlitespeed)    │
│ ☑ Yes                                           │
│                                                 │
└─────────────────────────────────────────────────┘
```

**State Variables:**
```php
[
    // Base credentials
    'app_system_user' => 'appuser_abc123',
    'app_system_password' => 'SecPass456def',
    'database_name' => 'db_example_com',
    'database_user' => 'dbuser_hij789',
    'database_password' => 'DbPass012klm',
    
    // WordPress specific
    'wp_admin_email' => 'admin@example.com',
    'wp_admin_user' => 'wpAdmin',
    'wp_admin_password' => 'WpAdminPass123',
    'wp_site_title' => 'My Awesome Website',
    'wp_site_language' => 'en', // From API languages list
    'wp_timezone' => 'America/New_York', // From API timezones list
    'wp_install_litespeed_cache' => true, // Only if openlitespeed
]
```

**Backend Requirements:**

1. **Fetch Languages:**
```php
// Cache for session
$languages = Cache::remember('wp_languages', 3600, function() {
    return ServerAvatarService::getWpLanguages();
    // Returns: ['af' => 'Afrikaans', 'am' => 'Amharic', ...]
});
```

2. **Fetch Timezones:**
```php
$timezones = Cache::remember('timezones', 3600, function() {
    return ServerAvatarService::getTimezones();
    // Returns: ['America/New_York' => '(UTC-5:00) America/New_York', ...]
});
```

3. **Conditional LiteSpeed Cache Plugin:**
```php
// Only show if web_server === 'openlitespeed'
$showLiteSpeedCache = $this->state['web_server'] === 'openlitespeed';
```

#### Mautic-Specific Fields

```
┌──────────────────────────────────────────────┐
│ Mautic Configuration:                        │
├──────────────────────────────────────────────┤
│ Admin Email: *                                │
│ [admin@example.com________]                   │
│                                               │
│ Admin Username: *                             │
│ [mauticAdmin_________]                        │
│                                               │
│ Admin Password: *                             │
│ [●●●●●●●●●●__________]                        │
│                                               │
│ First Name: *                                 │
│ [John_________________]                       │
│                                               │
│ Last Name: *                                  │
│ [Doe__________________]                       │
│                                               │
│ Email Configuration:                          │
│ Mailer Name: *                                │
│ [noreply@example.com_____]                    │
│                                               │
│ Mailer Host: *                                │
│ [smtp.example.com_________]                   │
│                                               │
│ Mailer Port: *                                │
│ [587_________________]                        │
│                                               │
│ Mailer Username: *                            │
│ [smtp_user@example.com____]                   │
│                                               │
│ Mailer Password: *                            │
│ [●●●●●●●●●●__________]                        │
│                                               │
└──────────────────────────────────────────────┘
```

**State Variables:**
```php
[
    // Base credentials
    'database_name' => 'db_mautic',
    'database_user' => 'mautic_user',
    'database_password' => 'RandomPass123',
    
    // Mautic specific
    'mautic_admin_email' => 'admin@example.com',
    'mautic_admin_user' => 'mauticAdmin',
    'mautic_admin_password' => 'MauticAdminPass123',
    'mautic_first_name' => 'John',
    'mautic_last_name' => 'Doe',
    'mautic_mailer_name' => 'noreply@example.com',
    'mautic_mailer_host' => 'smtp.example.com',
    'mautic_mailer_port' => 587,
    'mautic_mailer_username' => 'smtp_user',
    'mautic_mailer_password' => 'SmtpPass456',
]
```

#### Other Applications (Phase 2)

For Joomla, PrestaShop, Akaunting, Craft CMS, etc., implement based on API documentation during Phase 2. Store configuration in application registry with field definitions:

```php
// Application registry - configurable
'applications' => [
    'joomla' => [
        'framework' => 'joomla',
        'method' => 'one_click',
        'fields' => [
            // Fields will be documented when API details are available
        ]
    ],
    // ... others
]
```

---

### STEP 7: Review & Confirmation

**UI Component:** Summary Card with Read-Only Display

```
┌────────────────────────────────────────────────┐
│ Review Your Configuration:                     │
├────────────────────────────────────────────────┤
│                                                │
│ ✓ INFRASTRUCTURE                              │
│   Provider: Hetzner Cloud                     │
│   Region: us-east-1 (Virginia, USA)           │
│   Plan: 4GB RAM (cx21)                        │
│                                                │
│ ✓ WEB SERVER & APPLICATION                    │
│   Web Server: Nginx                           │
│   Application: WordPress                      │
│   Domain: example.com (+ www)                 │
│                                                │
│ ✓ DATABASE & CREDENTIALS                      │
│   Database: db_example_com                    │
│   DB User: dbuser_abc123                      │
│   App User: appuser_def456                    │
│                                                │
│ ✓ WORDPRESS SPECIFIC                          │
│   Admin: admin@example.com                    │
│   Username: wpAdmin                           │
│   Site Title: My Awesome Website              │
│   Language: English                           │
│   Timezone: America/New_York                  │
│                                                │
│ ⓘ This will create your server and deploy    │
│   your application. This process may take     │
│   10-15 minutes to complete.                  │
│                                                │
│ [Cancel] [← Back] [Provision Server →]        │
│                                                │
└────────────────────────────────────────────────┘
```

**State Display:**
- Show all collected state data in organized sections
- Use chevrons/accordions to collapse/expand sections
- Include confirmation checkbox: "I understand this will create resources and incur charges"

**Action Buttons:**
- **Cancel:** Clear state, return to home
- **Back:** Return to previous step
- **Provision Server:** Initiate API calls (disable after first click)

---

## 4. BACKEND API INTEGRATION LOGIC

### 4.1 Server Provisioning Workflow

```
┌──────────────────────────────────────────────────┐
│ STEP 1: CREATE SERVER (Wait for status)          │
├──────────────────────────────────────────────────┤
│ API Call: POST /organizations/{org}/servers      │
│ OR: POST /organizations/{org}/direct-installation│
│ OR: generate-command for custom servers         │
│                                                  │
│ Response: Server ID, IP address, status         │
│ Status: 'creating' / 'ready'                    │
│ (Poll until ready - max 20 minutes)             │
│                                                  │
│ ✓ Cache server ID for next steps                │
│                                                  │
└──────────────────────────────────────────────────┘

┌──────────────────────────────────────────────────┐
│ STEP 2: CREATE SYSTEM USER (Optional)            │
├──────────────────────────────────────────────────┤
│ API Call: POST /organizations/{org}/servers/    │
│ {server_id}/system-users                        │
│                                                  │
│ Response: System user ID (cache for later)      │
│                                                  │
│ Only if app_system_user provided               │
│                                                  │
└──────────────────────────────────────────────────┘

┌──────────────────────────────────────────────────┐
│ STEP 3: CREATE DATABASE & USER (Always)          │
├──────────────────────────────────────────────────┤
│ API Call: POST /organizations/{org}/servers/    │
│ {server_id}/databases                           │
│                                                  │
│ Parameters:                                     │
│ - name: database_name                           │
│ - username: database_user                       │
│ - password: database_password                   │
│ - connection_preference: 'localhost'            │
│                                                  │
│ Response: Database created                      │
│                                                  │
└──────────────────────────────────────────────────┘

┌──────────────────────────────────────────────────┐
│ STEP 4: CREATE APPLICATION                       │
├──────────────────────────────────────────────────┤
│ API Call: POST /organizations/{org}/servers/    │
│ {server_id}/applications                        │
│                                                  │
│ Method: 'one_click' (for pre-built apps)       │
│ Framework: Based on user selection             │
│ Parameters: Application-specific fields        │
│                                                  │
│ Response: Application ID, installation URL     │
│ Status: 'installing' / 'active'                │
│                                                  │
│ ✓ Store in database for audit trail            │
│                                                  │
└──────────────────────────────────────────────────┘

┌──────────────────────────────────────────────────┐
│ STEP 5: ADD SSL CERTIFICATE (Future)             │
├──────────────────────────────────────────────────┤
│ API Call: POST /organizations/{org}/servers/    │
│ {server_id}/applications/{app_id}/ssl           │
│                                                  │
│ Enable AutoSSL for domain                       │
│                                                  │
│ Status: 'pending' / 'active'                    │
│                                                  │
└──────────────────────────────────────────────────┘
```

### 4.2 API Call Mapping

#### For Hetzner Provider:

```php
$serverPayload = [
    'name' => $serverName, // Generated: wp-{timestamp}
    'provider' => 'hetzner',
    'cloud_server_provider_id' => $hetznerProviderId,
    'version' => 20, // Ubuntu 20.04 (configurable)
    'region' => $region, // e.g., 'us-east-1'
    'sizeSlug' => $sizeSlug, // '1' for 2GB, '2' for 4GB, '3' for 8GB
    'ssh_key' => true,
    'public_key' => $userPublicKey, // Or generated
    'web_server' => $webServer, // 'nginx', 'apache2', 'openlitespeed'
    'database_type' => 'mysql',
    'nodejs' => false, // Or true if MERN
    'yarn' => false, // Optional for MERN
];

$response = ServerAvatarService::createServer($orgId, $serverPayload);
$serverId = $response['server']['id'];
```

#### For Custom Server:

```php
$commandPayload = [
    'name' => $serverName,
    'web_server' => $webServer,
    'database_type' => 'mysql',
    'nodejs' => false,
    'root_password_available' => true,
    'ip' => $customIp,
    'ssh_port' => $sshPort,
    'root_password' => $rootPassword,
];

$commandResponse = ServerAvatarService::generateInstallCommand($orgId, $commandPayload);
$installCommand = $commandResponse['commands']; // User runs this on VPS

// In ServerAvatar UI, they'll see server appear after running command
// For this app, assume manual execution and poll for server creation
$serverId = $this->pollServerCreation($serverId);
```

#### Create Application (WordPress Example):

```php
$appPayload = [
    'name' => $appName, // e.g., 'wordpress-site'
    'method' => 'one_click',
    'framework' => 'wordpress',
    'temp_domain' => false,
    'hostname' => $domain,
    'systemUser' => $useExistingUser ? 'existing' : 'new',
    'systemUserId' => $useExistingUser ? $systemUserId : null,
    'systemUserInfo' => [
        'username' => $appSystemUser,
        'password' => $appSystemPassword,
    ],
    'php_version' => '8.2', // Configurable
    'www' => $addWwwSubdomain,
    'email' => $wpAdminEmail,
    'title' => $wpSiteTitle,
    'username' => $wpAdminUser,
    'password' => $wpAdminPassword,
    'database_name' => $databaseName,
    'timezone' => $timezone,
    'site_language' => $siteLanguage,
    'install_litespeed_cache_plugin' => $installLiteSpeedCache,
];

$appResponse = ServerAvatarService::createApplication($orgId, $serverId, $appPayload);
$applicationId = $appResponse['application']['id'];
```

---

## 5. DATA PERSISTENCE & AUDIT TRAIL

### 5.1 Database Schema

#### Table: `provisioning_requests`

| Column | Type | Description |
|--------|------|-------------|
| id | UUID | Primary key |
| user_id | UUID | Owner of request |
| organization_id | UUID | ServerAvatar organization |
| status | enum | 'pending', 'server_creating', 'server_ready', 'app_deploying', 'app_active', 'failed' |
| provider_type | string | 'hetzner' or 'custom' |
| server_id | integer | ServerAvatar server ID |
| application_id | integer | ServerAvatar application ID |
| request_data | JSON | Full request payload (encrypted) |
| response_data | JSON | Full response data (encrypted) |
| error_message | text | Error details if failed |
| created_at | timestamp | Creation time |
| completed_at | timestamp | Completion time |
| expires_at | timestamp | Retention policy (delete after 90 days) |

#### Table: `generated_credentials`

| Column | Type | Description |
|--------|------|-------------|
| id | UUID | Primary key |
| provisioning_request_id | UUID | FK to provisioning_requests |
| credential_type | enum | 'system_user', 'database_user', 'wp_admin' |
| username | string | Username (encrypted) |
| password | string | Password (encrypted) |
| created_at | timestamp | Generation time |

### 5.2 State Management

Use Laravel Filament's built-in session storage with component-level state:

```php
// In Filament Component
protected $fillable = [
    'provider_type',
    'hetzner_provider_id',
    'hetzner_region',
    'hetzner_plan',
    'custom_server_ip',
    'custom_server_ssh_port',
    'custom_server_root_password',
    'web_server',
    'application',
    'primary_domain',
    'add_www_subdomain',
    'app_system_user',
    'app_system_password',
    'database_name',
    'database_user',
    'database_password',
    // Application-specific...
];

// Session-based persistence across steps
protected function cacheState()
{
    Cache::put(
        "provisioning_wizard.{$this->userId}",
        $this->state,
        now()->addHours(24)
    );
}
```

---

## 6. ERROR HANDLING & VALIDATION

### 6.1 Multi-Level Validation

**Client-Side (Filament):**
- Field-level rules per step
- Real-time domain validation (WHOIS check optional)
- Credential format validation

**Server-Side:**
```php
// Before API submission
$validator = Validator::make($this->state, [
    'primary_domain' => 'required|domain|regex:/^([a-z0-9](-?[a-z0-9])*\.)+[a-z]{2,}$/i',
    'app_system_user' => 'nullable|alpha_num|min:5|max:32',
    'database_name' => 'required|alpha_num|min:3|max:64',
    'database_user' => 'required|alpha_num|min:5|max:32',
    'database_password' => 'required|min:8',
    'wp_admin_email' => 'required|email',
    'wp_admin_user' => 'required|alpha_dash|min:3|max:60',
    'wp_admin_password' => 'required|min:8',
]);
```

**API Response Handling:**

```php
try {
    $serverResponse = ServerAvatarService::createServer($orgId, $serverPayload);
    
    if ($serverResponse->status() === 200) {
        $this->state['server_id'] = $serverResponse['server']['id'];
    } elseif ($serverResponse->status() === 422) {
        // Validation error from API
        throw new ProvisioningException('Invalid server configuration: ' . $serverResponse['message']);
    } elseif ($serverResponse->status() === 429) {
        // Rate limit
        throw new ProvisioningException('API rate limit exceeded. Please try again in a few minutes.');
    } else {
        // Other errors
        throw new ProvisioningException('Server provisioning failed: ' . $serverResponse['message']);
    }
} catch (Exception $e) {
    Log::error('Provisioning error', [
        'user_id' => $this->userId,
        'step' => $this->currentStep,
        'error' => $e->getMessage(),
    ]);
    
    $this->notifyError($e->getMessage());
    // Cleanup: Delete partially created resources
}
```

### 6.2 API Error Codes Mapping

| HTTP Code | Scenario | User Message | Action |
|-----------|----------|--------------|--------|
| 422 | Validation error | "Invalid configuration. Please check: [field]" | Highlight field |
| 429 | Rate limit | "Too many requests. Try again in 5 minutes." | Disable buttons |
| 500 | Server exists | "Server name already exists. Choose a unique name." | Regenerate name |
| 500 | Not enough credits | "Insufficient credits in ServerAvatar account." | Redirect to billing |
| 500 | Limit exceeded | "Subscription limit reached. [X] servers allowed." | Show upgrade option |
| 404 | Resource not found | "Organization/Server not found in ServerAvatar." | Contact support |
| 403 | Permission denied | "You don't have permission for this action." | Contact support |

---

## 7. USER EXPERIENCE FLOW

### 7.1 Loading States

```
Step 1: Provider Selection
├─ Instant

Step 2A/2B: Server Configuration
├─ Load Regions: 1-2 seconds (cached after first load)
└─ No loading state needed

Step 3: Web Server Selection
├─ Filter apps: Instant

Step 4: Application Selection
├─ Load app details: 0.5 seconds

Step 5: Domain Configuration
├─ Domain validation (async): 1-2 seconds
└─ Show spinner while checking

Step 6: Credentials
├─ Load WordPress languages: 2 seconds (cached)
├─ Load timezones: 1 second (cached)
└─ Auto-generate credentials: Instant

Step 7: Review
├─ Show summary instantly

PROVISIONING:
├─ Disable all buttons
├─ Show "Creating Server..." (5-10 minutes)
├─ Poll every 5 seconds for server status
├─ Once ready, show "Deploying Application..." (2-5 minutes)
├─ Poll every 10 seconds for app status
└─ Show success with credentials & login links
```

### 7.2 Success Screen

```
┌──────────────────────────────────────────────────┐
│ ✅ Server Provisioning Complete!                 │
├──────────────────────────────────────────────────┤
│                                                  │
│ Server Details:                                 │
│ IP Address: 192.0.2.42                         │
│ Hostname: wp-12345 (Hetzner)                   │
│ Status: ✓ Active                                │
│                                                  │
│ Application Details:                            │
│ URL: https://example.com                       │
│ Admin Panel: https://example.com/wp-admin      │
│ Username: wpAdmin                              │
│                                                  │
│ Important Credentials:                          │
│ ┌────────────────────────────────────┐          │
│ │ WP Admin Password:                 │          │
│ │ [Copy] ●●●●●●●●●●●●●●●●●●         │          │
│ │                                    │          │
│ │ Database User: dbuser_abc123       │          │
│ │ Database Pass: [Copy] ●●●●●●●●●● │          │
│ └────────────────────────────────────┘          │
│                                                  │
│ System User (SSH/SFTP):                        │
│ [Copy] appuser_def456                          │
│                                                  │
│ Sent credentials to: admin@example.com         │
│                                                  │
│ Next Steps:                                    │
│ 1. Update DNS records pointing to server       │
│ 2. Log in to WordPress at admin URL           │
│ 3. Install your theme/plugins                 │
│                                                  │
│ [← Back] [View Details] [Download Report]     │
│                                                  │
│ Support: contact@serveravatar.com              │
│                                                  │
└──────────────────────────────────────────────────┘
```

---

## 8. IMPLEMENTATION PHASES

### Phase 1: MVP (Current Scope)
- ✅ Server provisioning (Hetzner & custom)
- ✅ WordPress deployment (fresh install)
- ✅ Nginx, Apache, OpenLiteSpeed web servers
- ✅ Automated credential generation
- ✅ Basic error handling

### Phase 2: Extended Applications
- Additional CMS/apps (Joomla, Mautic, PrestaShop, etc.)
- Framework-specific field mapping
- Site clone functionality
- Node.js application support (n8n, Uptime Kuma)

### Phase 3: Advanced Features
- WordPress recipe management (templates/clones)
- Multi-domain support
- SSL certificate automation
- Database backup scheduling
- Server health monitoring dashboard
- Bulk provisioning (CSV import)
- Custom Node application deployment
- Git-based deployments

### Phase 4: Enterprise
- Team collaboration & permissions
- White-label options
- Webhooks & API access
- Terraform/IaC export
- Multi-cloud provider support

---

## 9. SECURITY CONSIDERATIONS

1. **Credential Encryption:**
   - Encrypt all passwords at rest in database
   - Use Laravel's `encrypt()` helper
   - Decrypt only for display/export
   - Never log passwords in plain text

2. **API Token Storage:**
   - Store ServerAvatar API token in `.env` or secrets manager
   - Rotate tokens regularly
   - Use IP whitelisting if available

3. **User Permissions:**
   - Require admin role for provisioning
   - Log all provisioning activities
   - Implement audit trail (created_at, updated_at, deleted_at)

4. **Domain Validation:**
   - Verify domain ownership before deploying
   - Check for typos (similar domains)
   - Warn about expired domains

5. **Rate Limiting:**
   - Implement per-user rate limiting
   - Queue heavy operations
   - Add CAPTCHA for bulk operations

---

## 10. TESTING STRATEGY

**Unit Tests:**
- Credential generation randomness & format
- State validation rules
- API payload construction

**Integration Tests:**
- Mock ServerAvatar API responses
- Test error scenarios (422, 429, 500)
- Test multi-step state transitions

**E2E Tests:**
- Complete wizard flow (Hetzner path)
- Complete wizard flow (custom server path)
- Application-specific conditional rendering
- Error recovery & retry logic

**Manual Testing:**
- Real ServerAvatar API sandbox
- All application types
- Edge cases (special chars, long domains, etc.)

---

## 11. FUTURE ENHANCEMENTS

1. **Headless WordPress:** Support Jamstack deployments
2. **Database Backups:** Automated backup scheduling with ServerAvatar API
3. **Container Support:** Docker-based application deployment
4. **AI Assistant:** Chatbot to guide users through configuration
5. **Cost Estimation:** Real-time pricing calculator
6. **Performance Optimization:** Caching layer setup wizard
7. **Security Hardening:** Firewall rules, fail2ban configuration
8. **Multi-Server Clustering:** Load balancing setup

---

## 12. CONFIGURATION FILES

### `config/serveravatar-apps.php`

```php
return [
    'applications' => [
        'wordpress' => [
            'name' => 'WordPress',
            'framework' => 'wordpress',
            'method' => 'one_click',
            'web_servers' => ['openlitespeed', 'nginx', 'apache2'],
            'database_types' => ['mysql', 'mariadb'],
            'description' => 'Modern blogging and CMS platform',
            'fields' => [
                'wp_admin_email' => ['required', 'email'],
                'wp_admin_user' => ['required', 'string', 'min:3'],
                'wp_admin_password' => ['required', 'string', 'min:8'],
                'wp_site_title' => ['required', 'string'],
                'wp_site_language' => ['required', 'string'],
                'wp_timezone' => ['required', 'string'],
            ],
        ],
        'joomla' => [
            'name' => 'Joomla',
            'framework' => 'joomla',
            'method' => 'one_click',
            'web_servers' => ['nginx', 'apache2'],
            'database_types' => ['mysql', 'mariadb'],
            'status' => 'coming_soon',
            'fields' => [/* ... */],
        ],
        // ... other apps
    ],
];
```

---

## 13. GLOSSARY

| Term | Definition |
|------|-----------|
| **ServerAvatar** | Cloud management platform for server provisioning & app deployment |
| **Hetzner** | German cloud provider with affordable VPS/server options |
| **Provider ID** | ServerAvatar's reference ID for connected cloud accounts |
| **System User** | Linux user for application file access (FTP/SSH) |
| **Database User** | MySQL/MariaDB user for application database access |
| **Size Slug** | Provider's identifier for server plan (RAM, CPU, storage) |
| **Framework** | Type of application (WordPress, Joomla, custom, etc.) |
| **One-Click** | Automated installation method for pre-built applications |
| **Timezone** | Server time zone reference (America/New_York, etc.) |
| **LiteSpeed Cache** | Performance plugin for OpenLiteSpeed-based WordPress |

---

**Document Version:** 1.0  
**Last Updated:** December 2025  
**Status:** Specification Ready for Development
