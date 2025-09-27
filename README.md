# IP Subnet Admin

A comprehensive Laravel application for managing and monitoring IP subnet intelligence data. This system centralizes IP and subnet data from various sources, provides an administrative interface for viewing this data, and tracks changes over time to detect trends and anomalies.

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

## Installation

### 1. Clone the Repository

```bash
git clone <repository-url>
cd ip-subnet-admin
```

### 2. Install Dependencies

```bash
# Install PHP dependencies
composer install

# Install Node.js dependencies
npm install
```

### 3. Environment Configuration

```bash
# Copy environment file
cp .env.example .env

# Generate application key
php artisan key:generate
```

### 4. Database Setup

Configure your database connection in `.env`:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=ip_subnet_admin
DB_USERNAME=your_username
DB_PASSWORD=your_password
```

Run migrations and seed sample data:

```bash
# Run database migrations
php artisan migrate

# Seed sample data (optional)
php artisan db:seed
```

### 5. Build Frontend Assets

```bash
# Development build
npm run dev

# Production build
npm run build
```

### 6. Configure Data Sources

Update your `.env` file with data source configurations:

```env
# DB-IP Configuration
DB_IP_ENABLED=true
DB_IP_STORAGE_PATH="/path/to/storage/db-ip"

# IP-API Configuration
IP_API_ENABLED=true
IP_API_RATE_LIMIT=45

# DNSBL Configuration
DNSBL_ENABLED=true
DNSBL_RATE_LIMIT=10
```

### 7. Set Up Scheduled Tasks

Add the Laravel scheduler to your crontab:

```bash
* * * * * cd /path/to/your/project && php artisan schedule:run >> /dev/null 2>&1
```

## Usage

### Starting the Application

```bash
# Development server
php artisan serve
```

The application will be available at `http://localhost:8000`.

### Data Processing Commands

The application includes several Artisan commands for processing IP intelligence data:

#### DB-IP Data Processing
```bash
# Download and process DB-IP data
php artisan ip:process-dbip --download

# Process existing DB-IP file
php artisan ip:process-dbip

# Force processing even if file is recent
php artisan ip:process-dbip --force
```

#### IP-API Data Processing
```bash
# Process IP data using IP-API
php artisan ip:process-ipapi

# Process with custom batch size
php artisan ip:process-ipapi --batch=50
```

#### DNSBL Data Processing
```bash
# Check all DNSBL services
php artisan ip:process-dnsbl

# Check specific DNSBL service
php artisan ip:process-dnsbl --service=zen.spamhaus.org
```

### Managing Subnets

1. **Add Subnet**: Navigate to Subnets → Add Subnet
2. **Configure Location**: Set expected country, region, city, and postal code
3. **Enable Monitoring**: Mark subnet as active to include in data processing
4. **Generate IPs**: IP addresses are automatically generated based on CIDR notation

### Monitoring IP Addresses

1. **View All IPs**: Navigate to IP Addresses for a complete list
2. **Filter Results**: Use filters to find specific IPs or conditions
3. **Bulk Operations**: Select multiple IPs for batch monitoring updates
4. **Detailed Analysis**: Click on any IP for comprehensive intelligence data
5. **Historical Data**: View historical changes and trends

## Configuration

### Data Source Configuration

All data source settings are configured in `config/ip_intelligence.php` and can be overridden via environment variables.

#### DB-IP Settings
- `DB_IP_ENABLED`: Enable/disable DB-IP processing
- `DB_IP_URL_TEMPLATE`: URL template for downloading MMDB files
- `DB_IP_STORAGE_PATH`: Local storage path for MMDB files
- `DB_IP_RATE_LIMIT`: Processing rate limit (IPs per minute)

#### IP-API Settings
- `IP_API_ENABLED`: Enable/disable IP-API processing
- `IP_API_BASE_URL`: Base URL for IP-API service
- `IP_API_RATE_LIMIT`: API rate limit (requests per minute)
- `IP_API_BATCH_SIZE`: Number of IPs per batch request

#### DNSBL Settings
- `DNSBL_ENABLED`: Enable/disable DNSBL checking
- `DNSBL_RATE_LIMIT`: DNS query rate limit (queries per second)
- `DNSBL_TIMEOUT`: DNS query timeout in seconds

### Scheduled Tasks

The application automatically schedules the following tasks:

- **DB-IP Processing**: Daily at 2:00 AM
- **IP-API Processing**: Every 6 hours
- **DNSBL Checking**: Twice daily (6:00 AM and 6:00 PM)

## API Endpoints

### IP Address Search
```
GET /api/ip-addresses/search?q={query}
```

### IP Address JSON Data
```
GET /ip-addresses/{id}/json
```

### Dashboard Statistics
```
GET /dashboard/stats
```

### Chart Data
```
GET /dashboard/chart-data?type={type}
```

## Database Schema

### Core Tables

- **subnets**: Network subnet definitions and expected locations
- **ip_addresses**: Individual IP addresses within subnets
- **geolocation**: Historical geolocation data from various providers
- **ip_data**: IP intelligence data (ISP, ASN, security flags, etc.)
- **blacklist**: DNSBL status history for each IP address

### Relationships

- Subnets have many IP addresses
- IP addresses have many geolocation records (historical)
- IP addresses have many IP data records (historical)
- IP addresses have many blacklist records (historical)

## Security Considerations

1. **Rate Limiting**: All external API calls are rate-limited
2. **Data Validation**: Input validation on all forms and API endpoints
3. **CSRF Protection**: All forms include CSRF tokens
4. **SQL Injection Prevention**: Eloquent ORM prevents SQL injection
5. **XSS Protection**: Blade templating escapes output by default

## Performance Optimization

1. **Database Indexing**: Optimized indexes on frequently queried columns
2. **Chunked Processing**: Large datasets are processed in chunks
3. **Background Processing**: Data processing runs in background
4. **Caching**: Query results cached where appropriate
5. **Pagination**: Large result sets are paginated

## Troubleshooting

### Common Issues

1. **DB-IP Download Fails**
   - Check internet connectivity
   - Verify storage directory permissions
   - Check disk space

2. **IP-API Rate Limiting**
   - Reduce batch size or rate limit in configuration
   - Consider upgrading to IP-API Pro for higher limits

3. **DNSBL Queries Timeout**
   - Check DNS server configuration
   - Increase timeout values
   - Verify `dig` command is available

4. **Memory Issues During Processing**
   - Reduce chunk sizes in configuration
   - Increase PHP memory limit
   - Process smaller batches

### Logs

Application logs are stored in `storage/logs/laravel.log`. Data processing activities are logged with detailed information for troubleshooting.

## Contributing

1. Fork the repository
2. Create a feature branch
3. Make your changes
4. Add tests for new functionality
5. Submit a pull request

## License

This project is licensed under the MIT License. See the LICENSE file for details.

## Support

For support and questions:

1. Check the documentation
2. Review the logs for error messages
3. Search existing issues
4. Create a new issue with detailed information

## Changelog

### Version 1.0.0
- Initial release
- Basic subnet and IP management
- DB-IP, IP-API, and DNSBL integration
- Web interface with dashboard and detailed views
- Historical data tracking
- Scheduled data processing