<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mensa_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->longText('value');
            $table->boolean('is_encrypted')->default(false);
            $table->timestamps();
        });

        Schema::create('mensa_setting_histories', function (Blueprint $table) {
            $table->id();
            $table->string('setting_key')->index();
            $table->longText('old_value')->nullable();
            $table->longText('new_value');
            $table->boolean('is_encrypted')->default(false);
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('mensas', function (Blueprint $table) {
            $table->json('settings_snapshot')->nullable();
        });

        $snapshot = json_encode([
            'default' => config('mensa.default'),
            'minimum' => config('mensa.minimum'),
            'price_reduction' => config('mensa.price_reduction'),
            'consumptions' => config('mensa.consumptions'),
        ], JSON_THROW_ON_ERROR);
        DB::table('mensas')->whereNull('settings_snapshot')->update(['settings_snapshot' => $snapshot]);
    }

    public function down(): void
    {
        Schema::table('mensas', function (Blueprint $table) {
            $table->dropColumn('settings_snapshot');
        });
        Schema::dropIfExists('mensa_setting_histories');
        Schema::dropIfExists('mensa_settings');
    }
};
