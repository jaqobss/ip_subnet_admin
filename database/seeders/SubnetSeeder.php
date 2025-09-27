<?php

namespace Database\Seeders;

use App\Models\Subnet;
use App\Models\IpAddress;
use Illuminate\Database\Seeder;

class SubnetSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        // Sample subnets for demonstration
        $subnets = [
            [
                'cidr' => '192.168.1.0/24',
                'expected_country' => 'US',
                'expected_region' => 'TX',
                'expected_city' => 'Dallas',
                'expected_postal_code' => '75201',
                'description' => 'Main office network',
                'is_active' => true,
            ],
            [
                'cidr' => '10.0.0.0/16',
                'expected_country' => 'US',
                'expected_region' => 'CA',
                'expected_city' => 'San Francisco',
                'expected_postal_code' => '94102',
                'description' => 'West coast data center',
                'is_active' => true,
            ],
            [
                'cidr' => '172.16.0.0/24',
                'expected_country' => 'GB',
                'expected_region' => 'ENG',
                'expected_city' => 'London',
                'expected_postal_code' => 'SW1A',
                'description' => 'London office network',
                'is_active' => true,
            ],
            [
                'cidr' => '203.0.113.0/24',
                'expected_country' => 'AU',
                'expected_region' => 'NSW',
                'expected_city' => 'Sydney',
                'expected_postal_code' => '2000',
                'description' => 'Sydney office network',
                'is_active' => true,
            ],
        ];

        foreach ($subnets as $subnetData) {
            $subnet = Subnet::create($subnetData);
            
            // Generate sample IP addresses for each subnet
            $this->generateSampleIps($subnet);
        }
    }

    /**
     * Generate sample IP addresses for a subnet
     */
    private function generateSampleIps(Subnet $subnet): void
    {
        [$network, $prefixLength] = explode('/', $subnet->cidr);
        $networkLong = ip2long($network);
        
        // Generate 10-20 sample IPs per subnet
        $sampleCount = rand(10, 20);
        
        for ($i = 1; $i <= $sampleCount; $i++) {
            $ipLong = $networkLong + $i;
            $ipAddress = long2ip($ipLong);
            
            if ($ipAddress && filter_var($ipAddress, FILTER_VALIDATE_IP)) {
                IpAddress::create([
                    'subnet_id' => $subnet->id,
                    'ip_address' => $ipAddress,
                    'is_monitored' => rand(0, 10) > 1, // 90% monitored
                ]);
            }
        }
    }
}
