<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Domains that belong to madrasas themselves. name.example.com needs no row: it comes from the slug. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_domains', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            // One domain opens one madrasa.
            $table->string('host', 253)->unique();
            // What the owner of the domain puts in its DNS to prove it is theirs.
            $table->string('token', 64);
            $table->timestamp('checked_at')->nullable();
            // Nothing is served there until this is set.
            $table->timestamp('verified_at')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('added_by_name')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        // Undoing it would quietly close these addresses.
        if (DB::table('tenant_domains')->exists()) {
            throw new RuntimeException('Some madrasas have their own domain, so this migration is not undone.');
        }

        Schema::drop('tenant_domains');
    }
};
