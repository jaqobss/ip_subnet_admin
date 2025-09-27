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
        Schema::create('blacklist', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ip_address_id')->constrained('ip_addresses')->onDelete('cascade');
            $table->string('dnsbl_service', 100); // e.g., 'spamhaus.org', 'barracudacentral.org'
            $table->boolean('is_listed')->default(false);
            $table->string('listing_reason', 255)->nullable(); // Reason for blacklisting if available
            $table->timestamp('first_listed_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamps();
            
            // Indexes for performance and queries
            $table->index(['ip_address_id', 'dnsbl_service']);
            $table->index(['dnsbl_service']);
            $table->index(['is_listed']);
            $table->index(['last_checked_at']);
            $table->index(['created_at']);
            
            // Unique constraint to prevent duplicate entries
            $table->unique(['ip_address_id', 'dnsbl_service', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('blacklist');
    }
};
