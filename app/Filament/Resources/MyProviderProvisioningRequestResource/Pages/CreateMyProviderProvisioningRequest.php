<?php

namespace App\Filament\Resources\MyProviderProvisioningRequestResource\Pages;

use App\Filament\Resources\MyProviderProvisioningRequestResource;
use App\Jobs\MyProviderProvisioningJob;
use App\Services\CredentialService;
use App\Services\ServerAvatarService;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Radio;
use Filament\Schemas\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\Wizard;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Forms\Set;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

class CreateMyProviderProvisioningRequest extends CreateRecord
{
    use CreateRecord\Concerns\HasWizard;

    protected static string $resource = MyProviderProvisioningRequestResource::class;

    protected function getSteps(): array
    {
        return [
            Step::make('Provider')
                ->description('Choose your server provider')
                ->schema([
                    Radio::make('server_provider_id')
                        ->label('Cloud Provider')
                        ->required()
                        ->options(function () {
                            return \App\Models\ServerProvider::where('user_id', auth()->id())
                                ->where('is_active', true)
                                ->where('is_validated', true)
                                ->get()
                                ->pluck('name', 'id')
                                ->toArray();
                        })
                        ->reactive()
                        ->required(),
                    
                    TextInput::make('server_name')
                        ->label('Server Name')
                        ->helperText('12-character alphabetic string (no dashes or special characters)')
                        ->required()
                        ->maxLength(12)
                        ->regex('/^[a-zA-Z]{12}$/')
                        ->reactive(),
                    
                    \Filament\Forms\Components\Hidden::make('provider')
                        ->reactive()
                        ->afterStateUpdated(function (callable $set, callable $get) {
                            $providerId = $get('server_provider_id');
                            if ($providerId) {
                                $serverProvider = \App\Models\ServerProvider::find($providerId);
                                if ($serverProvider) {
                                    $set('provider', $serverProvider->provider);
                                }
                            }
                        }),
                ]),
            
            Step::make('Configuration')
                ->description('Configure your server details')
                ->schema(fn (Get $get) => [
                    Select::make('region')
                        ->label('Region')
                        ->required()
                        ->options(function (callable $get) {
                            $providerId = $get('server_provider_id');
                            if (!$providerId) return [];
                            
                            try {
                                $serverProvider = \App\Models\ServerProvider::find($providerId);
                                if (!$serverProvider) return [];
                                
                                $provider = \App\Services\CloudProviderFactory::make($serverProvider);
                                $regions = $provider->getRegions();
                                
                                return collect($regions)->mapWithKeys(function ($region) {
                                    return [$region['id'] => $region['label']];
                                })->toArray();

                            } catch (\Exception $e) {
                                return ['' => 'Could not load regions'];
                            }
                        })
                        ->reactive()
                        ->required(),
                    
                    Select::make('plan_slug')
                        ->label('Server Plan')
                        ->required()
                        ->options(function (Get $get) {
                            $providerId = $get('server_provider_id');
                            $region = $get('region');
                            if (!$providerId || !$region) return [];
                            
                            try {
                                $serverProvider = \App\Models\ServerProvider::find($providerId);
                                if (!$serverProvider) return [];
                                
                                $provider = \App\Services\CloudProviderFactory::make($serverProvider);
                                $plans = $provider->getPlans($region);
                                
                                return collect($plans)->mapWithKeys(function ($plan) {
                                    return [$plan['id'] => "{$plan['label']} - {$plan['vcpus']} vCPU, {$plan['memory']}MB RAM, {$plan['disk']}GB SSD - \${$plan['price']}/hr"];
                                })->toArray();

                            } catch (\Exception $e) {
                                return ['' => 'Could not load server plans'];
                            }
                        })
                        ->required(),
                    
                    Select::make('image')
                        ->label('Operating System')
                        ->required()
                        ->default('ubuntu-24.04')
                        ->options(function (Get $get) {
                            $providerId = $get('server_provider_id');
                            if (!$providerId) return ['ubuntu-24.04' => 'Ubuntu 24.04 LTS'];
                            
                            try {
                                $serverProvider = \App\Models\ServerProvider::find($providerId);
                                if (!$serverProvider) return ['ubuntu-24.04' => 'Ubuntu 24.04 LTS'];
                                
                                $provider = \App\Services\CloudProviderFactory::make($serverProvider);
                                $images = $provider->getImages();
                                
                                return collect($images)->mapWithKeys(function ($image) {
                                    return [$image['id'] => $image['label']];
                                })->toArray();

                            } catch (\Exception $e) {
                                return ['ubuntu-24.04' => 'Ubuntu 24.04 LTS'];
                            }
                        }),
                    
                    TextInput::make('root_password')
                        ->label('Root Password')
                        ->password()
                        ->required(function (Get $get) {
                            $providerId = $get('server_provider_id');
                            if (!$providerId) return false;
                            
                            $serverProvider = \App\Models\ServerProvider::find($providerId);
                            return $serverProvider?->provider === 'linode';
                        })
                        ->visible(function (Get $get) {
                            $providerId = $get('server_provider_id');
                            if (!$providerId) return false;
                            
                            $serverProvider = \App\Models\ServerProvider::find($providerId);
                            return $serverProvider?->provider === 'linode';
                        })
                        ->helperText('Required for Linode. For other providers, password will be auto-generated.')
                        ->placeholder('Enter a secure root password'),
                    
                    Toggle::make('nodejs')
                        ->label('Enable Node.js')
                        ->default(false)
                        ->helperText('Enable Node.js runtime for MERN stack applications.')
                        ->reactive(),
                ]),
            
            Step::make('Web Server & Database')
                ->description('Select the web server and database technology')
                ->schema([
                    Radio::make('web_server')
                        ->label('Web Server')
                        ->options([
                            'openlitespeed' => 'OpenLiteSpeed',
                            'nginx' => 'Nginx',
                            'apache2' => 'Apache',
                            'mern' => 'MERN',
                        ])
                        ->default('nginx')
                        ->required()
                        ->reactive(),
                    
                    Select::make('database_type')
                        ->label('Database')
                        ->options(fn(Get $get) => match ($get('web_server')) {
                            'mern' => ['mongodb' => 'MongoDB'],
                            default => ['mysql' => 'MySQL', 'mariadb' => 'MariaDB'],
                        })
                        ->default('mysql')
                        ->required()
                        ->reactive(),
                ]),
            
            Step::make('Application')
                ->description('Choose which application to install')
                ->schema([
                    Select::make('application')
                        ->label('Application')
                        ->options(function (Get $get) {
                            $webServer = $get('web_server');
                            
                            // Server type restrictions
                            if ($webServer === 'openlitespeed') {
                                return [
                                    'wordpress' => 'WordPress',
                                    'wordpress_recipe' => 'WordPress Recipe (Clone)',
                                    'custom' => 'Custom PHP Application',
                                ];
                            }
                            
                            if ($webServer === 'mern') {
                                return [
                                    'uptimekuma' => 'Uptime Kuma',
                                    'nodered' => 'Node-RED',
                                    'n8n' => 'n8n',
                                    'nodebb' => 'NodeBB',
                                ];
                            }
                            
                            // For nginx and apache - all PHP applications
                            return [
                                'wordpress' => 'WordPress',
                                'wordpress_recipe' => 'WordPress Recipe (Clone)',
                                'custom' => 'Custom PHP Application',
                                'joomla' => 'Joomla',
                                'prestashop' => 'PrestaShop',
                                'craftcms' => 'Craft CMS',
                                'mautic' => 'Mautic',
                                'akaunting' => 'Akaunting',
                                'statamic' => 'Statamic',
                            ];
                        })
                        ->disableOptionWhen(function ($value, Get $get) {
                            $webServer = $get('web_server');
                            
                            // OpenLiteSpeed restrictions
                            if ($webServer === 'openlitespeed' && !in_array($value, ['wordpress', 'wordpress_recipe', 'custom'])) {
                                return true;
                            }
                            
                            return false;
                        })
                        ->required()
                        ->reactive(),
                    
                    // Conditionally show for WordPress Recipe (Clone)
                    Select::make('application_id')
                        ->label('Recipe to Clone')
                        ->options([
                            '117397' => 'Blog',
                            '115405' => 'LMS',
                        ])
                        ->required()
                        ->visible(fn(Get $get) => $get('application') === 'wordpress_recipe'),

                    // Conditionally show for standard WordPress
                    Select::make('site_language')
                        ->label('WordPress Language')
                        ->options(fn(ServerAvatarService $s) => $s->getWpLanguages())
                        ->searchable()
                        ->required()
                        ->visible(fn(Get $get) => $get('application') === 'wordpress'),
                    
                    Select::make('timezone')
                        ->label('WordPress Timezone')
                        ->options(fn(ServerAvatarService $s) => $s->getTimezones())
                        ->searchable()
                        ->required()
                        ->visible(fn(Get $get) => $get('application') === 'wordpress'),
                ]),
            
            Step::make('Domain')
                ->description('Configure the application domain')
                ->schema([
                    TextInput::make('domain')->label('Domain Name')->required()->helperText('e.g., example.com'),
                    Toggle::make('www_enabled')->label('Enable www-redirect')->default(true),
                ]),
            
            Step::make('Details & Credentials')
                ->description('App-specific details and credentials')
                ->schema(fn (Get $get) => [
                    Section::make('Generated Credentials')
                        ->description('Leave blank to auto-generate secure credentials.')
                        ->schema([
                            TextInput::make('application_name')->label('Application Name')->helperText('Optional. If left blank, a random 10-character name will be generated.'),
                            Select::make('php_version')
                                ->label('PHP Version')
                                ->options([
                                    '7.2' => 'PHP 7.2',
                                    '7.3' => 'PHP 7.3',
                                    '7.4' => 'PHP 7.4',
                                    '8.0' => 'PHP 8.0',
                                    '8.1' => 'PHP 8.1',
                                    '8.2' => 'PHP 8.2',
                                    '8.3' => 'PHP 8.3',
                                    '8.4' => 'PHP 8.4',
                                    '8.5' => 'PHP 8.5',
                                ])
                                ->default('8.2')
                                ->required()
                                ->visible(fn(Get $get) => in_array($get('application'), ['custom', 'wordpress', 'joomla', 'prestashop', 'craftcms', 'mautic', 'akaunting', 'statamic'])),
                            TextInput::make('app_system_user')->label('System User'),
                            TextInput::make('app_system_password')->label('System User Password')->password(),
                            TextInput::make('database_name')->label('Database Name'),
                            TextInput::make('database_user')->label('Database User'),
                            TextInput::make('database_password')->label('Database Password')->password(),
                        ])->columns(2),
                    
                    ...match ($get('application')) {
                        'wordpress' => [
                            Section::make('WordPress Configuration')->schema([
                                TextInput::make('wp_admin_email')->label('Admin Email')->email()->required(),
                                TextInput::make('wp_admin_user')->label('Admin Username'),
                                TextInput::make('wp_admin_password')->label('Admin Password')->password(),
                                TextInput::make('wp_site_title')->label('Site Title')->required(),
                                Checkbox::make('wp_lscache')->label('Install LiteSpeed Cache Plugin')->visible(fn(Get $get) => $get('web_server') === 'openlitespeed'),
                            ])->columns(2),
                        ],
                        'joomla' => [
                            Section::make('Joomla Configuration')->schema([
                                // No additional fields required for Joomla
                            ])->columns(2),
                        ],
                        'prestashop' => [
                            Section::make('PrestaShop Configuration')->schema([
                                TextInput::make('prestashop_firstname')->label('Admin First Name')->required(),
                                TextInput::make('prestashop_lastname')->label('Admin Last Name')->required(),
                                TextInput::make('prestashop_email')->label('Admin Email')->email()->required(),
                                TextInput::make('prestashop_password')->label('Admin Password')->password()->required(),
                            ])->columns(2),
                        ],
                        'craftcms' => [
                            Section::make('Craft CMS Configuration')->schema([
                                TextInput::make('craftcms_email')->label('Admin Email')->email()->required(),
                                TextInput::make('craftcms_username')->label('Admin Username')->required(),
                                TextInput::make('craftcms_password')->label('Admin Password')->password()->required(),
                                TextInput::make('craftcms_webroot')->label('Webroot')->default('web')->helperText('Default: web'),
                            ])->columns(2),
                        ],
                        'mautic' => [
                            Section::make('Mautic Configuration')->schema([
                                TextInput::make('mautic_firstname')->label('Admin First Name')->required(),
                                TextInput::make('mautic_lastname')->label('Admin Last Name')->required(),
                                TextInput::make('mautic_email')->label('Admin Email')->email()->required(),
                                TextInput::make('mautic_title')->label('Site Title')->required(),
                                TextInput::make('mautic_username')->label('Admin Username')->required(),
                                TextInput::make('mautic_password')->label('Admin Password')->password()->required(),
                                TextInput::make('mautic_mailer_name')->label('Mailer Name')->required(),
                                TextInput::make('mautic_mailer_email')->label('Mailer Email')->email()->required(),
                                TextInput::make('mautic_mailer_host')->label('Mailer Host')->required(),
                                TextInput::make('mautic_mailer_port')->label('Mailer Port')->numeric()->default(25)->required(),
                                TextInput::make('mautic_mailer_username')->label('Mailer Username')->required(),
                                TextInput::make('mautic_mailer_password')->label('Mailer Password')->password()->required(),
                            ])->columns(2),
                        ],
                        'akaunting' => [
                            Section::make('Akaunting Configuration')->schema([
                                TextInput::make('akaunting_email')->label('Admin Email')->email()->required(),
                                TextInput::make('akaunting_password')->label('Admin Password')->password()->required(),
                            ])->columns(2),
                        ],
                        'statamic' => [
                            Section::make('Statamic Configuration')->schema([
                                TextInput::make('statamic_email')->label('Admin Email')->email()->required(),
                                TextInput::make('statamic_password')->label('Admin Password')->password()->required(),
                                TextInput::make('statamic_webroot')->label('Webroot')->default('public')->helperText('Default: public'),
                            ])->columns(2),
                        ],
                        default => [],
                    },
                ]),
            
            Step::make('Review & Provision')
                ->description('Review your configuration before deploying')
                ->schema(fn (Get $get): array => [
                    // A simple text-based summary. In a real app, this could be a custom view.
                    \Filament\Forms\Components\Placeholder::make('summary')
                        ->label('Summary')
                        ->content(function (Get $get) {
                            $providerId = $get('server_provider_id');
                            $serverProvider = $providerId ? \App\Models\ServerProvider::find($providerId) : null;
                            
                            $summary = "Provider: " . ($serverProvider ? $serverProvider->name : "Unknown") . "\n";
                            $summary .= "Web Server: " . Str::title($get('web_server')) . "\n";
                            $summary .= "Application: " . Str::title($get('application')) . "\n";
                            $summary .= "Domain: " . $get('domain') . "\n";
                            return new HtmlString('<pre>' . e($summary) . '</pre>');
                        }),
                    Checkbox::make('confirmation')
                        ->label('I confirm the details are correct and I am ready to provision.')
                        ->required()
                        ->live(), // Add live validation
                ]),
        ];
    }

