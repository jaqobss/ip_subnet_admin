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
        Schema::create('geolocation', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ip_address_id')->constrained('ip_addresses')->onDelete('cascade');
            $table->string('provider', 50); // e.g., 'DB-IP', 'IP-API'
            $table->string('country', 2)->nullable(); // ISO 3166-1 country code
            $table->string('region', 10)->nullable(); // ISO 3166-2 region code
            $table->string('city', 100)->nullable();
            $table->string('postal_code', 20)->nullable();
            $table->decimal('latitude', 10, 8)->nullable();
            $table->decimal('longitude', 11, 8)->nullable();
            $table->string('timezone', 50)->nullable();
            $table->timestamps();
            
            // Indexes for performance and queries
            $table->index(['ip_address_id', 'provider']);
            $table->index(['country', 'region']);
            $table->index(['created_at']);
            $table->index(['provider']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('geolocation');
    }
};
