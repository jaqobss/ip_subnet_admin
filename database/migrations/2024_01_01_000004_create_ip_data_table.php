<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('ip_data', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ip_address_id')->constrained('ip_addresses')->onDelete('cascade');
            $table->string('provider', 50); // e.g., 'IP-API', 'MaxMind'
            
            // Company and ISP information
            $table->string('company', 200)->nullable();
            $table->string('isp', 200)->nullable();
            $table->string('asn', 20)->nullable();
            $table->string('hostname', 255)->nullable();
            $table->string('abuse_contact', 100)->nullable();
            $table->string('company_type', 50)->nullable();
            $table->string('usage_type', 50)->nullable();
            
            // Threat and security scores
            $table->decimal('threat_score', 5, 2)->nullable(); // 0.00 to 100.00
            
            // Boolean flags for various characteristics
            $table->boolean('is_bot')->nullable();
            $table->boolean('is_tor')->nullable();
            $table->boolean('is_vpn')->nullable();
            $table->boolean('is_proxy')->nullable();
            $table->boolean('is_datacenter')->nullable();
            $table->boolean('is_abuser')->nullable();
            $table->boolean('is_robot')->nullable();
            $table->boolean('is_threat')->nullable();
            
            $table->timestamps();
            
            // Indexes for performance and queries
            $table->index(['ip_address_id', 'provider']);
            $table->index(['provider']);
            $table->index(['created_at']);
            $table->index(['is_vpn']);
            $table->index(['is_proxy']);
            $table->index(['is_datacenter']);
            $table->index(['is_threat']);
            $table->index(['threat_score']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('ip_data');
    }
};