    private function generateRandomApplicationName(): string
    {
        // Generate a 10-character alphabetical string
        $letters = 'abcdefghijklmnopqrstuvwxyz';
        $name = '';
        for ($i = 0; $i < 10; $i++) {
            $name .= $letters[random_int(0, strlen($letters) - 1)];
        }
        
        // Append numeric date value (YYYYMMDD)
        $dateSuffix = now()->format('Ymd');
        
        return $name . $dateSuffix;
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        try {
            // Remove confirmation field - it's only for user agreement, not stored in DB
            unset($data['confirmation']);
            
            // Generate random application name if not provided
            if (empty($data['application_name'])) {
                $data['application_name'] = $this->generateRandomApplicationName();
            }

            // Ensure provider field is set from server_provider_id
            if (isset($data['server_provider_id'])) {
                $serverProvider = \App\Models\ServerProvider::find($data['server_provider_id']);
                if ($serverProvider) {
                    $data['provider'] = $serverProvider->provider;
                }
            }

            // This is the data that will be passed to MyProviderProvisioningRequest::create()
            return [
                'user_id' => auth()->id(),
                'status' => 'pending',
                'started_at' => now(),
                ...$data
            ];
        } catch (\Exception $e) {
            // Log the error for debugging
            \Log::error('MyProviderProvisioningRequest form validation failed: ' . $e->getMessage());
            \Log::error('Form data: ' . json_encode($data));
            
            // Re-throw the exception so it's displayed to the user
            throw $e;
        }
    }

    protected function afterCreate(): void
    {
        // Ensure provider field is set from server_provider_id if not already set
        if (empty($this->record->provider) && $this->record->server_provider_id) {
            $serverProvider = \App\Models\ServerProvider::find($this->record->server_provider_id);
            if ($serverProvider) {
                $this->record->update(['provider' => $serverProvider->provider]);
            }
        }

        // Dispatch the provisioning job
        MyProviderProvisioningJob::dispatch($this->record)->onQueue('provisioning');
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
