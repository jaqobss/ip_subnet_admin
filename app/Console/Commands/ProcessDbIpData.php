<?php

namespace App\Console\Commands;

use App\Models\IpAddress;
use App\Models\Geolocation;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use MaxMind\Db\Reader;
use GuzzleHttp\Client;
use Carbon\Carbon;

class ProcessDbIpData extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ip:process-dbip 
                            {--download : Download the latest DB-IP file}
                            {--force : Force processing even if file is recent}
                            {--chunk=100 : Number of IPs to process per chunk}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Process IP geolocation data using DB-IP database';

    private $config;
    private $storagePath;
    private $currentFile;

    public function __construct()
    {
        parent::__construct();
        $this->config = config('ip_intelligence.db_ip');
        $this->storagePath = $this->config['storage_path'];
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        if (!$this->config['enabled']) {
            $this->error('DB-IP processing is disabled in configuration');
            return 1;
        }

        $this->info('Starting DB-IP data processing...');

        try {
            // Ensure storage directory exists
            if (!file_exists($this->storagePath)) {
                mkdir($this->storagePath, 0755, true);
            }

            // Download file if requested or if no current file exists
            if ($this->option('download') || !$this->getCurrentFile()) {
                if (!$this->downloadDbIpFile()) {
                    return 1;
                }
            }

            // Process the data
            if (!$this->processIpData()) {
                return 1;
            }

            $this->info('DB-IP data processing completed successfully');
            return 0;

        } catch (\Exception $e) {
            $this->error('Error processing DB-IP data: ' . $e->getMessage());
            Log::error('DB-IP processing error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return 1;
        }
    }

    /**
     * Download the latest DB-IP file
     */
    private function downloadDbIpFile(): bool
    {
        $this->info('Downloading DB-IP file...');

        $now = Carbon::now();
        $url = str_replace(
            ['{year}', '{month}'],
            [$now->format('Y'), $now->format('m')],
            $this->config['url_template']
        );

        $filename = basename(parse_url($url, PHP_URL_PATH));
        $filepath = $this->storagePath . '/' . $filename;
        $extractedPath = str_replace('.gz', '', $filepath);

        try {
            // Check if file already exists and is recent
            if (file_exists($extractedPath) && !$this->option('force')) {
                $fileAge = time() - filemtime($extractedPath);
                if ($fileAge < 86400) { // Less than 24 hours old
                    $this->info('Recent DB-IP file already exists, skipping download');
                    $this->currentFile = $extractedPath;
                    return true;
                }
            }

            $client = new Client(['timeout' => 300]);
            
            $this->info("Downloading from: {$url}");
            $response = $client->get($url, [
                'sink' => $filepath,
                'progress' => function ($downloadTotal, $downloadedBytes) {
                    if ($downloadTotal > 0) {
                        $percent = round(($downloadedBytes / $downloadTotal) * 100, 1);
                        $this->output->write("\rDownload progress: {$percent}%");
                    }
                }
            ]);

            $this->line(''); // New line after progress

            if ($response->getStatusCode() !== 200) {
                $this->error('Failed to download DB-IP file: HTTP ' . $response->getStatusCode());
                return false;
            }

            // Extract the gzipped file
            $this->info('Extracting compressed file...');
            $gz = gzopen($filepath, 'rb');
            $out = fopen($extractedPath, 'wb');

            if (!$gz || !$out) {
                $this->error('Failed to open files for extraction');
                return false;
            }

            while (!gzeof($gz)) {
                fwrite($out, gzread($gz, 4096));
            }

            gzclose($gz);
            fclose($out);

            // Remove the compressed file to save space
            unlink($filepath);

            $this->currentFile = $extractedPath;
            $this->info('DB-IP file downloaded and extracted successfully');
            return true;

        } catch (\Exception $e) {
            $this->error('Error downloading DB-IP file: ' . $e->getMessage());
            Log::error('DB-IP download error', ['error' => $e->getMessage()]);
            return false;
        }
    }

    /**
     * Get the current DB-IP file path
     */
    private function getCurrentFile(): ?string
    {
        if ($this->currentFile) {
            return $this->currentFile;
        }

        $files = glob($this->storagePath . '/dbip-city-lite-*.mmdb');
        if (empty($files)) {
            return null;
        }

        // Get the most recent file
        usort($files, function ($a, $b) {
            return filemtime($b) - filemtime($a);
        });

        $this->currentFile = $files[0];
        return $this->currentFile;
    }

    /**
     * Process IP data using the DB-IP database
     */
    private function processIpData(): bool
    {
        $dbFile = $this->getCurrentFile();
        if (!$dbFile || !file_exists($dbFile)) {
            $this->error('No DB-IP file found. Use --download option to download it.');
            return false;
        }

        $this->info("Using DB-IP file: {$dbFile}");

        try {
            $reader = new Reader($dbFile);
            $chunkSize = (int) $this->option('chunk');
            $processed = 0;
            $errors = 0;

            // Get all monitored IP addresses
            $totalIps = IpAddress::where('is_monitored', true)->count();
            $this->info("Processing {$totalIps} IP addresses...");

            $progressBar = $this->output->createProgressBar($totalIps);
            $progressBar->start();

            IpAddress::where('is_monitored', true)
                ->chunk($chunkSize, function ($ipAddresses) use ($reader, &$processed, &$errors, $progressBar) {
                    foreach ($ipAddresses as $ipAddress) {
                        try {
                            $data = $reader->get($ipAddress->ip_address);
                            
                            if ($data) {
                                $this->storeGeolocationData($ipAddress, $data);
                                $processed++;
                            }

                            // Update last_updated timestamp
                            $ipAddress->update(['last_updated' => now()]);

                        } catch (\Exception $e) {
                            $errors++;
                            Log::warning('Error processing IP with DB-IP', [
                                'ip' => $ipAddress->ip_address,
                                'error' => $e->getMessage()
                            ]);
                        }

                        $progressBar->advance();
                    }
                });

            $progressBar->finish();
            $this->line('');

            $reader->close();

            $this->info("Processing completed: {$processed} IPs processed, {$errors} errors");
            
            if ($errors > 0) {
                $this->warn("There were {$errors} errors during processing. Check the logs for details.");
            }

            return true;

        } catch (\Exception $e) {
            $this->error('Error reading DB-IP database: ' . $e->getMessage());
            Log::error('DB-IP reader error', ['error' => $e->getMessage()]);
            return false;
        }
    }

    /**
     * Store geolocation data for an IP address
     */
    private function storeGeolocationData(IpAddress $ipAddress, array $data): void
    {
        $geolocationData = [
            'ip_address_id' => $ipAddress->id,
            'provider' => 'DB-IP',
            'country' => $data['country']['iso_code'] ?? null,
            'region' => isset($data['subdivisions'][0]['iso_code']) 
                ? ($data['country']['iso_code'] ?? '') . '-' . $data['subdivisions'][0]['iso_code']
                : null,
            'city' => $data['city']['names']['en'] ?? null,
            'postal_code' => $data['postal']['code'] ?? null,
            'latitude' => $data['location']['latitude'] ?? null,
            'longitude' => $data['location']['longitude'] ?? null,
            'timezone' => $data['location']['time_zone'] ?? null,
        ];

        // Remove null values
        $geolocationData = array_filter($geolocationData, function ($value) {
            return !is_null($value);
        });

        Geolocation::create($geolocationData);
    }
}
