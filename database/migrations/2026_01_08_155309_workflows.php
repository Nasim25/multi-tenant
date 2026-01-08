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
        Schema::create('workflows', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();

            // Trigger configuration
            $table->enum('trigger_type', [
                'task_created',
                'task_updated',
                'task_completed',
                'task_assigned',
                'project_created',
                'scheduled'
            ]);
            $table->json('trigger_config')->nullable(); // schedule cron, specific fields, etc.

            // Conditions (evaluated before actions)
            $table->json('conditions')->nullable(); // [{field, operator, value}, ...]

            // Actions to execute
            $table->json('actions'); // [{type, config}, ...]

            $table->boolean('is_active')->default(true);
            $table->integer('execution_order')->default(0); // priority when multiple workflows match
            $table->integer('execution_count')->default(0);
            $table->timestamp('last_executed_at')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['tenant_id', 'trigger_type', 'is_active']);
            $table->index(['tenant_id', 'is_active', 'execution_order']);
        });

        // Workflow Executions (Audit Trail)
        Schema::create('workflow_executions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('workflow_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();

            $table->string('trigger_event'); // event class name
            $table->json('trigger_payload'); // event data
            $table->json('conditions_result')->nullable(); // which conditions passed/failed
            $table->json('actions_result')->nullable(); // action execution results

            $table->enum('status', ['pending', 'running', 'completed', 'failed', 'skipped'])->default('pending');
            $table->text('error_message')->nullable();
            $table->integer('retry_count')->default(0);

            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['workflow_id', 'status', 'created_at']);
            $table->index(['tenant_id', 'status', 'created_at']);
            $table->index('created_at');
        });

        // Event Store (Event Sourcing)
        Schema::create('events', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();

            $table->string('event_type'); // TaskCreated, TaskCompleted, etc.
            $table->ulid('aggregate_id'); // entity ID (task_id, project_id, etc.)
            $table->string('aggregate_type'); // Task, Project, etc.
            $table->integer('aggregate_version')->default(1); // for optimistic locking

            $table->json('payload'); // event data
            $table->json('metadata')->nullable(); // user_id, ip_address, user_agent, etc.

            $table->string('idempotency_key')->unique(); // prevent duplicate processing
            $table->timestamp('occurred_at')->useCurrent();
            $table->timestamp('processed_at')->nullable();
            $table->boolean('is_processed')->default(false);

            $table->index(['tenant_id', 'event_type', 'occurred_at']);
            $table->index(['aggregate_type', 'aggregate_id', 'aggregate_version']);
            $table->index(['tenant_id', 'is_processed', 'occurred_at']);
            $table->index('occurred_at');
        });

        // Event Handlers (Track which handlers processed which events)
        Schema::create('event_handlers', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('event_id')->constrained()->cascadeOnDelete();
            $table->string('handler_class');
            $table->enum('status', ['pending', 'processing', 'completed', 'failed'])->default('pending');
            $table->text('error_message')->nullable();
            $table->integer('retry_count')->default(0);
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['event_id', 'handler_class']);
            $table->index(['status', 'retry_count', 'created_at']);
        });

        // Webhook Configurations
        Schema::create('webhooks', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('url');
            $table->enum('method', ['GET', 'POST', 'PUT', 'PATCH'])->default('POST');
            $table->json('headers')->nullable();
            $table->json('events'); // ['task.created', 'task.completed']
            $table->string('secret')->nullable(); // for signature verification
            $table->boolean('is_active')->default(true);
            $table->integer('timeout')->default(30); // seconds
            $table->integer('retry_attempts')->default(3);
            $table->timestamps();

            $table->index(['tenant_id', 'is_active']);
        });

        // Webhook Deliveries (Audit Trail)
        Schema::create('webhook_deliveries', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('webhook_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('event_id')->constrained()->cascadeOnDelete();

            $table->json('payload');
            $table->integer('response_code')->nullable();
            $table->text('response_body')->nullable();
            $table->enum('status', ['pending', 'delivered', 'failed'])->default('pending');
            $table->integer('attempt_count')->default(0);
            $table->timestamp('next_retry_at')->nullable();
            $table->timestamp('delivered_at')->nullable();

            $table->timestamps();

            $table->index(['webhook_id', 'status', 'created_at']);
            $table->index(['status', 'next_retry_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('webhook_deliveries');
        Schema::dropIfExists('webhooks');
        Schema::dropIfExists('event_handlers');
        Schema::dropIfExists('events');
        Schema::dropIfExists('workflow_executions');
        Schema::dropIfExists('workflows');
    }
};
