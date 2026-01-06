<?php

namespace App\Services;

use App\Models\ProvisionedServer;
use Illuminate\Support\Facades\Log;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SSH2;

class SshClientService
{
    /**
     * Execute a single command on the server.
     *
     * @param ProvisionedServer $server
     * @param string $command
     * @param int $timeout
     * @return array
     */
    public function executeCommand(ProvisionedServer $server, string $command, int $timeout = 30): array
    {
        try {
            // Get the SSH key
            $sshKey = $server->sshKey;
            if (!$sshKey) {
                return [
                    'output' => '',
                    'exit_status' => -1,
                    'error' => 'No SSH key found for this server'
                ];
            }

            // Initialize SSH connection
            $ssh = new SSH2($server->ip_address);
            
            // Load private key
            $privateKey = PublicKeyLoader::load($sshKey->private_key);
            
            // Connect and authenticate
            if (!$ssh->login('root', $privateKey)) {
                return [
                    'output' => '',
                    'exit_status' => -1,
                    'error' => 'Authentication failed'
                ];
            }

            // Set timeout
            $ssh->setTimeout($timeout);

            // Execute command
            $output = $ssh->exec($command);
            $exitStatus = $ssh->getExitStatus();

            // Log the command execution
            Log::info("SSH command executed", [
                'server_id' => $server->id,
                'server_name' => $server->name,
                'command' => $command,
                'exit_status' => $exitStatus,
                'output_length' => strlen($output)
            ]);

            return [
                'output' => $output,
                'exit_status' => $exitStatus,
                'error' => null
            ];

        } catch (\Exception $e) {
            Log::error("SSH command failed", [
                'server_id' => $server->id,
                'server_name' => $server->name,
                'command' => $command,
                'error' => $e->getMessage()
            ]);

            return [
                'output' => '',
                'exit_status' => -1,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * Execute multiple commands on the server.
     *
     * @param ProvisionedServer $server
     * @param array $commands
     * @param int $timeout
     * @return array
     */
    public function runCommands(ProvisionedServer $server, array $commands, int $timeout = 30): array
    {
        $results = [];
        
        foreach ($commands as $command) {
            $result = $this->executeCommand($server, $command, $timeout);
            $results[] = [
                'command' => $command,
                'output' => $result['output'],
                'exit_status' => $result['exit_status'],
                'error' => $result['error']
            ];
        }

        return $results;
    }

    /**
     * Test SSH connection to the server.
     *
     * @param ProvisionedServer $server
     * @param int $timeout
     * @return array
     */
    public function testConnection(ProvisionedServer $server, int $timeout = 10): array
    {
        try {
            // Get the SSH key
            $sshKey = $server->sshKey;
            if (!$sshKey) {
                return [
                    'connected' => false,
                    'error' => 'No SSH key found for this server',
                    'message' => 'Please ensure the server has been provisioned with SSH keys'
                ];
            }

            // Initialize SSH connection
            $ssh = new SSH2($server->ip_address);
            
            // Load private key
            $privateKey = PublicKeyLoader::load($sshKey->private_key);
            
            // Connect and authenticate
            if (!$ssh->login('root', $privateKey)) {
                return [
                    'connected' => false,
                    'error' => 'Authentication failed',
                    'message' => 'Failed to authenticate with the server'
                ];
            }

            // Set timeout
            $ssh->setTimeout($timeout);

            // Test with a simple command
            $output = $ssh->exec('echo "SSH connection successful"');
            $exitStatus = $ssh->getExitStatus();

            if ($exitStatus === 0) {
                return [
                    'connected' => true,
                    'error' => null,
                    'message' => 'Server is reachable via SSH'
                ];
            } else {
                return [
                    'connected' => false,
                    'error' => 'Command execution failed',
                    'message' => 'Server responded but command execution failed'
                ];
            }

        } catch (\Exception $e) {
            return [
                'connected' => false,
                'error' => $e->getMessage(),
                'message' => 'Connection failed: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Get comprehensive server details.
     *
     * @param ProvisionedServer $server
     * @param int $timeout
     * @return array
     */
    public function getServerDetails(ProvisionedServer $server, int $timeout = 30): array
    {
        $details = [
            'memory' => null,
            'disk' => null,
            'cpu' => null,
            'system' => null,
            'network' => null,
            'error' => null
        ];

        try {
            // Memory information
            $memoryResult = $this->executeCommand($server, 'free -h', $timeout);
            if ($memoryResult['exit_status'] === 0) {
                try {
                    $details['memory'] = $this->parseMemoryInfo($memoryResult['output']);
                    Log::debug("Memory parsing successful", [
                        'server_id' => $server->id,
                        'output' => $memoryResult['output'],
                        'parsed' => $details['memory']
                    ]);
                } catch (\Exception $e) {
                    Log::error("Memory parsing failed", [
                        'server_id' => $server->id,
                        'error' => $e->getMessage(),
                        'output' => $memoryResult['output']
                    ]);
                    $details['error'] = 'Memory parsing failed: ' . $e->getMessage();
                }
            }

            // Disk information
            $diskResult = $this->executeCommand($server, 'df -h --total', $timeout);
            if ($diskResult['exit_status'] === 0) {
                try {
                    $details['disk'] = $this->parseDiskInfo($diskResult['output']);
                    Log::debug("Disk parsing successful", [
                        'server_id' => $server->id,
                        'output' => $diskResult['output'],
                        'parsed' => $details['disk']
                    ]);
                } catch (\Exception $e) {
                    Log::error("Disk parsing failed", [
                        'server_id' => $server->id,
                        'error' => $e->getMessage(),
                        'output' => $diskResult['output']
                    ]);
                    $details['error'] = 'Disk parsing failed: ' . $e->getMessage();
                }
            }

            // CPU information
            $cpuResult = $this->executeCommand($server, 'nproc && grep "model name" /proc/cpuinfo | head -1', $timeout);
            if ($cpuResult['exit_status'] === 0) {
                try {
                    $details['cpu'] = $this->parseCpuInfo($cpuResult['output']);
                    Log::debug("CPU parsing successful", [
                        'server_id' => $server->id,
                        'output' => $cpuResult['output'],
                        'parsed' => $details['cpu']
                    ]);
                } catch (\Exception $e) {
                    Log::error("CPU parsing failed", [
                        'server_id' => $server->id,
                        'error' => $e->getMessage(),
                        'output' => $cpuResult['output']
                    ]);
                    $details['error'] = 'CPU parsing failed: ' . $e->getMessage();
                }
            }

            // System information
            $systemResult = $this->executeCommand($server, 'uname -a', $timeout);
            if ($systemResult['exit_status'] === 0) {
                try {
                    $details['system'] = $this->parseSystemInfo($systemResult['output']);
                    Log::debug("System parsing successful", [
                        'server_id' => $server->id,
                        'output' => $systemResult['output'],
                        'parsed' => $details['system']
                    ]);
                } catch (\Exception $e) {
                    Log::error("System parsing failed", [
                        'server_id' => $server->id,
                        'error' => $e->getMessage(),
                        'output' => $systemResult['output']
                    ]);
                    $details['error'] = 'System parsing failed: ' . $e->getMessage();
                }
            }

            // Network information
            $networkResult = $this->executeCommand($server, 'ip route | grep default', $timeout);
            if ($networkResult['exit_status'] === 0) {
                try {
                    $details['network'] = $this->parseNetworkInfo($networkResult['output']);
                    Log::debug("Network parsing successful", [
                        'server_id' => $server->id,
                        'output' => $networkResult['output'],
                        'parsed' => $details['network']
                    ]);
                } catch (\Exception $e) {
                    Log::error("Network parsing failed", [
                        'server_id' => $server->id,
                        'error' => $e->getMessage(),
                        'output' => $networkResult['output']
                    ]);
                    $details['error'] = 'Network parsing failed: ' . $e->getMessage();
                }
            }

        } catch (\Exception $e) {
            $details['error'] = $e->getMessage();
        }

        return $details;
    }

    /**
     * Parse memory information from free command output.
     */
    private function parseMemoryInfo(string $output): array
    {
        $lines = explode("\n", $output);
        $memory = ['total' => 'N/A', 'used' => 'N/A', 'available' => 'N/A'];

        foreach ($lines as $line) {
            // Try to match the memory line
            if (preg_match('/^Mem:\s+(\S+)\s+(\S+)\s+(\S+)\s+(\S+)\s+(\S+)\s+(\S+)/', $line, $matches)) {
                // Check if we have enough matches
                if (count($matches) >= 7) {
                    $memory = [
                        'total' => $matches[1],
                        'used' => $matches[2],
                        'available' => $matches[6] // Available is typically the 6th match (buffer/cache is 5th)
                    ];
                } elseif (count($matches) >= 3) {
                    // Fallback for different formats
                    $memory = [
                        'total' => $matches[1],
                        'used' => $matches[2],
                        'available' => 'N/A'
                    ];
                }
                break;
            }
        }

        return $memory;
    }

    /**
     * Parse disk information from df command output.
     */
    private function parseDiskInfo(string $output): array
    {
        $lines = explode("\n", $output);
        $disk = ['total' => '', 'used' => '', 'available' => ''];

        foreach ($lines as $line) {
            // Match "total" with optional leading spaces
            if (preg_match('/^\s*total\s+(\S+)\s+(\S+)\s+(\S+)\s+(\S+)\s+(\S+)\s*$/', $line, $matches)) {
                $disk = [
                    'total' => $matches[1],
                    'used' => $matches[2],
                    'available' => $matches[3]
                ];
                break;
            }
        }

        return $disk;
    }

    /**
     * Parse CPU information from nproc and cpuinfo output.
     */
    private function parseCpuInfo(string $output): array
    {
        $lines = explode("\n", $output);
        $cpu = ['cores' => '', 'model' => ''];
        
        foreach ($lines as $line) {
            if (is_numeric(trim($line))) {
                $cpu['cores'] = trim($line);
            } elseif (preg_match('/model name\s+:\s+(.+)/', $line, $matches)) {
                $cpu['model'] = trim($matches[1]);
            }
        }
        
        return $cpu;
    }

    /**
     * Parse system information from uname output.
     */
    private function parseSystemInfo(string $output): array
    {
        $parts = explode(' ', trim($output));
        return [
            'kernel' => $parts[0] ?? '',
            'hostname' => $parts[1] ?? '',
            'version' => $parts[2] ?? '',
            'os' => $parts[3] ?? '',
            'architecture' => $parts[11] ?? ''
        ];
    }

    /**
     * Parse network information from ip route output.
     */
    private function parseNetworkInfo(string $output): array
    {
        $lines = explode("\n", $output);
        $network = ['gateway' => '', 'interface' => ''];
        
        foreach ($lines as $line) {
            if (preg_match('/default via (\S+) dev (\S+)/', $line, $matches)) {
                $network = [
                    'gateway' => $matches[1],
                    'interface' => $matches[2]
                ];
                break;
            }
        }
        
        return $network;
    }

    /**
     * Get predefined diagnostic commands.
     *
     * @return array
     */
    public function getDiagnosticCommands(): array
    {
        return [
            'disk_usage' => 'df -h',
            'memory_usage' => 'free -m',
            'processes' => 'ps aux --sort=-%mem | head',
            'nginx_status' => 'systemctl status nginx',
            'uptime' => 'uptime',
            'nginx_version' => 'nginx -v',
            'php_version' => 'php -v',
            'mysql_status' => 'systemctl status mysql',
            'apache_status' => 'systemctl status apache2',
            'node_version' => 'node -v',
            'npm_version' => 'npm -v',
            'git_version' => 'git --version',
            'composer_version' => 'composer --version',
            'nginx_config_test' => 'nginx -t',
            'apache_config_test' => 'apache2ctl configtest',
            'system_info' => 'uname -a && cat /etc/os-release',
            'network_info' => 'ip addr show',
            'disk_io' => 'iostat -x 1 1',
            'top_processes' => 'top -bn1 | head -20',
            'nginx_logs' => 'tail -n 50 /var/log/nginx/error.log',
            'php_logs' => 'tail -n 50 /var/log/php8.2-fpm.log',
        ];
    }
}
