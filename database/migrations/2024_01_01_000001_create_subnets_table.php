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
        Schema::create('subnets', function (Blueprint $table) {
            $table->id();
            $table->string('cidr', 18)->unique(); // e.g., 172.16.0.0/24
            $table->string('expected_country', 2); // ISO 3166-1 country code
            $table->string('expected_region', 10); // ISO 3166-2 region code
            $table->string('expected_city', 100)->nullable(); // Optional city name
            $table->string('expected_postal_code', 20)->nullable(); // Optional postal code
            $table->text('description')->nullable(); // Optional description
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            
            // Indexes for performance
            $table->index(['is_active']);
            $table->index(['expected_country', 'expected_region']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('subnets');
    }
};
