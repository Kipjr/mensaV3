<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mensas', function (Blueprint $table) {
            $table->uuid('public_id')->nullable()->unique();
            $table->text('description')->nullable();
            $table->boolean('cancelled')->default(false);
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('visible_until')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->unsignedSmallInteger('capacity_before_cancellation')->nullable();
            $table->timestamp('closed_snapshot_at')->nullable();
            $table->decimal('closed_budget_snapshot', 10, 2)->nullable();
            $table->unsignedInteger('closed_signup_snapshot')->nullable();
            $table->string('location')->nullable();
        });

        Schema::table('mensa_users', function (Blueprint $table) {
            $table->boolean('cook_requested')->default(false);
            $table->timestamp('cook_approved_at')->nullable();
            $table->foreignUuid('cook_approved_by')->nullable()->constrained('users');
            $table->foreignUuid('intro_parent_user_id')->nullable()->constrained('users');
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->uuid('event_id')->unique();
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event', 100);
            $table->string('subject_type', 191)->nullable();
            $table->string('subject_id', 191)->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['subject_type', 'subject_id']);
            $table->index(['actor_id', 'created_at']);
        });

        Schema::create('mensa_settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->longText('value')->nullable();
            $table->timestamps();
        });

        DB::table('mensas')->whereNull('public_id')->orderBy('id')->chunkById(100, function ($mensas) {
            foreach ($mensas as $mensa) {
                DB::table('mensas')->where('id', $mensa->id)->update(['public_id' => (string) Illuminate\Support\Str::uuid()]);
            }
        });

        // Previous cancellations used max_users = 0. Convert those rows to the
        // explicit cancellation state and hide them because their old delay elapsed.
        DB::table('mensas')->where('max_users', 0)->update([
            'cancelled' => true,
            'cancelled_at' => now(),
            'visible_until' => now(),
            'archived_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('mensa_settings');
        Schema::dropIfExists('audit_logs');

        Schema::table('mensa_users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cook_approved_by');
            $table->dropConstrainedForeignId('intro_parent_user_id');
            $table->dropColumn(['cook_requested', 'cook_approved_at']);
        });

        Schema::table('mensas', function (Blueprint $table) {
            $table->dropUnique(['public_id']);
            $table->dropColumn([
                'public_id', 'description', 'cancelled', 'cancelled_at',
                'visible_until', 'archived_at', 'capacity_before_cancellation',
                'closed_snapshot_at', 'closed_budget_snapshot',
                'closed_signup_snapshot', 'location',
            ]);
        });
    }
};
