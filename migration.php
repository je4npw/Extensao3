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
        Schema::create('resident_evolutions', function (Blueprint $table) {
            $table->id();
            $table->string('hash_key')->nullable();
            $table->enum('take_medication', ['YES', 'NO', 'PART'])->default('YES');
            $table->enum('hygiene', ['YES', 'NO', 'PART'])->default('YES');
            $table->enum('tiding', ['YES', 'NO', 'PART'])->default('YES');
            $table->enum('participation', ['YES', 'NO', 'PART'])->default('YES');
            $table->enum('feeding', ['NOR', 'RED', 'EXC'])->default('NOR');
            $table->text('humor')->nullable();
            $table->text('social_interaction')->nullable();
            $table->enum('sleep_quality', ['NO', 'IN', 'OU'])->default('NO');
            $table->enum('physical_activity', ['YES', 'NO', 'PART'])->default('YES');
            $table->longText('interferences')->nullable();
            $table->longText('observations')->nullable();
            $table->json('change_justification')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->foreign('user_id')->references('id')->on('users')->onDelete('set null');
            $table->unsignedBigInteger('resident_id')->nullable();
            $table->foreign('resident_id')->references('id')->on('residents')->onDelete('set null');
            $table->unsignedBigInteger('unit_id')->nullable();
            $table->foreign('unit_id')->references('id')->on('units')->onDelete('set null');
            $table->unsignedBigInteger('tenant_id')->nullable();
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('set null');
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('resident_evolutions');
    }
};
