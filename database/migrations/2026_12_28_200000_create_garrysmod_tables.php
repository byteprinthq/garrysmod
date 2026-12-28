<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('garrysmod_jobs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('server_id')->index();
            $table->unsignedInteger('user_id')->nullable();
            $table->string('kind', 30);
            $table->string('status', 12);
            $table->string('step', 12);
            $table->string('note', 40)->nullable();
            $table->unsignedInteger('tick')->default(0);
            $table->longText('data');
            $table->timestamps();
            $table->index(['status', 'updated_at']);
        });
        Schema::create('garrysmod_changes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('server_id')->index();
            $table->unsignedInteger('user_id')->nullable();
            $table->string('kind', 30);
            // The right somebody needs to put it back.
            $table->string('area', 12);
            $table->string('folder', 80);
            $table->longText('data');
            $table->boolean('done')->default(false);
            $table->boolean('undone')->default(false);
            $table->timestamps();
        });
        Schema::create('garrysmod_servers', function (Blueprint $table): void {
            $table->unsignedInteger('server_id')->primary();
            // Whoever set the restarts: they happen in this name and end with its rights.
            $table->unsignedInteger('user_id')->nullable();
            $table->text('plan')->nullable();
            $table->unsignedBigInteger('next_at')->nullable()->index();
            $table->string('note', 40)->nullable();
            $table->longText('data')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['jobs', 'changes', 'servers'] as $table) {
            Schema::dropIfExists("garrysmod_$table");
        }
    }
};
