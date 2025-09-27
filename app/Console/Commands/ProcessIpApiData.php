<?php

namespace App\Console\Commands;

use App\Models\IpAddress;
use App\Models\Geolocation;
use App\Models\IpData;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use GuzzleHttp\Client;
use GuzzleHttp\Pool;
use GuzzleHttp\Psr7\Request;

class ProcessIpApiData extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ip:process-ipapi 
                            {--chunk=50 : Number of IPs to process per chunk}
                            {--batch=100 : Number of IPs per batch request}
                            {--delay=1 : Delay between requests in seconds}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Process IP data using IP-API service';

    private $config;
    private $client;

    public function __construct()
    {
        parent::__construct();
        $this->config = config('ip_intelligence.ip_api');
        $this->client = new Client([
            'timeout' => $this->config['timeout'],
            'headers' => [
                'User-Agent' => 'IP-Subnet-Admin/1.0',
                'Accept' => 'application/json',
            ]
        ]);
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        if (!$this->config['enabled']) {
            $this->error('IP-API processing is disabled in configuration');
            return 1;
        }

        $this->info('Starting IP-API data processing...');

        try {
            $chunkSize = (int) $this->option('chunk');
            $batchSize = (int) $this->option('batch');
            $delay = (int) $this->option('delay');

            // Get all monitored IP addresses
            $totalIps = IpAddress::where('is_monitored', true)->count();
            $this->info("Processing {$totalIps} IP addresses...");

            $processed = 0;
            $errors = 0;

            $progressBar = $this->output->createProgressBar($totalIps);
            $progressBar->start();

            IpAddress::where('is_monitored', true)
                ->chunk($chunkSize, function ($ipAddresses) use ($batchSize, $delay, &$processed, &$errors, $progressBar) {
                    // Process IPs in batches
                    $ipChunks = $ipAddresses->chunk($batchSize);
                    
                    foreach ($ipChunks as $ipChunk) {
                        $result = $this->processBatch($ipChunk->toArray());
                        $processed += $result['processed'];
                        $errors += $result['errors'];
                        
                        $progressBar->advance($ipChunk->count());
                        
                        // Rate limiting delay
                        if ($delay > 0) {
                            sleep($delay);
                        }
                    }
                });

            $progressBar->finish();
            $this->line('');

            $this->info("Processing completed: {$processed} IPs processed, {$errors} errors");
            
            if ($errors > 0) {
                $this->warn("There were {$errors} errors during processing. Check the logs for details.");
            }

            return 0;

        } catch (\Exception $e) {
            $this->error('Error processing IP-API data: ' . $e->getMessage());
            Log::error('IP-API processing error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return 1;
        }
    }

    /**
     * Process a batch of IP addresses
     */
    private function processBatch(array $ipAddresses): array
    {
        $processed = 0;
        $errors = 0;

        try {
            // Prepare batch request
            $ips = array_map(function ($ip) {
                return $ip['ip_address'];
            }, $ipAddresses);

            $url = $this->config['base_url'] . '/batch';
            $fields = implode(',', $this->config['fields']);

            $response = $this->client->post($url, [
                'json' => $ips,
                'query' => [
                    'fields' => $fields,
                    'lang' => 'en',
                ]
            ]);

            $data = json_decode($response->getBody(), true);

            if (!is_array($data)) {
                throw new \Exception('Invalid response format from IP-API');
            }

            // Process each IP result
            foreach ($data as $index => $result) {
                if (!isset($ipAddresses[$index])) {
                    continue;
                }

                $ipAddress = $ipAddresses[$index];
                
                try {
                    if (isset($result['status']) && $result['status'] === 'success') {
                        $this->storeIpApiData($ipAddress, $result);
                        $processed++;
                    } else {
                        Log::warning('IP-API returned error for IP', [
                            'ip' => $ipAddress['ip_address'],
                            'error' => $result['message'] ?? 'Unknown error'
                        ]);
                        $errors++;
                    }

                    // Update last_updated timestamp
                    IpAddress::where('id', $ipAddress['id'])
                        ->update(['last_updated' => now()]);

                } catch (\Exception $e) {
                    $errors++;
                    Log::error('Error storing IP-API data', [
                        'ip' => $ipAddress['ip_address'],
                        'error' => $e->getMessage()
                    ]);
                }
            }

        } catch (\Exception $e) {
            $errors += count($ipAddresses);
            Log::error('Error processing IP-API batch', [
                'error' => $e->getMessage(),
                'ip_count' => count($ipAddresses)
            ]);
        }

        return ['processed' => $processed, 'errors' => $errors];
    }

    /**
     * Store IP-API data for an IP address
     */
    private function storeIpApiData(array $ipAddress, array $data): void
    {
        // Store geolocation data
        $geolocationData = [
            'ip_address_id' => $ipAddress['id'],
            'provider' => 'IP-API',
            'country' => $data['countryCode'] ?? null,
            'region' => isset($data['countryCode'], $data['region']) 
                ? $data['countryCode'] . '-' . $data['region'] 
                : null,
            'city' => $data['city'] ?? null,
            'postal_code' => $data['zip'] ?? null,
            'latitude' => $data['lat'] ?? null,
            'longitude' => $data['lon'] ?? null,
            'timezone' => $data['timezone'] ?? null,
        ];

        // Remove null values
        $geolocationData = array_filter($geolocationData, function ($value) {
            return !is_null($value);
        });

        if (!empty($geolocationData)) {
            Geolocation::create($geolocationData);
        }

        // Store IP data
        $ipData = [
            'ip_address_id' => $ipAddress['id'],
            'provider' => 'IP-API',
            'company' => $data['org'] ?? null,
            'isp' => $data['isp'] ?? null,
            'asn' => isset($data['as']) ? $this->extractAsn($data['as']) : null,
            'hostname' => $data['reverse'] ?? null,
            'is_proxy' => isset($data['proxy']) ? (bool) $data['proxy'] : null,
            'is_datacenter' => isset($data['hosting']) ? (bool) $data['hosting'] : null,
            'is_vpn' => null, // IP-API doesn't provide VPN detection in free tier
            'is_bot' => null,
            'is_tor' => null,
            'is_abuser' => null,
            'is_robot' => null,
            'is_threat' => null,
        ];

        // Remove null values
        $ipData = array_filter($ipData, function ($value) {
            return !is_null($value);
        });

        if (!empty($ipData)) {
            IpData::create($ipData);
        }
    }

    /**
     * Extract ASN number from AS string
     */
    private function extractAsn(string $asString): ?string
    {
        if (preg_match('/^AS(\d+)/', $asString, $matches)) {
            return $matches[1];
        }
        return null;
    }

    /**
     * Process single IP (for testing or manual processing)
     */
    public function processSingleIp(string $ipAddress): array
    {
        try {
            $fields = implode(',', $this->config['fields']);
            $url = $this->config['base_url'] . '/' . $ipAddress;

            $response = $this->client->get($url, [
                'query' => [
                    'fields' => $fields,
                    'lang' => 'en',
                ]
            ]);

            $data = json_decode($response->getBody(), true);

            if (isset($data['status']) && $data['status'] === 'success') {
                return $data;
            } else {
                throw new \Exception($data['message'] ?? 'Unknown error from IP-API');
            }

        } catch (\Exception $e) {
            Log::error('Error processing single IP with IP-API', [
                'ip' => $ipAddress,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }
}
