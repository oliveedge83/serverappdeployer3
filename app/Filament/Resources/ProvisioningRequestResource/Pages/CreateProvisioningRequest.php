<?php

namespace App\Filament\Resources\ProvisioningRequestResource\Pages;

use App\Filament\Resources\ProvisioningRequestResource;
use App\Jobs\ProvisioningJob;
use App\Services\CredentialService;
use App\Services\ProvisioningService;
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

class CreateProvisioningRequest extends CreateRecord
{
    use CreateRecord\Concerns\HasWizard;

    protected static string $resource = ProvisioningRequestResource::class;

    protected function getSteps(): array
    {
        return [
            Step::make('Provider')
                ->description('Choose your server provider')
                ->schema([
                    Radio::make('provider_type')
                        ->label('Provider Type')
                        ->options([
                            'hetzner' => 'Hetzner Cloud',
                            'custom' => 'Custom VPS (Existing Server)',
                        ])
                        ->default('hetzner')
                        ->reactive()
                        ->required(),
                    TextInput::make('server_name')
                        ->label('Server Name')
                        ->helperText('12-character alphabetic string (no dashes or special characters)')
                        ->required()
                        ->maxLength(12)
                        ->regex('/^[a-zA-Z]{12}$/')
                        ->reactive(),
                ]),
            Step::make('Configuration')
                ->description('Configure your server details')
                ->schema(fn (Get $get) => match ($get('provider_type')) {
                    'hetzner' => [
                        Select::make('hetzner_region')
                            ->label('Hetzner Region')
                            ->options(function (ServerAvatarService $serverAvatarService) {
                                $providerId = config('serveravatar.hetzner.provider_id');
                                if (!$providerId) {
                                    return ['' => 'Hetzner Provider ID not set'];
                                }
                                try {
                                    $regions = $serverAvatarService->getHetznerRegions($providerId);
                                    $regionMapping = [
                                        'fsn1' => 'EU-Central-Germany (Falkenstein)',
                                        'nbg1' => 'EU-Central-Germany (Nuremberg)',
                                        'hel1' => 'EU-Central-Nordic (Helsinki)',
                                        'ash' => 'US-East (Ashburn, VA)',
                                        'hil' => 'US-West (Hillsboro, OR)',
                                        'sin' => 'Asia-Pacific (Singapore)',
                                    ];

                                    return collect($regions)->pluck('name', 'value')->mapWithKeys(function ($name, $value) use ($regionMapping) {
                                        return [$value => $regionMapping[$value] ?? $name];
                                    });

                                } catch (\Exception $e) {
                                    return ['' => 'Could not load regions'];
                                }
                            })
                            ->reactive()
                            ->required(),
                        Select::make('sizeSlug')
                            ->label('Server Plan')
                            ->options(function (Get $get, ServerAvatarService $serverAvatarService) {
                                $region = $get('hetzner_region');
                                if (!$region) {
                                    return [];
                                }

                                $providerId = config('serveravatar.hetzner.provider_id');
                                try {
                                    $sizesData = $serverAvatarService->getHetznerSizes($providerId, $region);
                                    $availableSlugs = collect($sizesData['available_plans']);
                                    
                                    return collect($sizesData['sizes'])->flatMap(function ($category) {
                                        return $category['list'];
                                    })->whereIn('slug', $availableSlugs)
                                    ->take(5) // Top 5 as requested
                                    ->pluck('label', 'slug')
                                    ->mapWithKeys(function ($label, $slug) use ($sizesData) {
                                        $planDetails = collect($sizesData['sizes'])->flatMap(fn($c) => $c['list'])->firstWhere('slug', $slug);
                                        $formattedLabel = sprintf('%s - %s RAM, %s CPU, %s Storage (€%s)', 
                                            $planDetails['label'], 
                                            $planDetails['ram_size_in_mb'] / 1024 . ' GB', 
                                            $planDetails['cpu_core'] . ' vCPU', 
                                            $planDetails['disk_size_in_gb'] . ' GB',
                                            $planDetails['price']
                                        );
                                        return [$slug => $formattedLabel];
                                    });

                                } catch (\Exception $e) {
                                    Log::error('Failed to load Hetzner sizes: ' . $e->getMessage());
                                    return ['' => 'Could not load server plans'];
                                }
                            })
                            ->required(),
                        Select::make('os_version')
                            ->label('OS Version')
                            ->options([
                                '20' => 'Ubuntu 20.04 LTS',
                                '22' => 'Ubuntu 22.04 LTS',
                                '24' => 'Ubuntu 24.04 LTS',
                            ])
                            ->default('22')
                            ->required(),
                        Toggle::make('ssh_key_enabled')
                            ->label('Enable SSH Key Authentication')
                            ->default(false)
                            ->reactive(),
                        \Filament\Forms\Components\Textarea::make('public_ssh_key')
                            ->label('Public SSH Key')
                            ->rows(4)
                            ->helperText('Paste your public SSH key here. Required if SSH key authentication is enabled.')
                            ->visible(fn (Get $get) => $get('ssh_key_enabled'))
                            ->required(fn (Get $get) => $get('ssh_key_enabled')),
                        Toggle::make('nodejs_enabled')
                            ->label('Enable Node.js')
                            ->default(false)
                            ->helperText('Enable Node.js runtime for MERN stack applications.')
                            ->reactive(),
                    ],
                    'custom' => [
                        TextInput::make('custom_ip')->label('Server IP Address')->ip()->required(),
                        TextInput::make('custom_port')->label('SSH Port')->numeric()->default(22)->required(),
                        TextInput::make('custom_root_password')->label('Root Password')->password()->required(),
                    ],
                    default => [],
                }),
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
                        ->default('openlitespeed')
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
                            $summary = "Provider: " . Str::title($get('provider_type')) . "\n";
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

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        try {
            // Generate random application name if not provided
            if (empty($data['application_name'])) {
                $data['application_name'] = $this->generateRandomApplicationName();
            }

            $provisioningService = app(ProvisioningService::class);
            $preparedPayload = $provisioningService->prepareProvisioningPayload($data);

            // This is the data that will be passed to ProvisioningRequest::create()
            return [
                'user_id' => auth()->id(),
                'organization_id' => config('serveravatar.organization_id'),
                'status' => 'pending',
                'expires_at' => now()->addDays(90),
                'provider_type' => $preparedPayload['provider_type'],
                'request_data' => $preparedPayload, // Store the entire prepared form data here
            ];
        } catch (\Exception $e) {
            // Log the error for debugging
            \Log::error('Provisioning form validation failed: ' . $e->getMessage());
            \Log::error('Form data: ' . json_encode($data));
            
            // Re-throw the exception so it's displayed to the user
            throw $e;
        }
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

    protected function afterCreate(): void
    {
        // After creating the record, dispatch the job and show progress modal
        ProvisioningJob::dispatch($this->getRecord())->onQueue(config('provisioning.queue.name'));
        
        // Show progress modal instead of immediate redirect
        $this->dispatch('showProvisioningProgress', [
            'recordId' => $this->getRecord()->id,
            'recordUrl' => $this->getResource()::getUrl('view', ['record' => $this->getRecord()])
        ]);
    }
}
