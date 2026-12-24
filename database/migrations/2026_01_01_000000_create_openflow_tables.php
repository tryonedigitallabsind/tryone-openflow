<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspaces', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80);
            $t->timestamps();
        });
        Schema::create('workspace_members', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('role', 10);
            $t->timestamps();
            $t->unique(['workspace_id', 'user_id']);
        });
        Schema::table('users', fn (Blueprint $t) => $t->unsignedBigInteger('current_workspace_id')->nullable());
        Schema::create('api_tokens', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('name', 60);
            $t->char('token_hash', 64)->unique();
            $t->timestamp('last_used_at')->nullable();
            $t->timestamps();
        });
        Schema::create('workflows', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('name', 120);
            $t->string('description', 500)->default('');
            $t->string('category', 60)->default('');
            $t->json('tags');
            $t->string('status', 10)->default('draft');     // draft | active | archived
            $t->json('definition');
            $t->unsignedInteger('version')->default(1);
            $t->string('webhook_token', 48)->nullable()->unique();
            $t->text('webhook_secret')->nullable();         // encrypted
            $t->timestamp('next_run_at')->nullable()->index();
            $t->timestamps();
            $t->index(['workspace_id', 'status']);
        });
        Schema::create('workflow_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workflow_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('version');
            $t->json('definition');
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('created_at')->nullable();
            $t->unique(['workflow_id', 'version']);
        });
        Schema::create('credentials', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('name', 80);
            $t->string('type', 10);                          // bearer | basic | header | smtp
            $t->text('data');                                // encrypted JSON
            $t->timestamps();
            $t->unique(['workspace_id', 'name']);
        });
        Schema::create('executions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('workflow_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('workflow_version');
            $t->json('definition');                          // snapshot, so later edits do not change a run
            $t->string('status', 10)->default('pending')->index();
            $t->string('trigger', 20);
            $t->json('input')->nullable();
            $t->longText('state')->nullable();               // encrypted engine state while unfinished
            $t->text('error')->nullable();
            $t->unsignedSmallInteger('depth')->default(0);   // event chains
            $t->string('idempotency_key', 100)->nullable();
            $t->timestamp('resume_at')->nullable();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->unsignedBigInteger('duration_ms')->nullable();
            $t->timestamps();
            $t->unique(['workflow_id', 'idempotency_key']);
            $t->index(['workspace_id', 'created_at']);
        });
        Schema::create('node_executions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('execution_id')->constrained()->cascadeOnDelete();
            $t->string('node_id', 40);
            $t->string('node_name', 80);
            $t->string('type', 40);
            $t->string('status', 10);
            $t->json('input')->nullable();
            $t->json('output')->nullable();
            $t->text('error')->nullable();
            $t->unsignedSmallInteger('attempt')->default(1);
            $t->unsignedInteger('duration_ms')->default(0);
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
        });
        Schema::create('records', function (Blueprint $t) {   // the built-in data store
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('collection', 60);
            $t->json('data');
            $t->timestamp('created_at')->nullable();
            $t->index(['workspace_id', 'collection']);
        });
        Schema::create('webhook_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workflow_id')->constrained()->cascadeOnDelete();
            $t->string('method', 8);
            $t->string('ip', 45);
            $t->unsignedSmallInteger('status');
            $t->string('message', 200);
            $t->timestamp('created_at')->nullable();
        });
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('action', 40);
            $t->string('detail', 200)->default('');
            $t->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['audit_logs', 'webhook_logs', 'records', 'node_executions', 'executions', 'credentials',
            'workflow_versions', 'workflows', 'api_tokens', 'workspace_members', 'workspaces'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
