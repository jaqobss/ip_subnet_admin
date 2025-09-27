<?php

namespace App\Console\Commands;

use App\Models\IpAddress;
use App\Models\Blacklist;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;

class ProcessDnsblData extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ip:process-dnsbl 
                            {--chunk=50 : Number of IPs to process per chunk}
                            {--service= : Process only specific DNSBL service}
                            {--concurrent=5 : Number of concurrent DNS queries}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Process IP blacklist status using DNSBL services';

    private $config;
    private $dnsblServices;

    public function __construct()
    {
        parent::__construct();
        $this->config = config('ip_intelligence.dnsbl');
        $this->dnsblServices = $this->config['services'];
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        if (!$this->config['enabled']) {
            $this->error('DNSBL processing is disabled in configuration');
            return 1;
        }

        $this->info('Starting DNSBL data processing...');

        try {
            $chunkSize = (int) $this->option('chunk');
            $specificService = $this->option('service');
            
            // Filter services if specific service requested
            $servicesToCheck = $specificService 
                ? [$specificService] 
                : $this->dnsblServices;

            if ($specificService && !in_array($specificService, $this->dnsblServices)) {
                $this->error("Service '{$specificService}' not found in configuration");
                return 1;
            }

            // Get all monitored IP addresses
            $totalIps = IpAddress::where('is_monitored', true)->count();
            $totalChecks = $totalIps * count($servicesToCheck);
            
            $this->info("Processing {$totalIps} IP addresses against " . count($servicesToCheck) . " DNSBL services...");
            $this->info("Total checks to perform: {$totalChecks}");

            $processed = 0;
            $errors = 0;
            $listed = 0;

            $progressBar = $this->output->createProgressBar($totalChecks);
            $progressBar->start();

            IpAddress::where('is_monitored', true)
                ->chunk($chunkSize, function ($ipAddresses) use ($servicesToCheck, &$processed, &$errors, &$listed, $progressBar) {
                    foreach ($ipAddresses as $ipAddress) {
                        foreach ($servicesToCheck as $service) {
                            try {
                                $result = $this->checkDnsbl($ipAddress->ip_address, $service);
                                $this->storeBlacklistData($ipAddress, $service, $result);
                                
                                if ($result['is_listed']) {
                                    $listed++;
                                }
                                
                                $processed++;
                            } catch (\Exception $e) {
                                $errors++;
                                Log::warning('Error checking DNSBL', [
                                    'ip' => $ipAddress->ip_address,
                                    'service' => $service,
                                    'error' => $e->getMessage()
                                ]);
                            }
                            
                            $progressBar->advance();
                            
                            // Rate limiting
                            usleep(1000000 / $this->config['rate_limit']); // Convert rate limit to microseconds
                        }
                        
                        // Update last_updated timestamp
                        $ipAddress->update(['last_updated' => now()]);
                    }
                });

            $progressBar->finish();
            $this->line('');

            $this->info("Processing completed: {$processed} checks performed, {$listed} listings found, {$errors} errors");
            
            if ($errors > 0) {
                $this->warn("There were {$errors} errors during processing. Check the logs for details.");
            }

            return 0;

        } catch (\Exception $e) {
            $this->error('Error processing DNSBL data: ' . $e->getMessage());
            Log::error('DNSBL processing error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return 1;
        }
    }

    /**
     * Check if an IP is listed on a DNSBL service
     */
    private function checkDnsbl(string $ipAddress, string $service): array
    {
        $result = [
            'is_listed' => false,
            'listing_reason' => null,
            'response_code' => null,
        ];

        try {
            // Reverse the IP address for DNS query
            $reversedIp = $this->reverseIp($ipAddress);
            $queryHost = $reversedIp . '.' . $service;

            // Perform DNS lookup
            $dnsResult = $this->performDnsLookup($queryHost);
            
            if ($dnsResult['found']) {
                $result['is_listed'] = true;
                $result['response_code'] = $dnsResult['ip'];
                $result['listing_reason'] = $this->getListingReason($service, $dnsResult['ip']);
            }

        } catch (\Exception $e) {
            Log::debug('DNSBL check failed', [
                'ip' => $ipAddress,
                'service' => $service,
                'error' => $e->getMessage()
            ]);
            // Not listed if DNS query fails (could be network issue or IP not listed)
        }

        return $result;
    }

    /**
     * Reverse IP address for DNSBL query
     */
    private function reverseIp(string $ipAddress): string
    {
        if (filter_var($ipAddress, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            // IPv4: reverse octets
            $octets = explode('.', $ipAddress);
            return implode('.', array_reverse($octets));
        } elseif (filter_var($ipAddress, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            // IPv6: convert to nibble format and reverse
            $addr = inet_pton($ipAddress);
            $unpack = unpack('H*hex', $addr);
            $hex = $unpack['hex'];
            return implode('.', array_reverse(str_split($hex)));
        }

        throw new \InvalidArgumentException('Invalid IP address format');
    }

    /**
     * Perform DNS lookup using system tools
     */
    private function performDnsLookup(string $host): array
    {
        $result = ['found' => false, 'ip' => null];

        try {
            // Use dig command for DNS lookup with timeout
            $process = new Process(['dig', '+short', '+time=2', '+tries=1', $host]);
            $process->setTimeout($this->config['timeout']);
            $process->run();

            if ($process->isSuccessful()) {
                $output = trim($process->getOutput());
                if (!empty($output) && filter_var($output, FILTER_VALIDATE_IP)) {
                    $result['found'] = true;
                    $result['ip'] = $output;
                }
            }

        } catch (\Exception $e) {
            // Fallback to PHP's gethostbyname if dig fails
            try {
                $ip = gethostbyname($host);
                if ($ip !== $host && filter_var($ip, FILTER_VALIDATE_IP)) {
                    $result['found'] = true;
                    $result['ip'] = $ip;
                }
            } catch (\Exception $fallbackError) {
                Log::debug('DNS lookup failed', [
                    'host' => $host,
                    'dig_error' => $e->getMessage(),
                    'fallback_error' => $fallbackError->getMessage()
                ]);
            }
        }

        return $result;
    }

    /**
     * Get listing reason based on DNSBL service and response code
     */
    private function getListingReason(string $service, string $responseCode): ?string
    {
        // Map common DNSBL response codes to reasons
        $reasonMaps = [
            'zen.spamhaus.org' => [
                '127.0.0.2' => 'SBL - Spammer',
                '127.0.0.3' => 'SBL - Spammer',
                '127.0.0.4' => 'CSS - Compromised',
                '127.0.0.9' => 'SBL - Spammer',
                '127.0.0.10' => 'PBL - Policy Block',
                '127.0.0.11' => 'CSS - Compromised',
            ],
            'sbl.spamhaus.org' => [
                '127.0.0.2' => 'Spam source',
                '127.0.0.3' => 'Spam source',
            ],
            'bl.spamcop.net' => [
                '127.0.0.2' => 'Spam source reported',
            ],
            'dnsbl.sorbs.net' => [
                '127.0.0.2' => 'Open HTTP proxy',
                '127.0.0.3' => 'Open SOCKS proxy',
                '127.0.0.5' => 'Open SMTP relay',
                '127.0.0.6' => 'Spam source',
                '127.0.0.7' => 'Web server compromised',
                '127.0.0.8' => 'Exploits block',
                '127.0.0.9' => 'Netblock of spam source',
                '127.0.0.10' => 'Zombie/botnet',
                '127.0.0.11' => 'Bad configuration',
                '127.0.0.12' => 'Open DNS resolver',
                '127.0.0.14' => 'Nomail query',
            ],
        ];

        if (isset($reasonMaps[$service][$responseCode])) {
            return $reasonMaps[$service][$responseCode];
        }

        // Generic reason based on service type
        if (strpos($service, 'spamhaus') !== false) {
            return 'Listed by Spamhaus';
        } elseif (strpos($service, 'spamcop') !== false) {
            return 'Reported as spam source';
        } elseif (strpos($service, 'sorbs') !== false) {
            return 'Listed by SORBS';
        } elseif (strpos($service, 'barracuda') !== false) {
            return 'Listed by Barracuda';
        }

        return "Listed on {$service}";
    }

    /**
     * Store blacklist data for an IP address
     */
    private function storeBlacklistData(IpAddress $ipAddress, string $service, array $result): void
    {
        $blacklistData = [
            'ip_address_id' => $ipAddress->id,
            'dnsbl_service' => $service,
            'is_listed' => $result['is_listed'],
            'listing_reason' => $result['listing_reason'],
            'last_checked_at' => now(),
        ];

        // Set first_listed_at if this is the first time we see this IP listed
        if ($result['is_listed']) {
            $existingListing = Blacklist::where('ip_address_id', $ipAddress->id)
                ->where('dnsbl_service', $service)
                ->where('is_listed', true)
                ->latest()
                ->first();

            if (!$existingListing) {
                $blacklistData['first_listed_at'] = now();
            } else {
                $blacklistData['first_listed_at'] = $existingListing->first_listed_at;
            }
        }

        Blacklist::create($blacklistData);
    }

    /**
     * Test a single IP against all DNSBL services
     */
    public function testIp(string $ipAddress): array
    {
        $results = [];
        
        foreach ($this->dnsblServices as $service) {
            try {
                $result = $this->checkDnsbl($ipAddress, $service);
                $results[$service] = $result;
            } catch (\Exception $e) {
                $results[$service] = [
                    'error' => $e->getMessage(),
                    'is_listed' => false,
                ];
            }
        }

        return $results;
    }
}
