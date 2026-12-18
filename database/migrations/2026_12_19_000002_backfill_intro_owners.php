<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Support\\Facades\\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('mensa_users')
            ->where('is_intro', true)
            ->whereNull('intro_parent_user_id')
            ->update(['intro_parent_user_id' => DB::raw('user_id')]);
    }

    public function down(): void
    {
        DB::table('mensa_users')->where('is_intro', true)->update(['intro_parent_user_id' => null]);
    }
};
