<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mensas', function (Blueprint $table): void {
            $table->text('food_options')->nullable();
            $table->timestamp('cook_confirmed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('mensas', function (Blueprint $table): void {
            $table->dropColumn(['food_options', 'cook_confirmed_at']);
        });
    }
};
