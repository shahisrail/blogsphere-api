<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('bookmark_collections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->timestamps();
            $table->unique(['user_id', 'name']);
        });
        Schema::create('collection_posts', function (Blueprint $table) {
            $table->foreignId('bookmark_collection_id')->constrained()->cascadeOnDelete();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->primary(['bookmark_collection_id', 'post_id']);
        });
        Schema::create('reading_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_read')->default(false);
            $table->timestamps();
            $table->unique(['user_id', 'post_id']);
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('reading_history');
        Schema::dropIfExists('collection_posts');
        Schema::dropIfExists('bookmark_collections');
    }
};
