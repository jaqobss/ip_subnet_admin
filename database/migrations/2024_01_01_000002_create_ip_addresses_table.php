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
        Schema::create('ip_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subnet_id')->constrained('subnets')->onDelete('cascade');
            $table->string('ip_address', 45)->unique(); // Supports both IPv4 and IPv6
            $table->binary('ip_binary'); // Binary representation for efficient range queries
            $table->boolean('is_monitored')->default(true);
            $table->timestamp('last_updated')->nullable();
            $table->timestamps();
            
            // Indexes for performance
            $table->index(['subnet_id']);
            $table->index(['is_monitored']);
            $table->index(['last_updated']);
            $table->index(['ip_binary']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('ip_addresses');
    }
};
