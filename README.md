# IP Subnet Admin

Laravel application for managing and monitoring IP subnet intelligence data. This system centralizes IP and subnet data from various sources, provides an administrative interface for viewing this data, and tracks changes over time to detect trends and anomalies.

I built this tool as a micro service for a larger project, which requires IP management, and preventing any malicious activity, 
and early catch any suspicious users.

## Features

### Core Functionality
- **Subnet Management**: Define network subnets with expected geographic locations
- **IP Address Monitoring**: Track individual IP addresses within subnets
- **Multi-Source Data Integration**: Aggregate data from DB-IP, IP-API, and DNSBL services
- **Historical Tracking**: Maintain complete history of all collected data
- **Geographic Analysis**: Compare expected vs. reported locations
- **Security Intelligence**: Track VPN, proxy, datacenter, and threat indicators
- **Blacklist Monitoring**: Check IP addresses against multiple DNSBL services

### Data Sources
- **DB-IP**: Geolocation data from MaxMind-compatible MMDB files
- **IP-API**: Comprehensive IP intelligence including ISP, ASN, and security flags
- **DNSBL Services**: Blacklist status from multiple DNS-based blacklist providers

### Admin Interface
- **Dashboard**: Overview statistics and recent activity
- **Subnet Views**: List and detailed views with statistics
- **IP Address Views**: Individual IP analysis and historical data
- **Filtering & Search**: Advanced filtering and search capabilities
- **Bulk Operations**: Batch updates for monitoring status

## Requirements

- PHP 8.0 or higher
- Composer
- Node.js and npm
- MySQL 5.7+ or MariaDB 10.3+
- Laravel 9.x
- `dig` command-line tool (for DNSBL queries)