<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('uploads', function (Blueprint $table) {
            $table->id();
            $table->string('identifier')->unique()->index();
            $table->string('filename');
            $table->string('original_name');
            $table->bigInteger('total_size');
            $table->integer('total_chunks');
            $table->json('uploaded_chunks')->nullable();
            $table->string('checksum')->nullable();
            $table->enum('status', ['uploading', 'completed', 'failed'])->default('uploading');
            $table->string('path')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('uploads');
    }
};
