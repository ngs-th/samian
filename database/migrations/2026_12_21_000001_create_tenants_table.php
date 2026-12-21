<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->unsignedBigInteger('owner_id')->unique();
            $table->string('type', 16);
            $table->string('name');
            $table->string('slug');
            $table->string('status', 16)->default('active');
            $table->string('db_path')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};
