<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('providers', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('kind', 16);            // vm | kubernetes
            $table->string('vendor')->nullable();  // free text: the hosting company or "on-prem"
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('edge_nodes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->constrained()->restrictOnDelete();
            $table->string('name')->unique();
            $table->string('location')->nullable();
            $table->string('ipv4', 15)->nullable();
            $table->string('ipv6', 45)->nullable();
            $table->unsignedSmallInteger('weight')->default(100);
            $table->unsignedSmallInteger('priority')->default(1);
            $table->string('state', 16)->default('active'); // active | draining | disabled
            $table->char('token_hash', 64)->unique();
            $table->timestamp('last_seen_at')->nullable();
            $table->string('agent_version', 32)->nullable();
            $table->string('applied_version', 64)->nullable();
            $table->boolean('nginx_ok')->nullable();
            $table->text('last_error')->nullable();
            $table->unsignedBigInteger('last_purge_id')->default(0);
            $table->timestamps();
        });

        Schema::create('sites', function (Blueprint $table) {
            $table->id();
            $table->string('domain')->unique();
            $table->string('status', 16)->default('active');   // active | paused
            $table->string('steering', 16)->default('all');    // geo | weighted | failover | all
            $table->unsignedInteger('proxied_ttl')->default(60);
            $table->string('origin_scheme', 8)->default('https');
            $table->unsignedSmallInteger('origin_port')->nullable();
            $table->string('origin_host')->nullable();
            $table->boolean('origin_tls_verify')->default(false);
            $table->boolean('force_https')->default(false);
            $table->boolean('cache_enabled')->default(true);
            $table->unsignedInteger('cache_ttl')->default(3600);
            $table->unsignedInteger('cache_epoch')->default(1);
            $table->timestamp('dns_synced_at')->nullable();
            $table->text('dns_error')->nullable();
            $table->timestamps();
        });

        Schema::create('dns_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->string('name');                 // "@" or a label relative to the zone
            $table->string('type', 8);
            $table->text('content');
            $table->unsignedInteger('ttl')->default(300);
            $table->unsignedSmallInteger('priority')->nullable();
            $table->boolean('proxied')->default(false);
            $table->string('comment')->nullable();
            $table->timestamps();
            $table->index(['site_id', 'name', 'type']);
        });

        Schema::create('certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->string('label');
            $table->text('cert_pem');
            $table->text('key_pem');               // encrypted
            $table->json('domains');
            $table->timestamp('not_after');
            $table->char('fingerprint', 64);
            $table->timestamps();
        });

        Schema::create('purge_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 8);             // all | urls
            $table->json('urls')->nullable();
            $table->json('keys')->nullable();      // md5 of the nginx cache keys
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('actor')->nullable();
            $table->string('action', 64)->index();
            $table->string('subject')->nullable();
            $table->json('meta')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        foreach (['audit_logs', 'purge_requests', 'certificates', 'dns_records', 'sites', 'edge_nodes', 'providers'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
