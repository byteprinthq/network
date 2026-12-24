<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('network_changes', function (Blueprint $table): void {
            // No foreign keys: adding or dropping one locks the tables of the panel until the last open transaction ends, and the panel with them.
            // network:tidy takes old lines away.
            $table->id();
            // The proxy of the network. The files of the servers behind it are in the list too.
            $table->unsignedInteger('server_id');
            $table->unsignedInteger('user_id')->nullable();
            // [{server, path, back, sha}]: the encrypted way back and what was written. Only the last change of a proxy has it.
            $table->json('files');
            // uuid => "reload" or "restart": what the servers need before the change counts.
            $table->json('needs');
            // uuid => when it took the change over without a restart.
            $table->json('met')->nullable();
            // {server, old, new, notes, place}: the allocation of a server that was moved to a private port, so that it can go back.
            $table->json('port')->nullable();
            $table->timestamp('undone_at')->nullable();
            $table->timestamps();
            $table->index(['server_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('network_changes');
    }
};
