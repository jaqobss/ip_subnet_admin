<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Add indexes to subnets table
        Schema::table('subnets', function (Blueprint $table) {
            $table->index('is_active', 'idx_subnets_is_active');
            $table->index('expected_country', 'idx_subnets_expected_country');
            $table->index(['expected_country', 'expected_region'], 'idx_subnets_country_region');
            $table->index('created_at', 'idx_subnets_created_at');
            $table->index('updated_at', 'idx_subnets_updated_at');
        });

        // Add indexes to ip_addresses table
        Schema::table('ip_addresses', function (Blueprint $table) {
            $table->index('subnet_id', 'idx_ip_addresses_subnet_id');
            $table->index('is_monitored', 'idx_ip_addresses_is_monitored');
            $table->index('last_updated', 'idx_ip_addresses_last_updated');
            $table->index(['subnet_id', 'is_monitored'], 'idx_ip_addresses_subnet_monitored');
            $table->index('ip_binary', 'idx_ip_addresses_ip_binary');
            $table->index('created_at', 'idx_ip_addresses_created_at');
            
            // Composite index for common queries
            $table->index(['is_monitored', 'last_updated'], 'idx_ip_addresses_monitored_updated');
        });

        // Add indexes to geolocation table
        Schema::table('geolocation', function (Blueprint $table) {
            $table->index('ip_address_id', 'idx_geolocation_ip_address_id');
            $table->index('provider', 'idx_geolocation_provider');
            $table->index('country', 'idx_geolocation_country');
            $table->index(['country', 'region'], 'idx_geolocation_country_region');
            $table->index('created_at', 'idx_geolocation_created_at');
            
            // Composite index for latest data queries
            $table->index(['ip_address_id', 'provider', 'created_at'], 'idx_geolocation_ip_provider_date');
        });

        // Add indexes to ip_data table
        Schema::table('ip_data', function (Blueprint $table) {
            $table->index('ip_address_id', 'idx_ip_data_ip_address_id');
            $table->index('provider', 'idx_ip_data_provider');
            $table->index('is_vpn', 'idx_ip_data_is_vpn');
            $table->index('is_proxy', 'idx_ip_data_is_proxy');
            $table->index('is_datacenter', 'idx_ip_data_is_datacenter');
            $table->index('is_threat', 'idx_ip_data_is_threat');
            $table->index('threat_score', 'idx_ip_data_threat_score');
            $table->index('created_at', 'idx_ip_data_created_at');
            
            // Composite indexes for common queries
            $table->index(['ip_address_id', 'provider', 'created_at'], 'idx_ip_data_ip_provider_date');
            $table->index(['is_threat', 'threat_score'], 'idx_ip_data_threat_indicators');
            $table->index(['is_vpn', 'is_proxy'], 'idx_ip_data_vpn_proxy');
        });

        // Add indexes to blacklist table
        Schema::table('blacklist', function (Blueprint $table) {
            $table->index('ip_address_id', 'idx_blacklist_ip_address_id');
            $table->index('dnsbl_service', 'idx_blacklist_dnsbl_service');
            $table->index('is_listed', 'idx_blacklist_is_listed');
            $table->index('last_checked_at', 'idx_blacklist_last_checked_at');
            $table->index('first_listed_at', 'idx_blacklist_first_listed_at');
            $table->index('created_at', 'idx_blacklist_created_at');
            
            // Composite indexes for common queries
            $table->index(['ip_address_id', 'dnsbl_service'], 'idx_blacklist_ip_service');
            $table->index(['is_listed', 'dnsbl_service'], 'idx_blacklist_listed_service');
            $table->index(['ip_address_id', 'is_listed'], 'idx_blacklist_ip_listed');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Drop indexes from blacklist table
        Schema::table('blacklist', function (Blueprint $table) {
            $table->dropIndex('idx_blacklist_ip_address_id');
            $table->dropIndex('idx_blacklist_dnsbl_service');
            $table->dropIndex('idx_blacklist_is_listed');
            $table->dropIndex('idx_blacklist_last_checked_at');
            $table->dropIndex('idx_blacklist_first_listed_at');
            $table->dropIndex('idx_blacklist_created_at');
            $table->dropIndex('idx_blacklist_ip_service');
            $table->dropIndex('idx_blacklist_listed_service');
            $table->dropIndex('idx_blacklist_ip_listed');
        });

        // Drop indexes from ip_data table
        Schema::table('ip_data', function (Blueprint $table) {
            $table->dropIndex('idx_ip_data_ip_address_id');
            $table->dropIndex('idx_ip_data_provider');
            $table->dropIndex('idx_ip_data_is_vpn');
            $table->dropIndex('idx_ip_data_is_proxy');
            $table->dropIndex('idx_ip_data_is_datacenter');
            $table->dropIndex('idx_ip_data_is_threat');
            $table->dropIndex('idx_ip_data_threat_score');
            $table->dropIndex('idx_ip_data_created_at');
            $table->dropIndex('idx_ip_data_ip_provider_date');
            $table->dropIndex('idx_ip_data_threat_indicators');
            $table->dropIndex('idx_ip_data_vpn_proxy');
        });

        // Drop indexes from geolocation table
        Schema::table('geolocation', function (Blueprint $table) {
            $table->dropIndex('idx_geolocation_ip_address_id');
            $table->dropIndex('idx_geolocation_provider');
            $table->dropIndex('idx_geolocation_country');
            $table->dropIndex('idx_geolocation_country_region');
            $table->dropIndex('idx_geolocation_created_at');
            $table->dropIndex('idx_geolocation_ip_provider_date');
        });

        // Drop indexes from ip_addresses table
        Schema::table('ip_addresses', function (Blueprint $table) {
            $table->dropIndex('idx_ip_addresses_subnet_id');
            $table->dropIndex('idx_ip_addresses_is_monitored');
            $table->dropIndex('idx_ip_addresses_last_updated');
            $table->dropIndex('idx_ip_addresses_subnet_monitored');
            $table->dropIndex('idx_ip_addresses_ip_binary');
            $table->dropIndex('idx_ip_addresses_created_at');
            $table->dropIndex('idx_ip_addresses_monitored_updated');
        });

        // Drop indexes from subnets table
        Schema::table('subnets', function (Blueprint $table) {
            $table->dropIndex('idx_subnets_is_active');
            $table->dropIndex('idx_subnets_expected_country');
            $table->dropIndex('idx_subnets_country_region');
            $table->dropIndex('idx_subnets_created_at');
            $table->dropIndex('idx_subnets_updated_at');
        });
    }
};
