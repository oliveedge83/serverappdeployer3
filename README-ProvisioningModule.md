# ServerAvatar Provisioning Module

This document outlines the features and installation instructions for the ServerAvatar Provisioning Module.

## 1. Overview

This module allows administrators and authorized users to provision servers and applications directly from the application's admin panel using the ServerAvatar API. It features a multi-step wizard in Filament to guide the user through the process, from selecting a provider to configuring the application.

**Core Features:**
- **Filament 4 Wizard:** A 7-step wizard for a seamless user experience.
- **Provider Support:** Provision from Hetzner Cloud or connect to a custom VPS.
- **Application Deployment:** One-click installation of supported applications (starting with WordPress and Mautic).
- **Queued Provisioning:** All operations are handled in the background by a queued job, preventing UI timeouts.
- **Status Tracking:** View the real-time status and progress of each provisioning request.
- **Secure Credential Management:** Generated credentials are encrypted and can be securely downloaded.
- **Email Notifications:** Users receive email notifications upon completion or failure of their request.
- **Audit Logging:** Every step of the provisioning process is logged for traceability.

## 2. Installation

Follow these steps to integrate the module into your existing Laravel 12, Jetstream, and Filament 4 application.

### Step 1: Add Files to Your Project

This module consists of several files that need to be placed in your project. If you are reading this, you have likely already added them. Ensure they are in their correct directories.

### Step 2: Configure Environment Variables

Add the following keys to your `.env` file and provide the appropriate values.

```env
# ServerAvatar API Credentials
SERVERAVATAR_API_TOKEN=your_api_token
SERVERAVATAR_ORG_ID=your_organization_uuid

# (Optional) If using the Hetzner provider
HETZNER_PROVIDER_ID=your_hetzner_provider_id_from_serveravatar

# (Optional) Queue connection for provisioning jobs
PROVISIONING_QUEUE_CONNECTION=database
```

### Step 3: Run Database Migrations

Run the new migrations to create the necessary tables for the provisioning module.

```bash
php artisan migrate
```

### Step 4: Configure the Queue Worker

This module relies on a queue worker to process the provisioning jobs. Ensure your queue driver is configured correctly (e.g., `database`, `redis`).

You will need to run a queue worker that listens to the `provisioning` queue.

**Development:**
You can use the built-in `listen` command:
```bash
php artisan queue:listen --queue=provisioning
```

**Production:**
For production, you must configure a process monitor like Supervisor to keep the queue worker running. See the `DEPLOYMENT-ProvisioningModule.md` file for an example configuration.

### Step 5: (Optional) Grant Permissions

The Filament resource is protected by Spatie's permission system. To grant a role access, you need to assign the relevant permissions. The resource automatically checks for `view-any`, `create`, `update`, and `delete` permissions on the `ProvisioningRequest` model.

You can create a seeder or use tinker to grant permissions:
```php
// Example using tinker
$role = \Spatie\Permission\Models\Role::findByName('admin');
$role->givePermissionTo(\Spatie\Permission\Models\Permission::create(['name' => 'create ProvisioningRequest']));
```

## 3. Accessing the Module

Once installed and configured, the provisioning wizard can be accessed in your Filament admin panel. Navigate to the "Provisioning" section and click on "Provisioning Requests".

## 4. Testing the Module

The module includes a suite of unit and feature tests. To run them, execute the following command:

```bash
# Run all tests
php artisan test

# Run only tests related to this module
php artisan test --filter ServerAvatarServiceTest
php artisan test --filter CredentialServiceTest
php artisan test --filter ProvisioningServiceTest
php-artisan-test --filter ProvisioningJobTest
php artisan test --filter ProvisioningRequestResourceTest
```

The tests mock the ServerAvatar API, so they will not perform real HTTP requests and are safe to run.
